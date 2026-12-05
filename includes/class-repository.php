<?php
/**
 * Reads and writes monitoring events.
 *
 * Every query below uses the plugin's own table, so WordPress caching APIs and
 * direct-query sniffs do not apply. Values always go through $wpdb->prepare().
 *
 * @package CheckoutMonitor
 */

namespace CMFWC;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Event storage.
 */
class Repository {

	const PAYMENT_FAILED  = 'payment_failed';
	const PAYMENT_SUCCESS = 'payment_success';
	const PHP_ERROR       = 'php_error';
	const JS_ERROR        = 'js_error';
	const CHECKOUT_ERROR  = 'checkout_error';
	const EMAIL_FAILED    = 'email_failed';
	const EMAIL_SENT      = 'email_sent';
	const SITE_UPDATE     = 'site_update';
	const SITE_ACTIVATE   = 'site_activated';
	const SITE_DEACTIVATE = 'site_deactivated';

	/**
	 * Event types that count as a problem in alerts and before/after comparisons.
	 * JavaScript errors are left out because third-party scripts make them noisy.
	 *
	 * @return string[]
	 */
	public static function problem_types() {
		return array( self::PAYMENT_FAILED, self::PHP_ERROR, self::CHECKOUT_ERROR, self::EMAIL_FAILED );
	}

	/**
	 * Returns the table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'cmfwc_events';
	}

	/**
	 * Converts a Unix timestamp to the UTC format stored in the table.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	public static function utc( $timestamp ) {
		return gmdate( 'Y-m-d H:i:s', $timestamp );
	}

	/**
	 * Removes markup and personal data that gateways and PHP errors may include.
	 *
	 * @param string $text Untrusted text.
	 * @return string
	 */
	public static function clean_text( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = str_replace( untrailingslashit( ABSPATH ), '', $text );
		$text = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $text );
		$text = preg_replace( '/\b\d(?:[ \-]?\d){11,18}\b/', '[number]', $text );
		return mb_substr( trim( $text ), 0, 1000 );
	}

	/**
	 * Inserts one event.
	 *
	 * @param string               $type Event type.
	 * @param array<string, mixed> $data Optional event fields.
	 * @return void
	 */
	public static function insert( $type, array $data = array() ) {
		global $wpdb;

		$now = self::utc( time() );

		$wpdb->insert(
			self::table(),
			array(
				'type'       => $type,
				'object_id'  => absint( $data['object_id'] ?? 0 ),
				'source'     => mb_substr( (string) ( $data['source'] ?? '' ), 0, 191 ),
				'amount'     => (float) ( $data['amount'] ?? 0 ),
				'currency'   => (string) ( $data['currency'] ?? '' ),
				'message'    => (string) ( $data['message'] ?? '' ),
				'context'    => mb_substr( (string) ( $data['context'] ?? '' ), 0, 255 ),
				'signature'  => (string) ( $data['signature'] ?? '' ),
				'created_at' => $now,
				'last_seen'  => $now,
			),
			array( '%s', '%d', '%s', '%f', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Stores a repeating error once per hour and counts how often it happened.
	 *
	 * @param string               $type Event type.
	 * @param array<string, mixed> $data Event fields.
	 * @return void
	 */
	public static function insert_or_count( $type, array $data ) {
		global $wpdb;

		$signature = md5( $type . '|' . ( $data['source'] ?? '' ) . '|' . ( $data['message'] ?? '' ) . '|' . ( $data['context'] ?? '' ) );

		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET occurrences = occurrences + 1, last_seen = %s
				WHERE signature = %s AND created_at >= %s
				ORDER BY id DESC LIMIT 1',
				self::table(),
				self::utc( time() ),
				$signature,
				self::utc( time() - HOUR_IN_SECONDS )
			)
		);

		if ( ! $updated ) {
			$data['signature'] = $signature;
			self::insert( $type, $data );
		}
	}

	/**
	 * Builds a list of %s placeholders.
	 *
	 * @param string[] $values Values.
	 * @return string
	 */
	private static function placeholders( array $values ) {
		return implode( ', ', array_fill( 0, count( $values ), '%s' ) );
	}

	/**
	 * Counts how many times the given event types happened in a time range.
	 *
	 * @param string[] $types Event types.
	 * @param int      $from  Start timestamp.
	 * @param int|null $to    End timestamp. Defaults to now.
	 * @return int
	 */
	public static function count_occurrences( array $types, $from, $to = null ) {
		global $wpdb;

		$in = self::placeholders( $types );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(occurrences), 0) FROM %i WHERE type IN ({$in}) AND created_at >= %s AND created_at <= %s",
				array_merge( array( self::table() ), $types, array( self::utc( $from ), self::utc( $to ?? time() ) ) )
			)
		);
		// phpcs:enable
	}

	/**
	 * Counts occurrences for each event type.
	 *
	 * @param int $from Start timestamp.
	 * @return array<string, int>
	 */
	public static function totals_by_type( $from ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT type, SUM(occurrences) AS total FROM %i WHERE created_at >= %s GROUP BY type',
				self::table(),
				self::utc( $from )
			)
		);

		$totals = array();
		foreach ( $rows as $row ) {
			$totals[ $row->type ] = (int) $row->total;
		}
		return $totals;
	}

	/**
	 * Adds up failed payment amounts for each currency.
	 *
	 * @param int $from Start timestamp.
	 * @return array<string, float>
	 */
	public static function failed_amounts( $from ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT currency, SUM(amount) AS total FROM %i WHERE type = %s AND created_at >= %s GROUP BY currency',
				self::table(),
				self::PAYMENT_FAILED,
				self::utc( $from )
			)
		);

		$amounts = array();
		foreach ( $rows as $row ) {
			$amounts[ $row->currency ] = (float) $row->total;
		}
		return $amounts;
	}

	/**
	 * Returns success and failure counts for each payment gateway.
	 *
	 * @param int $from Start timestamp.
	 * @return object[]
	 */
	public static function gateway_stats( $from ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT source, MAX(context) AS title,
					SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS failed,
					SUM(CASE WHEN type = %s THEN 1 ELSE 0 END) AS succeeded
				FROM %i
				WHERE type IN (%s, %s) AND created_at >= %s
				GROUP BY source
				ORDER BY failed DESC',
				self::PAYMENT_FAILED,
				self::PAYMENT_SUCCESS,
				self::table(),
				self::PAYMENT_FAILED,
				self::PAYMENT_SUCCESS,
				self::utc( $from )
			)
		);
	}

	/**
	 * Counts problems per day in the site's timezone.
	 *
	 * @param int $from Start timestamp.
	 * @return array<string, int> Totals keyed by Y-m-d.
	 */
	public static function daily_problems( $from ) {
		global $wpdb;

		// Includes JavaScript errors so the chart matches the dashboard's problem count.
		$types = array_merge( self::problem_types(), array( self::JS_ERROR ) );
		$in    = self::placeholders( $types );
		$args  = array_merge(
			array( wp_timezone()->getOffset( new \DateTimeImmutable( 'now' ) ), self::table() ),
			$types,
			array( self::utc( $from ) )
		);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS day, SUM(occurrences) AS total
				FROM %i WHERE type IN ({$in}) AND created_at >= %s GROUP BY day",
				$args
			)
		);
		// phpcs:enable

		$days = array();
		foreach ( $rows as $row ) {
			$days[ $row->day ] = (int) $row->total;
		}
		return $days;
	}

	/**
	 * Returns events for a list table, newest first.
	 *
	 * @param string[] $types  Event types.
	 * @param int      $from   Start timestamp.
	 * @param int      $limit  Rows per page.
	 * @param int      $offset Rows to skip.
	 * @return object[]
	 */
	public static function events( array $types, $from, $limit, $offset ) {
		global $wpdb;

		$in = self::placeholders( $types );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE type IN ({$in}) AND created_at >= %s ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( array( self::table() ), $types, array( self::utc( $from ), $limit, $offset ) )
			)
		);
		// phpcs:enable
	}

	/**
	 * Counts rows for list table pagination.
	 *
	 * @param string[] $types Event types.
	 * @param int      $from  Start timestamp.
	 * @return int
	 */
	public static function count_events( array $types, $from ) {
		global $wpdb;

		$in = self::placeholders( $types );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE type IN ({$in}) AND created_at >= %s",
				array_merge( array( self::table() ), $types, array( self::utc( $from ) ) )
			)
		);
		// phpcs:enable
	}

	/**
	 * Deletes events older than the given timestamp.
	 *
	 * @param int $before Timestamp.
	 * @return void
	 */
	public static function purge( $before ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), self::utc( $before ) )
		);
	}

	/**
	 * Deletes all events.
	 *
	 * @return void
	 */
	public static function clear() {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) );
	}
}
