<?php
/**
 * Safe Co-Existing /llms.txt Generator & Virtual Route Handler.
 *
 * Key invariants from Blueprint v4.0:
 * 1. Disabled by default on activation (llms_enabled = false).
 * 2. Yield immediately if a physical llms.txt or another plugin (Yoast, Rank Math,
 *    Website LLMs.txt) already provides /llms.txt.
 * 3. Stores generated output in a database option (autoload disabled; never files,
 *    never WP transients). Full content summaries build asynchronously in WP-Cron
 *    under a non-autoloaded build lock; cold-cache public requests serve a lightweight
 *    title + URL index without running the_content.
 * 4. Both candidate queries and item summaries run as logged-out user 0 through
 *    PublicGate (fail-closed on supported membership/LMS plugins, no Woo system pages),
 *    escape Markdown link syntax in titles, and restrict links strictly to home_url() host.
 *
 * @package TimelygpAgentFriendly\Modules
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Modules;

use TimelygpAgentFriendly\Admin\ConflictGuard;
use TimelygpAgentFriendly\Database\Installer;
use TimelygpAgentFriendly\Support\CacheInvalidator;
use TimelygpAgentFriendly\Support\SafeHttp;
use TimelygpAgentFriendly\Support\Settings;
use TimelygpAgentFriendly\Support\TextSanitizer;

final class LlmsGenerator {
	private PublicGate $public_gate;
	private ConflictGuard $conflict_guard;

	public function __construct( PublicGate $public_gate, ConflictGuard $conflict_guard ) {
		$this->public_gate    = $public_gate;
		$this->conflict_guard = $conflict_guard;
	}

	/**
	 * Register background cron builder, virtual /llms.txt handler, and optional <link> tag.
	 */
	public function register(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( CacheInvalidator::CRON_HOOK, array( $this, 'rebuild_static_file' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve_llms_txt' ), 1 );
		add_action( 'wp_head', array( $this, 'maybe_output_head_link' ), 5 );
	}

	/**
	 * Whether TimelyGP Agent Friendly's own /llms.txt handler is enabled AND not yielding to another source.
	 */
	public function is_active_provider(): bool {
		$settings = Settings::get();
		if ( empty( $settings['llms_enabled'] ) ) {
			return false;
		}
		if ( function_exists( 'get_option' ) && '0' === (string) get_option( 'blog_public', '1' ) ) {
			return false;
		}
		if ( ! empty( $this->public_gate->detect_membership_lms_plugins() )
			&& ( ! function_exists( 'has_filter' ) || ! has_filter( 'timelygp_agent_friendly_membership_post_access' ) )
		) {
			return false;
		}
		return null === $this->conflict_guard->detect_external_llms_provider();
	}

	/**
	 * Output <link rel="llms-txt"> in <head> only when explicitly enabled by site owner.
	 */
	public function maybe_output_head_link(): void {
		$settings = Settings::get();
		if ( empty( $settings['link_headers_enabled'] ) || ! $this->is_active_provider() ) {
			return;
		}

		if ( function_exists( 'home_url' ) && function_exists( 'esc_url' ) ) {
			echo '<link rel="llms-txt" href="' . esc_url( (string) home_url( '/llms.txt' ) ) . '" />' . "\n";
		}
	}

	/**
	 * Serve /llms.txt cleanly if requested and TimelyGP Agent Friendly is the active provider.
	 */
	public function maybe_serve_llms_txt(): void {
		if ( ! $this->is_active_provider() ) {
			return;
		}

		$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		$path    = (string) wp_parse_url( $req_uri, PHP_URL_PATH );

		$home_path = '';
		if ( function_exists( 'home_url' ) ) {
			$home_path = rtrim( (string) wp_parse_url( (string) home_url( '/' ), PHP_URL_PATH ), '/' );
		}

		if ( $path !== $home_path . '/llms.txt' ) {
			return;
		}

		$content = $this->read_or_build_for_public_request();
		if ( '' === $content ) {
			return;
		}

		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
			header( 'Cache-Control: public, max-age=300' );
		}

		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text Markdown response with Content-Type: text/plain; charset=utf-8.
		exit;
	}

	/**
	 * Rebuild the database-stored /llms.txt cache in background cron/CLI context.
	 */
	public function rebuild_static_file(): bool {
		if ( ! $this->is_active_provider() ) {
			Installer::clear_llms_cache();
			return false;
		}

		// Never build the cache while an admin screen is rendering.
		if ( function_exists( 'is_admin' ) && is_admin() && ( ! function_exists( 'wp_doing_cron' ) || ! wp_doing_cron() ) ) {
			return false;
		}

		if ( ! Installer::acquire_llms_build_lock( 60 ) ) {
			return false;
		}

		try {
			$markdown = $this->generate_markdown_from_wp( false );
			if ( '' === $markdown ) {
				Installer::clear_llms_cache();
				return false;
			}

			Installer::set_llms_cache( $markdown );
			return true;
		} finally {
			Installer::release_llms_build_lock();
		}
	}

	/**
	 * Pure deterministic Markdown formatter for /llms.txt given pre-fetched items
	 * (used directly by unit tests, REST preview, cold-cache fallback, and background builder).
	 *
	 * @param string                                                      $site_name              Site title.
	 * @param string                                                      $site_description       Site tagline.
	 * @param string                                                      $home_url               Canonical home URL.
	 * @param array<int, array{post:object, url:string, section?:string}> $candidates             Candidate posts + URLs.
	 * @param array<string, mixed>                                        $env_override           Optional PublicGate overrides for tests.
	 * @param bool                                                        $lightweight_no_content Skip the_content rendering (titles, URLs, and raw excerpts only).
	 */
	public function build_document(
		string $site_name,
		string $site_description,
		string $home_url,
		array $candidates,
		array $env_override = array(),
		bool $lightweight_no_content = false
	): string {
		$http       = new SafeHttp( $home_url );
		$clean_name = TextSanitizer::escape_markdown_title( '' !== trim( $site_name ) ? $site_name : 'Website', 120 );
		$clean_desc = TextSanitizer::sanitize_plain_line( $site_description, 240 );

		$lines   = array();
		$lines[] = '# ' . $clean_name;
		$lines[] = '';
		if ( '' !== $clean_desc ) {
			$lines[] = '> ' . $clean_desc;
			$lines[] = '';
		}

		$grouped = array();
		foreach ( $candidates as $item ) {
			$post = $item['post'] ?? null;
			$url  = isset( $item['url'] ) ? trim( (string) $item['url'] ) : '';

			if ( ! is_object( $post ) || '' === $url ) {
				continue;
			}

			// Enforce same-host URL policy.
			if ( ! $http->is_same_home_host( $url ) ) {
				continue;
			}

			// Enforce fail-closed PublicGate.
			if ( ! $this->public_gate->is_post_public( $post, $env_override ) ) {
				continue;
			}

			$raw_title  = isset( $post->post_title ) ? (string) $post->post_title : '';
			$safe_title = TextSanitizer::escape_markdown_title( '' !== trim( $raw_title ) ? $raw_title : 'Untitled', 140 );
			$safe_url   = str_replace( array( '(', ')', ' ', "\r", "\n" ), array( '%28', '%29', '%20', '', '' ), $url );

			if ( $lightweight_no_content ) {
				$raw_excerpt = isset( $post->post_excerpt ) ? trim( (string) $post->post_excerpt ) : '';
				$summary     = '' !== $raw_excerpt ? TextSanitizer::sanitize_plain_line( $raw_excerpt, 180 ) : '';
			} else {
				$summary = $this->public_gate->render_public_summary( $post, 180, $env_override );
			}

			$section_raw = isset( $item['section'] ) ? (string) $item['section'] : ( isset( $post->post_type ) ? ucfirst( (string) $post->post_type ) . 's' : 'Pages' );
			$section     = TextSanitizer::escape_markdown_title( $section_raw, 60 );

			$entry                 = '- [' . $safe_title . '](' . $safe_url . ')' . ( '' !== $summary ? ': ' . $summary : '' );
			$grouped[ $section ][] = $entry;
		}

		foreach ( $grouped as $section_heading => $entries ) {
			$lines[] = '## ' . $section_heading;
			$lines[] = '';
			foreach ( $entries as $entry_line ) {
				$lines[] = $entry_line;
			}
			$lines[] = '';
		}

		return rtrim( implode( "\n", $lines ) ) . "\n";
	}

	/**
	 * Generate non-persisted preview for admin Fix Preview modal (safe snippet, never cached).
	 */
	public function generate_preview(): string {
		$site_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'WordPress Site';
		$site_desc = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'description' ) : '';
		$home_url  = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '';

		$candidates = $this->query_wp_candidates( 15 );
		return $this->build_document(
			$site_name,
			$site_desc,
			$home_url,
			$candidates,
			array( 'allow_in_test' => true )
		);
	}

	private function read_or_build_for_public_request(): string {
		if ( ! $this->is_active_provider() ) {
			return '';
		}

		$cached = Installer::get_llms_cache();
		if ( '' !== $cached ) {
			return $cached;
		}

		// Cold cache on a public front-end request: schedule background cron build for full summaries
		// and serve a fast lightweight index (titles + URLs + raw excerpts, never running the_content).
		( new CacheInvalidator() )->schedule_llms_rebuild();

		return $this->generate_markdown_from_wp( true );
	}

	private function generate_markdown_from_wp( bool $lightweight_no_content = false ): string {
		$settings  = Settings::get();
		$max_items = (int) ( $settings['llms_max_items'] ?? 50 );
		$site_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'WordPress Site';
		$site_desc = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'description' ) : '';
		$home_url  = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '';

		$candidates = $this->query_wp_candidates( $max_items );
		return $this->build_document( $site_name, $site_desc, $home_url, $candidates, array(), $lightweight_no_content );
	}

	/**
	 * Query candidate published posts strictly as logged-out user ID 0 so third-party
	 * query filters never expose current-visitor restricted posts.
	 *
	 * @return array<int, array{post:object, url:string, section:string}>
	 */
	private function query_wp_candidates( int $limit ): array {
		if ( ! function_exists( 'get_posts' ) || ! function_exists( 'get_permalink' ) ) {
			return array();
		}

		$settings   = Settings::get();
		$post_types = isset( $settings['llms_post_types'] ) && is_array( $settings['llms_post_types'] )
			? $settings['llms_post_types']
			: array( 'page', 'post' );

		$previous_user_id = 0;
		$can_switch_user  = function_exists( 'get_current_user_id' ) && function_exists( 'wp_set_current_user' );

		if ( $can_switch_user ) {
			$previous_user_id = (int) get_current_user_id();
			if ( 0 !== $previous_user_id ) {
				wp_set_current_user( 0 );
			}
		}

		try {
			$posts = get_posts(
				array(
					'post_type'        => $post_types,
					'post_status'      => 'publish',
					'posts_per_page'   => $limit,
					'orderby'          => array(
						'menu_order' => 'ASC',
						'date'       => 'DESC',
					),
					'suppress_filters' => false,
					'has_password'     => false,
				)
			);

			if ( ! is_array( $posts ) ) {
				return array();
			}

			$items = array();
			foreach ( $posts as $post ) {
				if ( ! is_object( $post ) || empty( $post->ID ) ) {
					continue;
				}
				$url = get_permalink( (int) $post->ID );
				if ( ! is_string( $url ) || '' === $url ) {
					continue;
				}
				$pt_label = 'page' === ( $post->post_type ?? '' ) ? 'Key Pages' : 'Recent Articles';
				$items[]  = array(
					'post'    => $post,
					'url'     => $url,
					'section' => $pt_label,
				);
			}

			return $items;
		} finally {
			if ( $can_switch_user && 0 !== $previous_user_id ) {
				wp_set_current_user( $previous_user_id );
			}
		}
	}
}
