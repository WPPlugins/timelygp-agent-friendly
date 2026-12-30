<?php
/**
 * Database Installer & Lifecycle Handler (Single-Site & Multisite Safe).
 *
 * Activation strictly creates the audit history table and initializes default
 * settings with ALL public-facing outputs turned OFF.
 *
 * @package TimelygpAgentFriendly\Database
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Database;

use TimelygpAgentFriendly\Support\Settings;

final class Installer {
	/**
	 * Per-request blog ID memoization so ensure_tables() checks once per site per request.
	 *
	 * @var array<int, bool>
	 */
	private static array $verified_blogs = array();

	/**
	 * Run on plugin activation (supports single-site and multisite network activation).
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide && self::can_iterate_multisite() ) {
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
						self::activate_single_site();
					} finally {
						restore_current_blog();
					}
				}
				return;
			}
		}

		self::activate_single_site();
	}

	/**
	 * Initialize schema and default-OFF options on the currently active blog.
	 */
	public static function activate_single_site(): void {
		self::create_tables();

		// Initialize settings only if absent; all public outputs remain OFF.
		if ( function_exists( 'get_option' ) && false === get_option( Settings::OPTION_KEY, false ) ) {
			add_option( Settings::OPTION_KEY, Settings::defaults(), '', true );
		}

		if ( function_exists( 'update_option' ) ) {
			$db_ver = defined( 'TIMELYGP_AGENT_FRIENDLY_DB_VERSION' ) ? TIMELYGP_AGENT_FRIENDLY_DB_VERSION : '1.0.0';
			update_option( 'timelygp_agent_friendly_db_version', $db_ver, true );
		}

		$blog_id                          = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
		self::$verified_blogs[ $blog_id ] = true;
	}

	/**
	 * Lazily ensure the current blog's custom table exists (protects multisite sub-sites).
	 */
	public static function ensure_tables(): void {
		if ( ! function_exists( 'get_option' ) || ! defined( 'ABSPATH' ) ) {
			return;
		}

		$blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
		if ( ! empty( self::$verified_blogs[ $blog_id ] ) ) {
			return;
		}

		$expected  = defined( 'TIMELYGP_AGENT_FRIENDLY_DB_VERSION' ) ? (string) TIMELYGP_AGENT_FRIENDLY_DB_VERSION : '1.0.0';
		$installed = (string) get_option( 'timelygp_agent_friendly_db_version', '' );

		if ( $installed !== $expected ) {
			self::activate_single_site();
			return;
		}

		self::$verified_blogs[ $blog_id ] = true;
	}

	/**
	 * Run on plugin deactivation (supports single-site and multisite network deactivation).
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( $network_wide && self::can_iterate_multisite() ) {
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
						self::deactivate_single_site();
					} finally {
						restore_current_blog();
					}
				}
				return;
			}
		}

		self::deactivate_single_site();
	}

	/**
	 * Clear scheduled cron and cached /llms.txt data on the current blog.
	 */
	public static function deactivate_single_site(): void {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'timelygp_agent_friendly_rebuild_llms_txt' );
		}

		self::clear_llms_cache();
		self::release_llms_build_lock();
	}

	/**
	 * Return CREATE TABLE SQL for {$wpdb->prefix}timelygp_agent_friendly_audits.
	 */
	public static function get_audits_table_sql( string $table_name, string $charset_collate ): string {
		return "CREATE TABLE {$table_name} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned DEFAULT NULL,
  url_hash varchar(64) NOT NULL,
  target_url text NOT NULL,
  run_id bigint(20) unsigned NOT NULL,
  scope varchar(20) NOT NULL DEFAULT 'homepage',
  overall_score tinyint(3) unsigned DEFAULT NULL,
  grade varchar(3) DEFAULT NULL,
  pillar_scores longtext NOT NULL,
  checks_json longtext NOT NULL,
  external_json longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_urlhash_date (url_hash,created_at),
  KEY idx_run (run_id)
) {$charset_collate};";
	}

	/**
	 * Create or migrate custom tables via dbDelta.
	 */
	public static function create_tables(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! defined( 'ABSPATH' ) ) {
			return;
		}

		$upgrade_file = ABSPATH . 'wp-admin/includes/upgrade.php';
		if ( ! file_exists( $upgrade_file ) ) {
			return;
		}

		require_once $upgrade_file;
		$table_name      = $wpdb->prefix . 'timelygp_agent_friendly_audits';
		$charset_collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';

		dbDelta( self::get_audits_table_sql( $table_name, $charset_collate ) );
	}

	/**
	 * Database option (autoload disabled) that stores the generated /llms.txt Markdown cache.
	 * Stored in the database instead of files so no executable or public file is ever written.
	 */
	public const LLMS_CACHE_OPTION = 'timelygp_agent_friendly_llms_cache';

	/**
	 * Non-autoloaded lock timestamp option preventing concurrent background /llms.txt builds.
	 */
	public const LLMS_LOCK_OPTION = 'timelygp_agent_friendly_llms_lock';

	/**
	 * Read cached /llms.txt Markdown from the database.
	 */
	public static function get_llms_cache(): string {
		if ( ! function_exists( 'get_option' ) ) {
			return '';
		}
		$cached = get_option( self::LLMS_CACHE_OPTION, '' );
		return is_string( $cached ) ? $cached : '';
	}

	/**
	 * Persist cached /llms.txt Markdown in the database without autoloading it on every request.
	 */
	public static function set_llms_cache( string $markdown ): void {
		if ( function_exists( 'update_option' ) ) {
			update_option( self::LLMS_CACHE_OPTION, $markdown, false );
		}
	}

	/**
	 * Delete cached /llms.txt Markdown.
	 */
	public static function clear_llms_cache(): void {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::LLMS_CACHE_OPTION );
		}
	}

	/**
	 * Acquire a short-lived non-autoloaded build lock so concurrent requests never stampede.
	 */
	public static function acquire_llms_build_lock( int $ttl = 60 ): bool {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return true;
		}
		$now     = time();
		$expires = (int) get_option( self::LLMS_LOCK_OPTION, 0 );
		if ( $expires > $now ) {
			return false;
		}
		update_option( self::LLMS_LOCK_OPTION, $now + max( 5, $ttl ), false );
		return true;
	}

	/**
	 * Release the background /llms.txt build lock.
	 */
	public static function release_llms_build_lock(): void {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::LLMS_LOCK_OPTION );
		}
	}

	private static function can_iterate_multisite(): bool {
		return function_exists( 'is_multisite' )
			&& is_multisite()
			&& function_exists( 'get_sites' )
			&& function_exists( 'switch_to_blog' )
			&& function_exists( 'restore_current_blog' );
	}
}
