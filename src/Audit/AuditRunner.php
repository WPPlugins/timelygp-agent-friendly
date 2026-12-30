<?php
/**
 * Deterministic Tier-1 Audit Runner (Synchronous / UI-Driven Loop).
 *
 * Scans homepage or any user-selected URLs strictly belonging to home_url()
 * host with zero artificial quotas (WP.org Guideline 5).
 *
 * @package TimelygpAgentFriendly\Audit
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit;

use TimelygpAgentFriendly\Admin\ConflictGuard;
use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\ExtensionRegistry;
use TimelygpAgentFriendly\Audit\Checks\AccessibleControlsCheck;
use TimelygpAgentFriendly\Audit\Checks\DeclaredMcpCheck;
use TimelygpAgentFriendly\Audit\Checks\HeadingStructureCheck;
use TimelygpAgentFriendly\Audit\Checks\HtmlNoJsCheck;
use TimelygpAgentFriendly\Audit\Checks\IdentityCheck;
use TimelygpAgentFriendly\Audit\Checks\IndexabilityCheck;
use TimelygpAgentFriendly\Audit\Checks\JsonLdCheck;
use TimelygpAgentFriendly\Audit\Checks\LabClsCheck;
use TimelygpAgentFriendly\Audit\Checks\LlmsTxtCheck;
use TimelygpAgentFriendly\Audit\Checks\PricingPlainTextCheck;
use TimelygpAgentFriendly\Audit\Checks\RobotsCheck;
use TimelygpAgentFriendly\Audit\Checks\SitemapCheck;
use TimelygpAgentFriendly\Audit\Checks\StatusCodeCheck;
use TimelygpAgentFriendly\Audit\Checks\TrustPagesCheck;
use TimelygpAgentFriendly\Audit\Checks\WooCheckoutAccessCheck;
use TimelygpAgentFriendly\Audit\Checks\WooProductSchemaCheck;
use TimelygpAgentFriendly\Audit\Checks\WooShippingReturnsCheck;
use TimelygpAgentFriendly\Support\SafeHttp;
use TimelygpAgentFriendly\Support\Settings;

final class AuditRunner {
	/**
	 * Maximum total wall-clock seconds allowed for loopback HTTP probes in a single audit call.
	 */
	public const MAX_WALL_SECONDS = 20.0;

	private SafeHttp $http;
	private ScoreCalculator $calculator;
	private AuditRepository $repository;
	private ConflictGuard $conflict_guard;

	public function __construct(
		SafeHttp $http,
		ScoreCalculator $calculator,
		AuditRepository $repository,
		ConflictGuard $conflict_guard
	) {
		$this->http           = $http;
		$this->calculator     = $calculator;
		$this->repository     = $repository;
		$this->conflict_guard = $conflict_guard;
	}

	/**
	 * Return all built-in deterministic Tier-1 CheckInterface instances.
	 *
	 * @return CheckInterface[]
	 */
	public static function core_checks(): array {
		return array(
			new RobotsCheck(),
			new SitemapCheck(),
			new LlmsTxtCheck(),
			new IndexabilityCheck(),
			new HtmlNoJsCheck(),
			new StatusCodeCheck(),
			new HeadingStructureCheck(),
			new JsonLdCheck(),
			new TrustPagesCheck(),
			new PricingPlainTextCheck(),
			new IdentityCheck(),
			new AccessibleControlsCheck(),
			new LabClsCheck(),
			new DeclaredMcpCheck(),
			new WooProductSchemaCheck(),
			new WooCheckoutAccessCheck(),
			new WooShippingReturnsCheck(),
		);
	}

	/**
	 * Run audit across one or more home-host URLs and persist snapshots.
	 *
	 * @param string[]             $urls         Target URLs (defaults to home_url('/')).
	 * @param array<string, mixed> $env_override Optional context overrides for deterministic tests.
	 * @return array<string, mixed>
	 */
	public function run_urls( array $urls = array(), array $env_override = array() ): array {
		$home_url = rtrim( $this->http->get_home_url(), '/' ) . '/';
		if ( empty( $urls ) ) {
			$urls = array( $home_url );
		}

		// Filter strictly to home host (SSRF guard).
		$valid_urls = array();
		$rejected   = array();
		foreach ( $urls as $raw_url ) {
			$candidate = trim( (string) $raw_url );
			if ( '' === $candidate ) {
				continue;
			}
			if ( $this->http->is_same_home_host( $candidate ) ) {
				$valid_urls[] = $candidate;
			} else {
				$rejected[] = $candidate;
			}
		}
		$valid_urls = array_values( array_unique( $valid_urls ) );

		if ( empty( $valid_urls ) ) {
			return array(
				'ok'            => false,
				'error_code'    => 'no_valid_home_host_urls',
				'error_message' => 'All provided URLs were empty or outside the site home host.',
				'rejected_urls' => $rejected,
			);
		}

		$settings       = $env_override['settings'] ?? Settings::get();
		$profile        = $env_override['profile'] ?? Settings::resolve_profile( $settings );
		$bot_policy     = (string) ( $settings['bot_policy'] ?? 'none' );
		$default_run_id = PHP_INT_SIZE >= 8 ? (int) round( microtime( true ) * 1000 ) : time();
		$run_id         = isset( $env_override['run_id'] ) ? (int) $env_override['run_id'] : $default_run_id;
		$scope          = count( $valid_urls ) > 1 ? 'batch' : ( rtrim( $valid_urls[0], '/' ) === rtrim( $home_url, '/' ) ? 'homepage' : 'page' );
		$wall_budget    = isset( $env_override['max_wall_seconds'] ) && is_numeric( $env_override['max_wall_seconds'] )
			? max( 0.0, (float) $env_override['max_wall_seconds'] )
			: self::MAX_WALL_SECONDS;
		$deadline       = microtime( true ) + $wall_budget;
		$loopback_dead  = false;

		// Shared site-wide probes fetched once per run (fail-fast if loopback is unreachable).
		$shared = $this->collect_shared_probes( $home_url, $profile, $env_override, $deadline, $loopback_dead );
		$checks = ExtensionRegistry::resolve_checks( self::core_checks() );

		$snapshots = array();
		foreach ( $valid_urls as $target_url ) {
			$page_res        = $env_override['page_responses'][ $target_url ] ?? $this->budgeted_get( $target_url, $deadline, $loopback_dead );
			$post_id         = $this->resolve_post_id( $target_url, $home_url );
			$is_product_page = array_key_exists( 'is_product_page', $env_override )
				? (bool) $env_override['is_product_page']
				: ( null !== $post_id && function_exists( 'get_post_type' ) && 'product' === get_post_type( (int) $post_id ) );

			$context = array_merge(
				$shared,
				array(
					'target_url'      => $target_url,
					'post_id'         => $post_id,
					'is_product_page' => $is_product_page,
					'profile'         => $profile,
					'settings'        => $settings,
					'page_response'   => $page_res,
				)
			);

			$check_results = array();
			$check_arrays  = array();
			foreach ( $checks as $check ) {
				$result          = $check->run( $context );
				$check_results[] = $result;
				$check_arrays[]  = $result->to_array();
			}

			$score_summary = $this->calculator->calculate( $check_results, $profile, $bot_policy );

			$snapshot = array(
				'post_id'       => $post_id,
				'target_url'    => $target_url,
				'run_id'        => $run_id,
				'scope'         => $scope,
				'overall_score' => $score_summary['overall_score'],
				'grade'         => $score_summary['grade'],
				'score'         => $score_summary,
				'checks'        => $check_arrays,
			);

			$row_id         = $this->repository->save( $snapshot );
			$snapshot['id'] = $row_id;
			$snapshots[]    = $snapshot;
		}

		$primary = $snapshots[0];

		if ( function_exists( 'do_action' ) ) {
			do_action( 'timelygp_agent_friendly_audit_completed', $primary );
		}

		return array(
			'ok'            => true,
			'run_id'        => $run_id,
			'primary'       => $primary,
			'snapshots'     => $snapshots,
			'rejected_urls' => $rejected,
		);
	}

	/**
	 * Fetch site-level probes once per run (/robots.txt, sitemap, /llms.txt, 404 probe, trust/woo flags).
	 *
	 * @param string               $home_url     Canonical home URL with trailing slash.
	 * @param string               $profile      Site profile.
	 * @param array<string, mixed> $env_override Optional deterministic test overrides.
	 * @return array<string, mixed>
	 */
	private function collect_shared_probes(
		string $home_url,
		string $profile,
		array $env_override,
		float $deadline,
		bool &$loopback_dead
	): array {
		$base   = rtrim( $home_url, '/' );
		$origin = $this->http->get_origin_url();

		// Per RFC 9309 §2.3, crawlers always fetch /robots.txt from the origin root.
		$robots_res = $env_override['robots_response'] ?? $this->budgeted_get( $origin . '/robots.txt', $deadline, $loopback_dead );
		$llms_res   = $env_override['llms_response'] ?? $this->budgeted_get( $base . '/llms.txt', $deadline, $loopback_dead );
		$probe_404  = $env_override['not_found_response'] ?? $this->budgeted_get( $base . '/timelygp-agent-friendly-nonexistent-probe-9f8e7d6c', $deadline, $loopback_dead );

		$sitemap_res = $env_override['sitemap_response'] ?? null;
		if ( null === $sitemap_res ) {
			foreach ( array( '/wp-sitemap.xml', '/sitemap_index.xml', '/sitemap.xml' ) as $sm_path ) {
				$candidate = $this->budgeted_get( $base . $sm_path, $deadline, $loopback_dead );
				if ( $candidate['ok'] && 200 === $candidate['status'] && ( str_contains( $candidate['body'], '<urlset' ) || str_contains( $candidate['body'], '<sitemapindex' ) ) ) {
					$sitemap_res = $candidate;
					break;
				}
				if ( null === $sitemap_res ) {
					$sitemap_res = $candidate;
				}
				if ( $loopback_dead ) {
					break;
				}
			}
		}

		$blog_public = array_key_exists( 'blog_public', $env_override )
			? (string) $env_override['blog_public']
			: ( function_exists( 'get_option' ) ? (string) get_option( 'blog_public', '1' ) : '1' );

		$trust_pages  = $env_override['trust_pages'] ?? $this->inspect_wp_trust_pages();
		$woo_info     = $env_override['woo_info'] ?? ( 'woocommerce' === $profile ? $this->inspect_woocommerce_options() : null );
		$sample_prod  = $env_override['sample_product_response'] ?? ( 'woocommerce' === $profile ? $this->fetch_sample_product( $deadline, $loopback_dead ) : null );
		$pricing_html = $env_override['pricing_html'] ?? ( 'saas' === $profile ? $this->fetch_pricing_page_html( $deadline, $loopback_dead ) : '' );

		return array(
			'robots_response'         => $robots_res,
			'sitemap_response'        => $sitemap_res,
			'llms_response'           => $llms_res,
			'not_found_response'      => $probe_404,
			'blog_public'             => $blog_public,
			'trust_pages'             => $trust_pages,
			'woo_info'                => $woo_info,
			'sample_product_response' => $sample_prod,
			'pricing_html'            => $pricing_html,
			'external_cls'            => $env_override['external_cls'] ?? null,
		);
	}

	/**
	 * @return array{about:bool, contact:bool, privacy:bool}|null
	 */
	private function inspect_wp_trust_pages(): ?array {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'get_posts' ) ) {
			return null;
		}

		$privacy_id = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		$privacy_ok = $privacy_id > 0 && function_exists( 'get_post_status' ) && 'publish' === get_post_status( $privacy_id );
		$about_ok   = false;
		$contact_ok = false;

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 60,
			)
		);

		if ( is_array( $pages ) ) {
			foreach ( $pages as $p ) {
				$slug  = strtolower( (string) ( $p->post_name ?? '' ) );
				$title = mb_strtolower( (string) ( $p->post_title ?? '' ), 'UTF-8' );
				if ( preg_match( '/\b(about|about-us|company|who-we-are)\b/u', $slug . ' ' . $title ) || str_contains( $title, 'আমাদের সম্পর্কে' ) ) {
					$about_ok = true;
				}
				if ( preg_match( '/\b(contact|contact-us|support|get-in-touch)\b/u', $slug . ' ' . $title ) || str_contains( $title, 'যোগাযোগ' ) ) {
					$contact_ok = true;
				}
				if ( preg_match( '/\b(privacy|privacy-policy)\b/u', $slug . ' ' . $title ) || str_contains( $title, 'গোপনীয়তা' ) ) {
					$privacy_ok = true;
				}
			}
		}

		return array(
			'about'   => $about_ok,
			'contact' => $contact_ok,
			'privacy' => $privacy_ok,
		);
	}

	/**
	 * @return array<string, bool>|null
	 */
	private function inspect_woocommerce_options(): ?array {
		if ( ! function_exists( 'get_option' ) ) {
			return null;
		}

		$guest_ok   = 'yes' === (string) get_option( 'woocommerce_enable_guest_checkout', 'yes' );
		$cart_id    = (int) get_option( 'woocommerce_cart_page_id', 0 );
		$check_id   = (int) get_option( 'woocommerce_checkout_page_id', 0 );
		$returns_id = (int) get_option( 'woocommerce_refund_returns_page_id', 0 );

		$cart_pub    = $cart_id > 0 && function_exists( 'get_post_status' ) && 'publish' === get_post_status( $cart_id );
		$check_pub   = $check_id > 0 && function_exists( 'get_post_status' ) && 'publish' === get_post_status( $check_id );
		$returns_pub = $returns_id > 0 && function_exists( 'get_post_status' ) && 'publish' === get_post_status( $returns_id );
		$ship_pub    = false;

		if ( function_exists( 'get_posts' ) ) {
			$pages = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'posts_per_page' => 60,
				)
			);
			if ( is_array( $pages ) ) {
				foreach ( $pages as $p ) {
					$hay = strtolower( (string) ( $p->post_name ?? '' ) . ' ' . (string) ( $p->post_title ?? '' ) );
					if ( str_contains( $hay, 'shipping' ) || str_contains( $hay, 'delivery' ) ) {
						$ship_pub = true;
					}
					if ( str_contains( $hay, 'refund' ) || str_contains( $hay, 'return' ) ) {
						$returns_pub = true;
					}
				}
			}
		}

		return array(
			'guest_checkout_enabled'              => $guest_ok,
			'cart_published'                      => $cart_pub,
			'checkout_published'                  => $check_pub,
			'returns_published'                   => $returns_pub,
			'shipping_published'                  => $ship_pub,
			'checkout_disallowed_for_live_agents' => false,
		);
	}

	/**
	 * Perform a home-host GET bounded by the total audit wall-clock budget, short-circuiting
	 * immediately once loopback transport fails or the deadline expires.
	 *
	 * @return array<string, mixed>
	 */
	private function budgeted_get( string $url, float $deadline, bool &$loopback_dead ): array {
		if ( $loopback_dead ) {
			return array(
				'ok'            => false,
				'status'        => 0,
				'headers'       => array(),
				'body'          => '',
				'final_url'     => $url,
				'redirects'     => 0,
				'error_code'    => 'loopback_unreachable',
				'error_message' => 'Skipped after earlier local loopback connection failure.',
			);
		}

		$remaining = $deadline - microtime( true );
		if ( $remaining <= 0.05 ) {
			$loopback_dead = true;
			return array(
				'ok'            => false,
				'status'        => 0,
				'headers'       => array(),
				'body'          => '',
				'final_url'     => $url,
				'redirects'     => 0,
				'error_code'    => 'audit_time_budget_exceeded',
				'error_message' => 'Skipped because the 20-second audit loopback time budget was reached.',
			);
		}

		$res = $this->http->get( $url, array( 'timeout' => $remaining ) );
		if ( SafeHttp::is_transport_failure( $res ) ) {
			$loopback_dead = true;
		}

		return $res;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function fetch_sample_product( float $deadline, bool &$loopback_dead ): ?array {
		if ( $loopback_dead || ! function_exists( 'get_posts' ) || ! function_exists( 'get_permalink' ) ) {
			return null;
		}

		$products = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'has_password'   => false,
			)
		);

		if ( ! is_array( $products ) || empty( $products[0]->ID ) ) {
			return null;
		}

		$url = get_permalink( (int) $products[0]->ID );
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}

		return $this->budgeted_get( $url, $deadline, $loopback_dead );
	}

	private function fetch_pricing_page_html( float $deadline, bool &$loopback_dead ): string {
		if ( $loopback_dead || ! function_exists( 'get_posts' ) || ! function_exists( 'get_permalink' ) ) {
			return '';
		}

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 40,
			)
		);

		if ( ! is_array( $pages ) ) {
			return '';
		}

		foreach ( $pages as $p ) {
			$slug = strtolower( (string) ( $p->post_name ?? '' ) );
			if ( in_array( $slug, array( 'pricing', 'plans', 'packages', 'services' ), true ) ) {
				$url = get_permalink( (int) $p->ID );
				if ( is_string( $url ) && '' !== $url ) {
					$res = $this->budgeted_get( $url, $deadline, $loopback_dead );
					if ( $res['ok'] && 200 === $res['status'] ) {
						return $res['body'];
					}
					if ( $loopback_dead ) {
						break;
					}
				}
			}
		}

		return '';
	}

	private function resolve_post_id( string $target_url, string $home_url ): ?int {
		if ( rtrim( $target_url, '/' ) === rtrim( $home_url, '/' ) ) {
			return null;
		}
		if ( function_exists( 'url_to_postid' ) ) {
			$pid = (int) url_to_postid( $target_url );
			return $pid > 0 ? $pid : null;
		}
		return null;
	}
}
