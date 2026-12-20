<?php
/**
 * Uninstall handler — runs only when the plugin is deleted from the Plugins list,
 * NOT on deactivation.
 *
 * Deletes:
 *   - Custom events table
 *   - All plugin options
 *   - All plugin transients
 *   - Scheduled cron events
 *
 * @package Unstoppable_Activity_Tracker
 */

// WordPress sets this constant when uninstalling. Bail otherwise.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Drop our custom events table.
// Table name is safe: $wpdb->prefix is controlled by WordPress + a hardcoded suffix.
// DROP TABLE cannot use placeholders for identifiers, so interpolation is required.
$uatr_table = $wpdb->prefix . 'uatr_events';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (WP prefix + hardcoded string); schema change on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$uatr_table}" );

// Delete all plugin options.
$uatr_options = array(
	'uatr_db_version',
	'uatr_api_key',
	'uatr_api_enabled',
	'uatr_install_date',
	'uatr_retention_days',
	'uatr_digest_enabled',
	'uatr_digest_email',
	'uatr_digest_frequency',
	'uatr_digest_threshold',
	'uatr_digest_last_sent',
	'uatr_cleanup_lock',
	'uatr_max_rows',
	'uatr_cache_last_bust',
	'uatr_debug_log_guard',
);
foreach ( $uatr_options as $uatr_opt ) {
	delete_option( $uatr_opt );
}

// Clear transients.
delete_transient( 'uatr_flash_notices' );
$uatr_cache_keys = array(
	'uatr_c_stats_total',
	'uatr_c_stats_last_24h',
	'uatr_c_stats_last_7d',
	'uatr_c_stats_by_object',
	'uatr_c_event_count',
	'uatr_c_admin_log_count_total',
	'uatr_c_insights_24h',
	'uatr_c_insights_7d',
	'uatr_c_insights_30d',
	'uatr_c_insights_90d',
);
foreach ( $uatr_cache_keys as $uatr_cache_key ) {
	delete_transient( $uatr_cache_key );
}

// Remove the fenced Debug Log Guard block from wp-content/.htaccess, if
// present. Loads the class ad-hoc because uninstall.php runs without the
// plugin's normal bootstrap. Uses WordPress's insert_with_markers() with
// an empty block, which deletes ONLY the fenced section and leaves all
// other .htaccess content (LiteSpeed Cache, Wordfence, WP rewrites) intact.
$uatr_guard_file = __DIR__ . '/includes/class-uatr-debug-log-guard.php';
if ( file_exists( $uatr_guard_file ) ) {
	require_once $uatr_guard_file;
	if ( class_exists( 'UATR_Debug_Log_Guard' ) ) {
		UATR_Debug_Log_Guard::remove_htaccess_block();
	}
}

// Unschedule crons.
wp_clear_scheduled_hook( 'uatr_daily_cleanup' );
wp_clear_scheduled_hook( 'uatr_send_digest' );
