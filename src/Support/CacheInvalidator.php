<?php
/**
 * Cache Invalidator & Background /llms.txt Rebuild Scheduler.
 *
 * Ensures post status transitions, edits, deletions, or privacy/SEO changes
 * immediately invalidate cached /llms.txt data and schedule background rebuilds
 * ONLY when /llms.txt is enabled—doing zero work when the feature is OFF.
 *
 * @package TimelygpAgentFriendly\Support
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Support;

use TimelygpAgentFriendly\Database\Installer;

final class CacheInvalidator {
	public const CRON_HOOK = 'timelygp_agent_friendly_rebuild_llms_txt';

	/**
	 * Post meta keys whose changes affect public indexability or membership restriction.
	 */
	private const PRIVACY_META_KEYS = array(
		'_yoast_wpseo_meta-robots-noindex',
		'rank_math_robots',
		'_aioseo_noindex',
		'_aioseop_noindex',
		'_seopress_robots_index',
		'_genesis_noindex',
	);

	/**
	 * Register WordPress post, privacy, membership, and SEO lifecycle hooks.
	 */
	public function register(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'transition_post_status', array( $this, 'on_post_status_transition' ), 20, 3 );
		add_action( 'save_post', array( $this, 'on_post_saved' ), 20, 2 );
		add_action( 'deleted_post', array( $this, 'on_post_deleted' ), 20, 2 );

		// Post-level SEO noindex and membership access meta changes.
		add_action( 'added_post_meta', array( $this, 'on_post_meta_changed' ), 20, 3 );
		add_action( 'updated_post_meta', array( $this, 'on_post_meta_changed' ), 20, 3 );
		add_action( 'deleted_post_meta', array( $this, 'on_post_meta_changed' ), 20, 3 );

		// AIOSEO 4/5 custom table save hook.
		add_action( 'aioseo_insert_post', array( $this, 'on_aioseo_post_saved' ), 20, 1 );

		// Site-wide privacy (blog_public), plugin activation/deactivation (membership/LMS/SEO), and indexing option updates.
		$global_invalidation_hooks = array(
			'update_option_blog_public',
			'activated_plugin',
			'deactivated_plugin',
			'update_option_active_plugins',
			'update_site_option_active_sitewide_plugins',
			'update_option_wpseo',
			'update_option_wpseo_titles',
			'update_option_rank-math-options-titles',
			'update_option_rank-math-options-general',
			'update_option_aioseo_options',
			'update_option_aioseo_options_dynamic',
			'update_option_permalink_structure',
		);

		foreach ( $global_invalidation_hooks as $hook_name ) {
			add_action( $hook_name, array( $this, 'on_privacy_or_plugin_change' ), 20, 0 );
		}
	}

	/**
	 * Invalidate cached summaries when post-level SEO noindex or membership restriction meta changes.
	 *
	 * @param mixed  $meta_id  Meta ID(s).
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 */
	public function on_post_meta_changed( mixed $meta_id, int $post_id, string $meta_key ): void {
		unset( $meta_id );
		if ( $post_id <= 0 || '' === $meta_key ) {
			return;
		}

		$is_privacy_key = in_array( $meta_key, self::PRIVACY_META_KEYS, true )
			|| 1 === preg_match( '/^_(?:members|rcp|pmpro|mepr|learndash|llms|wlm|wc_memberships)_/i', $meta_key );

		if ( ! $is_privacy_key || ! $this->is_llms_enabled() ) {
			return;
		}

		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( function_exists( 'get_post_type' ) ) {
			$pt = (string) get_post_type( $post_id );
			if ( '' !== $pt && ! $this->is_tracked_post_type( $pt ) ) {
				return;
			}
		}

		$this->invalidate_for_post( $post_id );
	}

	/**
	 * Handle AIOSEO 4/5 custom-table post metadata updates.
	 */
	public function on_aioseo_post_saved( int $post_id ): void {
		if ( $post_id <= 0 || ! $this->is_llms_enabled() ) {
			return;
		}
		if ( function_exists( 'get_post_type' ) ) {
			$pt = (string) get_post_type( $post_id );
			if ( '' !== $pt && ! $this->is_tracked_post_type( $pt ) ) {
				return;
			}
		}
		$this->invalidate_for_post( $post_id );
	}

	/**
	 * Immediately delete cached /llms.txt data and purge front-end caches when site privacy,
	 * membership/LMS plugin activation, or global SEO indexing settings change.
	 */
	public function on_privacy_or_plugin_change(): void {
		if ( ! $this->is_llms_enabled() ) {
			return;
		}

		$this->delete_static_llms_file();

		$urls = array();
		if ( function_exists( 'home_url' ) ) {
			$urls[] = (string) home_url( '/llms.txt' );
		}
		$this->purge_urls( $urls );
		$this->schedule_llms_rebuild();
	}

	/**
	 * Handle post status transitions (e.g. publish -> private/draft).
	 *
	 * @param string $new_status New post status.
	 * @param string $old_status Old post status.
	 * @param object $post       WP_Post object.
	 */
	public function on_post_status_transition( string $new_status, string $old_status, object $post ): void {
		if ( ! $this->is_llms_enabled() ) {
			return;
		}
		if ( $new_status === $old_status && 'publish' !== $new_status ) {
			return;
		}

		$post_id = isset( $post->ID ) ? (int) $post->ID : 0;
		if ( $post_id <= 0 ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $this->is_tracked_post_type( (string) ( $post->post_type ?? '' ) ) ) {
			return;
		}

		$this->invalidate_for_post( $post_id );
	}

	/**
	 * Handle post updates.
	 *
	 * @param int    $post_id Post ID.
	 * @param object $post    WP_Post object.
	 */
	public function on_post_saved( int $post_id, object $post ): void {
		if ( ! $this->is_llms_enabled() ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$status = isset( $post->post_status ) ? (string) $post->post_status : '';
		if ( 'auto-draft' === $status ) {
			return;
		}
		if ( ! $this->is_tracked_post_type( (string) ( $post->post_type ?? '' ) ) ) {
			return;
		}

		$this->invalidate_for_post( $post_id );
	}

	/**
	 * Handle post deletion.
	 *
	 * @param int         $post_id Post ID.
	 * @param object|null $post    Deleted WP_Post object when provided by WP 5.5+.
	 */
	public function on_post_deleted( int $post_id, ?object $post = null ): void {
		if ( $post_id <= 0 || ! $this->is_llms_enabled() ) {
			return;
		}
		if ( null !== $post && isset( $post->post_type ) && ! $this->is_tracked_post_type( (string) $post->post_type ) ) {
			return;
		}

		$this->invalidate_for_post( $post_id );
	}

	/**
	 * Invalidate generated /llms.txt cache, schedule background rebuild, and purge /llms.txt URL cache.
	 */
	public function invalidate_for_post( int $post_id ): void {
		unset( $post_id );
		if ( ! $this->is_llms_enabled() ) {
			return;
		}

		$urls = array();
		if ( function_exists( 'home_url' ) ) {
			$urls[] = (string) home_url( '/llms.txt' );
		}

		$this->delete_static_llms_file();
		$this->schedule_llms_rebuild();
		$this->purge_urls( $urls );
	}

	/**
	 * Delete the database-stored /llms.txt cache so stale or restricted summaries cannot persist.
	 */
	public function delete_static_llms_file(): void {
		Installer::clear_llms_cache();
	}

	/**
	 * Schedule single background WP-Cron event to rebuild the database-stored /llms.txt cache.
	 */
	public function schedule_llms_rebuild(): void {
		$settings   = Settings::get();
		$is_private = function_exists( 'get_option' ) && '0' === (string) get_option( 'blog_public', '1' );

		if ( empty( $settings['llms_enabled'] ) || $is_private ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}

		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_schedule_single_event( time() + 5, self::CRON_HOOK );
			}
		}
	}

	/**
	 * Purge specific URLs across common WordPress cache plugins without modifying their settings.
	 *
	 * @param string[] $urls URLs to purge.
	 */
	public function purge_urls( array $urls ): void {
		if ( empty( $urls ) ) {
			return;
		}

		// LiteSpeed Cache.
		if ( function_exists( 'do_action' ) ) {
			foreach ( $urls as $url ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoking LiteSpeed Cache public purge hook.
				do_action( 'litespeed_purge_url', $url );
			}
		}

		// WP Rocket.
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( $urls );
		}

		// W3 Total Cache.
		if ( function_exists( 'w3tc_flush_url' ) ) {
			foreach ( $urls as $url ) {
				w3tc_flush_url( $url );
			}
		}

		// WP Super Cache.
		if ( function_exists( 'wpsc_delete_url_cache' ) ) {
			foreach ( $urls as $url ) {
				wpsc_delete_url_cache( $url );
			}
		}
	}

	private function is_llms_enabled(): bool {
		$settings = Settings::get();
		return ! empty( $settings['llms_enabled'] );
	}

	private function is_tracked_post_type( string $post_type ): bool {
		$clean = strtolower( trim( $post_type ) );
		if ( '' === $clean || 'revision' === $clean ) {
			return false;
		}
		$settings = Settings::get();
		$allowed  = isset( $settings['llms_post_types'] ) && is_array( $settings['llms_post_types'] )
			? $settings['llms_post_types']
			: array( 'page', 'post' );

		return in_array( $clean, $allowed, true );
	}
}
