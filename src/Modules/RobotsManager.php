<?php
/**
 * RFC 9309 Compliant robots.txt Policy Manager & Parser.
 *
 * Key invariants from Blueprint v4.0:
 * 1. Disabled by default on fresh install (robots_enabled = false).
 * 2. Emits NOTHING when blog_public == 0.
 * 3. Copies all Allow/Disallow rules from the site's User-agent: * group into
 *    every named AI bot group that is allowed, because per RFC 9309 §2.2.1 a
 *    crawler matching a specific named group completely ignores User-agent: *!
 * 4. Detects physical robots.txt files and supports post-save live verification.
 *
 * @package TimelygpAgentFriendly\Modules
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Modules;

use TimelygpAgentFriendly\Support\SafeHttp;
use TimelygpAgentFriendly\Support\Settings;

final class RobotsManager {
	public const BEGIN_MARKER = '# BEGIN TimelyGP Agent Friendly Bot Policy';
	public const END_MARKER   = '# END TimelyGP Agent Friendly Bot Policy';

	private SafeHttp $http;

	public function __construct( SafeHttp $http ) {
		$this->http = $http;
	}

	/**
	 * Register WordPress filter on robots_txt at priority 999.
	 */
	public function register(): void {
		if ( ! function_exists( 'add_filter' ) ) {
			return;
		}

		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 999, 2 );
		add_action( 'send_headers', array( $this, 'maybe_send_content_signal_header' ) );
	}

	/**
	 * WordPress robots_txt filter callback.
	 *
	 * Accepts mixed parameters defensively so third-party filters returning null or int
	 * never trigger a strict_types TypeError on live /robots.txt requests.
	 *
	 * @param mixed $output Existing robots.txt output.
	 * @param mixed $public Value of blog_public option ('1', '0', bool, or int).
	 */
	public function filter_robots_txt( mixed $output, mixed $public = '1' ): string {
		$safe_output = is_string( $output ) ? $output : '';
		$settings    = Settings::get();

		if ( empty( $settings['robots_enabled'] ) || 'active' !== ( $settings['robots_mode'] ?? 'suggest' ) ) {
			return $safe_output;
		}

		$is_public = '0' !== (string) $public && false !== $public && null !== $public;
		return $this->build_robots_output( $safe_output, $settings, $is_public );
	}

	/**
	 * Send optional Content-Signal HTTP header when explicitly enabled by admin.
	 */
	public function maybe_send_content_signal_header(): void {
		if ( headers_sent() || ( function_exists( 'is_admin' ) && is_admin() ) ) {
			return;
		}

		$settings = Settings::get();
		if ( empty( $settings['robots_enabled'] ) || empty( $settings['content_signal_enabled'] ) ) {
			return;
		}

		$signal = $this->resolve_content_signal_value( (string) ( $settings['bot_policy'] ?? 'none' ) );
		if ( '' !== $signal ) {
			header( 'Content-Signal: ' . $signal );
		}
	}

	/**
	 * Pure deterministic builder for robots.txt content (used by both live filter and preview).
	 *
	 * @param string               $existing_output Current robots.txt text.
	 * @param array<string, mixed> $settings        Sanitized settings.
	 * @param bool                 $blog_public     Whether site allows indexing (blog_public != 0).
	 */
	public function build_robots_output( string $existing_output, array $settings, bool $blog_public = true ): string {
		// Never emit anything if the site owner discouraged search engines (blog_public = 0).
		if ( ! $blog_public ) {
			return $existing_output;
		}

		$policy = (string) ( $settings['bot_policy'] ?? 'none' );
		if ( 'none' === $policy ) {
			return $existing_output;
		}

		// Strip any previous TimelyGP Agent Friendly block cleanly if present.
		$clean_base = preg_replace(
			'/' . preg_quote( self::BEGIN_MARKER, '/' ) . '[\s\S]*?' . preg_quote( self::END_MARKER, '/' ) . '\s*/',
			'',
			$existing_output
		) ?? $existing_output;
		$clean_base = rtrim( $clean_base );

		$parsed         = self::parse_robots_groups( $clean_base );
		$wildcard_rules = $parsed['*'] ?? array();

		$bots          = Settings::known_bots();
		$live_and_srch = array_merge( $bots['live_agents'], $bots['search_crawlers'] );
		$training      = $bots['training_crawlers'];

		$allowed_bots = array();
		$blocked_bots = array();

		if ( 'open' === $policy ) {
			$allowed_bots = array_merge( $live_and_srch, $training );
		} elseif ( 'balanced_commerce' === $policy ) {
			$allowed_bots = $live_and_srch;
			$blocked_bots = $training;
		} elseif ( 'strict_custom' === $policy ) {
			$custom_blocked = isset( $settings['custom_blocked_bots'] ) && is_array( $settings['custom_blocked_bots'] )
				? array_map( 'strval', $settings['custom_blocked_bots'] )
				: array();
			$all_known      = array_merge( $live_and_srch, $training );
			$blocked_bots   = $custom_blocked;
			$allowed_bots   = array_values( array_diff( $all_known, $blocked_bots ) );
		}

		$lines   = array();
		$lines[] = self::BEGIN_MARKER;

		if ( ! empty( $settings['content_signal_enabled'] ) ) {
			$signal = $this->resolve_content_signal_value( $policy );
			if ( '' !== $signal ) {
				$lines[] = '# Content-Signal: ' . $signal;
			}
		}

		// Allowed named bot groups MUST inherit User-agent: * rules per RFC 9309!
		foreach ( $allowed_bots as $bot ) {
			$lines[] = 'User-agent: ' . $bot;
			if ( empty( $wildcard_rules ) ) {
				$lines[] = 'Allow: /';
			} else {
				$has_root_allow = false;
				foreach ( $wildcard_rules as $rule ) {
					$directive = 'allow' === $rule['type'] ? 'Allow' : 'Disallow';
					$lines[]   = $directive . ': ' . $rule['path'];
					if ( 'allow' === $rule['type'] && '/' === $rule['path'] ) {
						$has_root_allow = true;
					}
				}
				if ( ! $has_root_allow ) {
					$lines[] = 'Allow: /';
				}
			}
			$lines[] = '';
		}

		foreach ( $blocked_bots as $bot ) {
			$lines[] = 'User-agent: ' . $bot;
			$lines[] = 'Disallow: /';
			$lines[] = '';
		}

		// Trim trailing blank line inside marker block.
		if ( '' === end( $lines ) ) {
			array_pop( $lines );
		}
		$lines[] = self::END_MARKER;

		return ( '' !== $clean_base ? $clean_base . "\n\n" : '' ) . implode( "\n", $lines ) . "\n";
	}

	/**
	 * Fetch live /robots.txt via SafeHttp (at RFC 9309 origin root, plus ?robots=1 on
	 * subdirectory installs) and verify whether TimelyGP Agent Friendly's marker block is live.
	 *
	 * @return array{reachable:bool, has_physical_file:bool, subdirectory_install:bool, wp_filter_active:bool, marker_found:bool, status:int, body:string, message:string}
	 */
	public function verify_live_robots(): array {
		$has_physical = defined( 'ABSPATH' ) && is_file( ABSPATH . 'robots.txt' );
		$subdir       = $this->http->get_home_subdir();
		$is_subdir    = '' !== $subdir;
		$robots_url   = $this->http->get_origin_url() . '/robots.txt';
		$res          = $this->http->get( $robots_url );

		$wp_filter_active = false;
		$wp_filter_body   = '';
		if ( $is_subdir ) {
			$wp_query_res = $this->http->get( rtrim( $this->http->get_home_url(), '/' ) . '/?robots=1' );
			if ( $wp_query_res['ok'] && 200 === $wp_query_res['status'] ) {
				$wp_filter_body   = $wp_query_res['body'];
				$wp_filter_active = str_contains( $wp_filter_body, self::BEGIN_MARKER );
			}
		}

		if ( ! $res['ok'] ) {
			return array(
				'reachable'            => false,
				'has_physical_file'    => $has_physical,
				'subdirectory_install' => $is_subdir,
				'wp_filter_active'     => $wp_filter_active,
				'marker_found'         => false,
				'status'               => $res['status'],
				'body'                 => $wp_filter_body,
				'message'              => sprintf(
					/* translators: %s: transport error reason. */
					__( 'Could not fetch live /robots.txt from this server (%s).', 'timelygp-agent-friendly' ),
					(string) ( $res['error_message'] ?? __( 'unreachable', 'timelygp-agent-friendly' ) )
				),
			);
		}

		$marker_found = str_contains( $res['body'], self::BEGIN_MARKER );
		if ( $marker_found ) {
			$message = __( 'Verified: TimelyGP Agent Friendly bot policy block is active in live root /robots.txt.', 'timelygp-agent-friendly' );
		} elseif ( $is_subdir ) {
			$message = $wp_filter_active
				? sprintf(
					/* translators: %s: WordPress installation subdirectory path. */
					__( 'WordPress is in subdirectory %s (the WP robots_txt filter is active on ?robots=1, but RFC 9309 crawlers read domain-root /robots.txt). Copy the previewed block into your domain-root /robots.txt.', 'timelygp-agent-friendly' ),
					$subdir
				)
				: sprintf(
					/* translators: %s: WordPress installation subdirectory path. */
					__( 'WordPress is in subdirectory %s (the WP robots_txt filter is inactive on ?robots=1, and RFC 9309 crawlers read domain-root /robots.txt). Copy the previewed block into your domain-root /robots.txt.', 'timelygp-agent-friendly' ),
					$subdir
				);
		} elseif ( $has_physical ) {
			$message = __( 'Live /robots.txt does not contain TimelyGP Agent Friendly rules because a physical robots.txt file exists on disk.', 'timelygp-agent-friendly' );
		} else {
			$message = __( 'TimelyGP Agent Friendly marker block was not found in live /robots.txt (check Suggest mode, blog_public, or CDN cache).', 'timelygp-agent-friendly' );
		}

		return array(
			'reachable'            => true,
			'has_physical_file'    => $has_physical,
			'subdirectory_install' => $is_subdir,
			'wp_filter_active'     => $marker_found || $wp_filter_active,
			'marker_found'         => $marker_found,
			'status'               => $res['status'],
			'body'                 => 200 === $res['status'] && '' !== trim( $res['body'] ) ? $res['body'] : $wp_filter_body,
			'message'              => $message,
		);
	}

	/**
	 * Parse robots.txt into normalized lowercase user-agent groups per RFC 9309.
	 *
	 * @return array<string, array<int, array{type:string, path:string}>>
	 */
	public static function parse_robots_groups( string $robots_txt ): array {
		$groups          = array();
		$current_agents  = array();
		$seen_rule_in_gp = false;

		$lines = preg_split( '/\r\n|\r|\n/', $robots_txt ) ?: array();
		foreach ( $lines as $raw_line ) {
			// Strip comments.
			$hash_pos = strpos( $raw_line, '#' );
			$line     = false !== $hash_pos ? substr( $raw_line, 0, $hash_pos ) : $raw_line;
			$line     = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$colon_pos = strpos( $line, ':' );
			if ( false === $colon_pos ) {
				continue;
			}

			$field = strtolower( trim( substr( $line, 0, $colon_pos ) ) );
			$value = trim( substr( $line, $colon_pos + 1 ) );

			if ( 'user-agent' === $field ) {
				if ( $seen_rule_in_gp ) {
					$current_agents  = array();
					$seen_rule_in_gp = false;
				}
				if ( '' !== $value ) {
					$ua_key            = strtolower( $value );
					$current_agents[]  = $ua_key;
					$groups[ $ua_key ] = $groups[ $ua_key ] ?? array();
				}
				continue;
			}

			if ( in_array( $field, array( 'allow', 'disallow' ), true ) && ! empty( $current_agents ) ) {
				$seen_rule_in_gp = true;
				// Empty Disallow means allow everything (no-op Disallow per RFC 9309).
				if ( 'disallow' === $field && '' === $value ) {
					continue;
				}
				if ( '' === $value ) {
					continue;
				}

				foreach ( $current_agents as $ua_key ) {
					$groups[ $ua_key ][] = array(
						'type' => $field,
						'path' => $value,
					);
				}
			}
		}

		return $groups;
	}

	/**
	 * Evaluate whether a bot token is allowed to fetch a path (default "/") per RFC 9309:
	 * 1. Specific user-agent group takes complete precedence over "*" (never merged).
	 * 2. Longest matching pattern wins; ties go to Allow.
	 * 3. Missing/empty robots.txt or no matching rule = Allowed.
	 */
	public static function is_bot_allowed( string $robots_txt, string $bot_token, string $path = '/' ): bool {
		if ( '' === trim( $robots_txt ) ) {
			return true;
		}

		$groups  = self::parse_robots_groups( $robots_txt );
		$bot_key = strtolower( trim( $bot_token ) );

		$rules = null;
		if ( array_key_exists( $bot_key, $groups ) ) {
			$rules = $groups[ $bot_key ];
		} elseif ( array_key_exists( '*', $groups ) ) {
			$rules = $groups['*'];
		}

		if ( empty( $rules ) ) {
			return true;
		}

		$best_len  = -1;
		$best_type = 'allow';

		foreach ( $rules as $rule ) {
			$pattern = $rule['path'];
			if ( self::robots_pattern_matches( $pattern, $path ) ) {
				$len = strlen( $pattern );
				if ( $len > $best_len || ( $len === $best_len && 'allow' === $rule['type'] ) ) {
					$best_len  = $len;
					$best_type = $rule['type'];
				}
			}
		}

		return 'disallow' !== $best_type;
	}

	/**
	 * RFC 9309 path pattern matcher supporting '*' wildcards and trailing '$' anchor.
	 */
	private static function robots_pattern_matches( string $pattern, string $path ): bool {
		$end_anchored = str_ends_with( $pattern, '$' );
		$core         = $end_anchored ? substr( $pattern, 0, -1 ) : $pattern;

		$quoted = preg_quote( $core, '#' );
		$regex  = '#^' . str_replace( '\*', '.*', $quoted ) . ( $end_anchored ? '$' : '' ) . '#';

		return 1 === preg_match( $regex, $path );
	}

	private function resolve_content_signal_value( string $policy ): string {
		if ( 'open' === $policy ) {
			return 'ai-train=yes, search=yes, ai-input=yes';
		}
		if ( 'balanced_commerce' === $policy ) {
			return 'ai-train=no, search=yes, ai-input=yes';
		}
		return '';
	}
}
