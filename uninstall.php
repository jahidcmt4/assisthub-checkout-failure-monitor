<?php
/**
 * Removes all plugin data when the plugin is deleted.
 *
 * @package CheckoutMonitor
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the plugin's data from the current site.
 *
 * @return void
 */
function cmfwc_uninstall_site() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cmfwc_events' ) );

	delete_option( 'cmfwc_settings' );
	delete_option( 'cmfwc_db_version' );
	delete_option( 'cmfwc_last_alert' );

	wp_clear_scheduled_hook( 'cmfwc_check_alerts' );
	wp_clear_scheduled_hook( 'cmfwc_purge_events' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $cmfwc_site_id ) {
		switch_to_blog( $cmfwc_site_id );
		cmfwc_uninstall_site();
		restore_current_blog();
	}
} else {
	cmfwc_uninstall_site();
}
