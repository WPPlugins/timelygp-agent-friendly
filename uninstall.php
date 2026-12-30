<?php
/**
 * Uninstall cleanup for TimelyGP Agent Friendly (Single-Site & Multisite).
 *
 * Always clears scheduled cron events. Drops the custom audit history table and
 * plugin database options on each site where the administrator enabled
 * "Clean Uninstall" (delete_data_on_uninstall); otherwise retains data by default.
 *
 * @package TimelygpAgentFriendly
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

( static function (): void {
	$cleanup_current_site = static function (): void {
		$settings = get_option( 'timelygp_agent_friendly_settings', array() );
		$delete   = is_array( $settings ) && ! empty( $settings['delete_data_on_uninstall'] );

		wp_clear_scheduled_hook( 'timelygp_agent_friendly_rebuild_llms_txt' );
		delete_option( 'timelygp_agent_friendly_llms_lock' );

		if ( ! $delete ) {
			return;
		}

		global $wpdb;

		if ( isset( $wpdb ) && $wpdb instanceof \wpdb ) {
			$table_name = $wpdb->prefix . 'timelygp_agent_friendly_audits';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );
		}

		delete_option( 'timelygp_agent_friendly_settings' );
		delete_option( 'timelygp_agent_friendly_db_version' );
		delete_option( 'timelygp_agent_friendly_llms_cache' );
	};

	if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		if ( is_array( $site_ids ) ) {
			foreach ( $site_ids as $blog_id ) {
				switch_to_blog( (int) $blog_id );
				try {
					$cleanup_current_site();
				} finally {
					restore_current_blog();
				}
			}
			return;
		}
	}

	$cleanup_current_site();
} )();
