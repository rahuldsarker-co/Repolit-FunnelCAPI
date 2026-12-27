<?php
/**
 * Database schema installer and daily dispatch-log pruner.
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles custom table creation and retention pruning.
 */
class FCAPI_Installer {

	public const DB_VERSION        = '1.0.0';
	public const DB_VERSION_OPTION = 'fcapi_db_version';
	public const PRUNE_HOOK        = 'fcapi_daily_prune_logs';

	/**
	 * Runs on plugin activation.
	 */
	public static function activate(): void {
		self::install_tables();
		self::schedule_cron();
	}

	/**
	 * Runs on plugin deactivation to unschedule recurring maintenance cron.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::PRUNE_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( FCAPI_CAPI::ASYNC_HOOK, array(), 'funnel-capi' );
		}
	}

	/**
	 * Runs on plugin load to ensure schema matches current version.
	 */
	public static function maybe_upgrade(): void {
		if ( self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) ) {
			self::install_tables();
		}
		self::schedule_cron();
	}

	/**
	 * Creates or updates FunnelCAPI custom tables via dbDelta.
	 */
	public static function install_tables(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			$upgrade_file = ABSPATH . 'wp-admin/includes/upgrade.php';
			if ( file_exists( $upgrade_file ) ) {
				require_once $upgrade_file;
			}
		}

		if ( function_exists( 'dbDelta' ) ) {
			dbDelta( self::get_schema_sql( $wpdb->prefix, $wpdb->get_charset_collate() ) );
		}

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Returns dbDelta-compatible SQL for both custom tables.
	 *
	 * @param string $prefix          Table prefix.
	 * @param string $charset_collate Database charset/collation clause.
	 */
	public static function get_schema_sql( string $prefix, string $charset_collate ): string {
		$events_table = $prefix . 'fcapi_events';
		$logs_table   = $prefix . 'fcapi_dispatch_log';

		return "CREATE TABLE {$events_table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_hash char(32) NOT NULL,
  event_name varchar(32) NOT NULL,
  event_id varchar(64) NOT NULL,
  order_id bigint(20) unsigned DEFAULT NULL,
  utm_source varchar(128) DEFAULT NULL,
  utm_campaign varchar(128) DEFAULT NULL,
  event_value decimal(10,2) NOT NULL DEFAULT 0.00,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY event_id (event_id),
  KEY order_id (order_id),
  KEY created_at (created_at)
) {$charset_collate};
CREATE TABLE {$logs_table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id varchar(64) NOT NULL,
  event_name varchar(32) NOT NULL,
  status enum('queued','sent','failed') NOT NULL DEFAULT 'queued',
  http_code smallint(6) DEFAULT NULL,
  fbtrace_id varchar(64) DEFAULT NULL,
  error_message text DEFAULT NULL,
  payload_json longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY event_id (event_id),
  KEY created_at (created_at)
) {$charset_collate};";
	}

	/**
	 * Schedules the daily log pruning event if not already scheduled.
	 */
	public static function schedule_cron(): void {
		if ( ! wp_next_scheduled( self::PRUNE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK );
		}
	}

	/**
	 * Prunes dispatch log rows beyond the retention limit (default 50).
	 *
	 * @return int Number of deleted rows.
	 */
	public static function prune_dispatch_logs(): int {
		global $wpdb;

		/**
		 * Filters the number of dispatch log entries retained by the daily pruner.
		 *
		 * @param int $keep Number of most recent rows to retain.
		 */
		$keep = max( 1, (int) apply_filters( 'fcapi_dispatch_log_retention', 50 ) );

		$table = $wpdb->prefix . 'fcapi_dispatch_log';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom FunnelCAPI dispatch log table.
		$cutoff_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d',
				$table,
				$keep - 1
			)
		);

		if ( null === $cutoff_id ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom FunnelCAPI dispatch log table.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE id < %d',
				$table,
				(int) $cutoff_id
			)
		);

		return is_numeric( $deleted ) ? (int) $deleted : 0;
	}
}
