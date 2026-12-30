<?php
/**
 * Single Autoloaded Settings Manager & Sanitizer.
 *
 * CRITICAL INVARIANT: On fresh install, all public-facing outputs
 * (robots_enabled, llms_enabled, link_headers_enabled) default to FALSE
 * until explicitly enabled by a site administrator.
 *
 * @package TimelygpAgentFriendly\Support
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Support;

final class Settings {
	public const OPTION_KEY = 'timelygp_agent_friendly_settings';

	public const VALID_PROFILES = array( 'auto', 'blog', 'saas', 'woocommerce' );
	public const VALID_POLICIES = array( 'none', 'open', 'balanced_commerce', 'strict_custom' );
	public const VALID_MODES    = array( 'suggest', 'active' );

	/**
	 * Known AI crawler user-agent tokens grouped by role.
	 *
	 * @return array{live_agents:string[], search_crawlers:string[], training_crawlers:string[]}
	 */
	public static function known_bots(): array {
		return array(
			'live_agents'       => array( 'ChatGPT-User', 'Claude-User', 'Perplexity-User', 'MistralAI-User' ),
			'search_crawlers'   => array( 'OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot', 'DuckAssistBot' ),
			'training_crawlers' => array( 'GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider', 'Meta-ExternalAgent' ),
		);
	}

	/**
	 * Default settings — every public-facing modification starts OFF.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'site_profile'             => 'auto',
			'actionable_site_declared' => false,
			'robots_enabled'           => false,
			'robots_mode'              => 'suggest',
			'bot_policy'               => 'none',
			'custom_blocked_bots'      => array(),
			'content_signal_enabled'   => false,
			'llms_enabled'             => false,
			'llms_post_types'          => array( 'page', 'post' ),
			'llms_max_items'           => 50,
			'link_headers_enabled'     => false,
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Retrieve merged and sanitized settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$stored = array();
		if ( function_exists( 'get_option' ) ) {
			$raw = get_option( self::OPTION_KEY, array() );
			if ( is_array( $raw ) ) {
				$stored = $raw;
			}
		}

		return self::sanitize( array_merge( self::defaults(), $stored ) );
	}

	/**
	 * Persist sanitized settings merged over existing values.
	 *
	 * @param array<string, mixed> $partial Partial or full settings payload.
	 * @return array<string, mixed>
	 */
	public static function update( array $partial ): array {
		$current = self::get();
		$next    = self::sanitize( array_merge( $current, $partial ) );

		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION_KEY, $next, true );
		}

		return $next;
	}

	/**
	 * Resolve effective scoring profile ("blog" | "saas" | "woocommerce").
	 *
	 * @param array<string, mixed>|null $settings Optional settings array.
	 */
	public static function resolve_profile( ?array $settings = null ): string {
		$cfg     = $settings ?? self::get();
		$profile = (string) ( $cfg['site_profile'] ?? 'auto' );

		if ( in_array( $profile, array( 'blog', 'saas', 'woocommerce' ), true ) ) {
			return $profile;
		}

		if ( class_exists( 'WooCommerce' ) || function_exists( 'WC' ) ) {
			return 'woocommerce';
		}

		return 'blog';
	}

	/**
	 * Strictly sanitize user-provided settings array.
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$defaults = self::defaults();

		$site_profile = isset( $input['site_profile'] ) && is_string( $input['site_profile'] )
			? strtolower( trim( $input['site_profile'] ) )
			: $defaults['site_profile'];
		if ( ! in_array( $site_profile, self::VALID_PROFILES, true ) ) {
			$site_profile = 'auto';
		}

		$robots_mode = isset( $input['robots_mode'] ) && is_string( $input['robots_mode'] )
			? strtolower( trim( $input['robots_mode'] ) )
			: $defaults['robots_mode'];
		if ( ! in_array( $robots_mode, self::VALID_MODES, true ) ) {
			$robots_mode = 'suggest';
		}

		$bot_policy = isset( $input['bot_policy'] ) && is_string( $input['bot_policy'] )
			? strtolower( trim( $input['bot_policy'] ) )
			: $defaults['bot_policy'];
		if ( ! in_array( $bot_policy, self::VALID_POLICIES, true ) ) {
			$bot_policy = 'none';
		}

		$custom_blocked_bots = array();
		if ( isset( $input['custom_blocked_bots'] ) && is_array( $input['custom_blocked_bots'] ) ) {
			foreach ( $input['custom_blocked_bots'] as $bot ) {
				if ( ! is_string( $bot ) ) {
					continue;
				}
				$clean_bot = preg_replace( '/[^A-Za-z0-9_-]/', '', trim( $bot ) );
				if ( null !== $clean_bot && '' !== $clean_bot && strlen( $clean_bot ) <= 64 ) {
					$custom_blocked_bots[] = $clean_bot;
				}
			}
			$custom_blocked_bots = array_values( array_unique( $custom_blocked_bots ) );
		}

		$llms_post_types = array();
		if ( isset( $input['llms_post_types'] ) && is_array( $input['llms_post_types'] ) ) {
			foreach ( $input['llms_post_types'] as $pt ) {
				if ( ! is_string( $pt ) ) {
					continue;
				}
				$clean_pt = preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $pt ) ) );
				if ( null !== $clean_pt && '' !== $clean_pt && ! in_array( $clean_pt, array( 'attachment', 'revision', 'nav_menu_item' ), true ) ) {
					$llms_post_types[] = $clean_pt;
				}
			}
			$llms_post_types = array_values( array_unique( $llms_post_types ) );
		}
		if ( empty( $llms_post_types ) ) {
			$llms_post_types = array( 'page', 'post' );
		}

		$max_items = isset( $input['llms_max_items'] ) ? (int) $input['llms_max_items'] : 50;
		$max_items = max( 10, min( 200, $max_items ) );

		return array(
			'site_profile'             => $site_profile,
			'actionable_site_declared' => ! empty( $input['actionable_site_declared'] ),
			'robots_enabled'           => ! empty( $input['robots_enabled'] ),
			'robots_mode'              => $robots_mode,
			'bot_policy'               => $bot_policy,
			'custom_blocked_bots'      => $custom_blocked_bots,
			'content_signal_enabled'   => ! empty( $input['content_signal_enabled'] ),
			'llms_enabled'             => ! empty( $input['llms_enabled'] ),
			'llms_post_types'          => $llms_post_types,
			'llms_max_items'           => $max_items,
			'link_headers_enabled'     => ! empty( $input['link_headers_enabled'] ),
			'delete_data_on_uninstall' => ! empty( $input['delete_data_on_uninstall'] ),
		);
	}
}
