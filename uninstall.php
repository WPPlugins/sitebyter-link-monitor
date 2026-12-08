<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
foreach ( array( 'links', 'refs', 'scans', 'fixlog' ) as $sblm_t ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sblm_' . $sblm_t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
foreach ( array( 'sblm_settings', 'sblm_state', 'sblm_db_version', 'sblm_last_alert' ) as $sblm_o ) {
	delete_option( $sblm_o );
}
wp_clear_scheduled_hook( 'sblm_scheduled_scan' );
wp_clear_scheduled_hook( 'sblm_cron_step' );
