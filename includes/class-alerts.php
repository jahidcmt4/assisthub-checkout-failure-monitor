<?php
/**
 * Scheduled alert checks and log cleanup.
 *
 * @package CheckoutMonitor
 */

namespace CMFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Sends an email alert when problems spike.
 */
class Alerts {

	const INTERVAL        = 'cmfwc_fifteen_minutes';
	const LAST_ALERT      = 'cmfwc_last_alert';
	const COOLDOWN        = 6 * HOUR_IN_SECONDS;
	const CHECK_WINDOW    = HOUR_IN_SECONDS;
	const RETENTION_DAYS  = 7;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'cron_schedules', array( $this, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Failures should be reported quickly.
		add_action( 'init', array( $this, 'schedule_events' ) );
		add_action( Installer::CRON_ALERTS, array( $this, 'check' ) );
		add_action( Installer::CRON_PURGE, array( $this, 'purge' ) );
	}

	/**
	 * Adds a 15-minute cron interval.
	 *
	 * @param array $schedules Cron schedules.
	 * @return array
	 */
	public function add_schedule( $schedules ) {
		$schedules[ self::INTERVAL ] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes', 'assisthub-checkout-failure-monitor' ),
		);
		return $schedules;
	}

	/**
	 * Makes sure the scheduled events exist.
	 *
	 * @return void
	 */
	public function schedule_events() {
		if ( ! wp_next_scheduled( Installer::CRON_ALERTS ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::INTERVAL, Installer::CRON_ALERTS );
		}
		if ( ! wp_next_scheduled( Installer::CRON_PURGE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Installer::CRON_PURGE );
		}
	}

	/**
	 * Sends an alert if the last hour reached the threshold.
	 *
	 * @return void
	 */
	public function check() {
		$settings = Settings::all();

		if ( ! $settings['alerts_enabled'] || ! is_email( $settings['alert_email'] ) ) {
			return;
		}

		if ( time() - (int) get_option( self::LAST_ALERT, 0 ) < self::COOLDOWN ) {
			return;
		}

		$since  = time() - self::CHECK_WINDOW;
		$totals = Repository::totals_by_type( $since );
		$count  = 0;

		foreach ( Repository::problem_types() as $type ) {
			$count += $totals[ $type ] ?? 0;
		}

		if ( $count < $settings['alert_threshold'] ) {
			return;
		}

		// The cooldown only starts when the email was accepted, so a failed send retries.
		if ( self::send( $settings['alert_email'], $totals, false ) ) {
			update_option( self::LAST_ALERT, time(), false );
		}
	}

	/**
	 * Sends the alert email.
	 *
	 * @param string             $to     Recipient.
	 * @param array<string, int> $totals Event totals by type.
	 * @param bool               $test   Whether this is a test message.
	 * @return bool
	 */
	public static function send( $to, array $totals, $test ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = $test
			/* translators: %s: site name */
			? sprintf( __( '[%s] Checkout Monitor test alert', 'assisthub-checkout-failure-monitor' ), $site )
			/* translators: %s: site name */
			: sprintf( __( '[%s] Checkout problems detected', 'assisthub-checkout-failure-monitor' ), $site );

		$lines = array(
			$test
				? __( 'This is a test. Your Checkout Monitor alerts can reach this address.', 'assisthub-checkout-failure-monitor' )
				: __( 'Checkout Monitor found these problems in the last hour:', 'assisthub-checkout-failure-monitor' ),
			'',
			/* translators: %d: number of failed payments */
			sprintf( __( 'Failed payments: %d', 'assisthub-checkout-failure-monitor' ), $totals[ Repository::PAYMENT_FAILED ] ?? 0 ),
			/* translators: %d: number of PHP errors */
			sprintf( __( 'Checkout PHP errors: %d', 'assisthub-checkout-failure-monitor' ), $totals[ Repository::PHP_ERROR ] ?? 0 ),
			/* translators: %d: number of checkout errors */
			sprintf( __( 'Order and gateway errors: %d', 'assisthub-checkout-failure-monitor' ), $totals[ Repository::CHECKOUT_ERROR ] ?? 0 ),
			/* translators: %d: number of failed emails */
			sprintf( __( 'Failed order emails: %d', 'assisthub-checkout-failure-monitor' ), $totals[ Repository::EMAIL_FAILED ] ?? 0 ),
			'',
			__( 'Open the dashboard:', 'assisthub-checkout-failure-monitor' ),
			admin_url( 'admin.php?page=' . Admin::PAGE ),
		);

		return wp_mail( $to, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Deletes events older than the retention period.
	 *
	 * @return void
	 */
	public function purge() {
		/**
		 * Filters how many days of events are kept.
		 *
		 * @param int $days Days to keep.
		 */
		$days = max( 1, absint( apply_filters( 'cmfwc_retention_days', self::RETENTION_DAYS ) ) );

		Repository::purge( time() - $days * DAY_IN_SECONDS );
	}
}
