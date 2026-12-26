<?php
/**
 * Uninstall cleanup for FunnelCAPI.
 *
 * @package FunnelCAPI
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'fcapi_settings' );
delete_option( 'fcapi_db_version' );
wp_clear_scheduled_hook( 'fcapi_daily_prune_logs' );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'fcapi_dispatch_capi_event', array(), 'funnel-capi' );
}

$fcapi_events_table = $wpdb->prefix . 'fcapi_events';
$fcapi_logs_table   = $wpdb->prefix . 'fcapi_dispatch_log';

// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $fcapi_events_table ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $fcapi_logs_table ) );
// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
