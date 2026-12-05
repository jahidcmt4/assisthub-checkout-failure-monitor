<?php
/**
 * Database table and scheduled event setup.
 *
 * @package CheckoutMonitor
 */

namespace CMFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Installs and removes what the plugin needs to run.
 */
class Installer {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'cmfwc_db_version';
	const CRON_ALERTS       = 'cmfwc_check_alerts';
	const CRON_PURGE        = 'cmfwc_purge_events';

	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_table();
	}

	/**
	 * Runs on plugin deactivation. Data is kept until the plugin is deleted.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_ALERTS );
		wp_clear_scheduled_hook( self::CRON_PURGE );
	}

	/**
	 * Creates or updates the table when the stored schema version is out of date.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::create_table();
		}
	}

	/**
	 * Creates the events table.
	 *
	 * @return void
	 */
	private static function create_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = Repository::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(30) NOT NULL,
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				source varchar(191) NOT NULL DEFAULT '',
				amount decimal(19,4) NOT NULL DEFAULT 0,
				currency varchar(10) NOT NULL DEFAULT '',
				message text NULL,
				context varchar(255) NOT NULL DEFAULT '',
				signature char(32) NOT NULL DEFAULT '',
				occurrences int(10) unsigned NOT NULL DEFAULT 1,
				created_at datetime NOT NULL,
				last_seen datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY type_created (type,created_at),
				KEY created_at (created_at),
				KEY signature (signature)
			) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}
}
