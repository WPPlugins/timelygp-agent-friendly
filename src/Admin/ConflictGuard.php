<?php
/**
 * Read-Only Environment & Co-existence Inspector (Conflict Guard).
 *
 * STRICT RULE: ConflictGuard ONLY detects and reports active plugins, CDNs,
 * caching layers, and physical files. It NEVER disables, edits, or unhooks
 * any third-party plugin.
 *
 * @package TimelygpAgentFriendly\Admin
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Admin;

use TimelygpAgentFriendly\Support\SafeHttp;

final class ConflictGuard {
	private SafeHttp $http;

	public function __construct( SafeHttp $http ) {
		$this->http = $http;
	}

	/**
	 * Build complete read-only environment & co-existence report.
	 *
	 * @return array<string, mixed>
	 */
	public function get_report(): array {
		$seo_plugins   = $this->detect_seo_plugins();
		$cache_plugins = $this->detect_cache_layers();
		$builders      = $this->detect_page_builders();
		$cloudflare    = $this->detect_cloudflare();
		$woocommerce   = class_exists( 'WooCommerce' ) || function_exists( 'WC' );
		$physical_rob  = defined( 'ABSPATH' ) && is_file( ABSPATH . 'robots.txt' );
		$subdir_path   = $this->http->get_home_subdir();
		$physical_llms = defined( 'ABSPATH' ) && is_file( ABSPATH . 'llms.txt' );
		$ext_llms      = $this->detect_external_llms_provider();

		$notices = array();

		if ( $physical_rob ) {
			$notices[] = array(
				'level'   => 'warning',
				'code'    => 'physical_robots_txt',
				'message' => __( 'A physical robots.txt file exists in your WordPress root. WordPress cannot run its virtual robots_txt filter until you copy rules manually or remove the static file.', 'timelygp-agent-friendly' ),
			);
		}

		if ( '' !== $subdir_path ) {
			$notices[] = array(
				'level'   => 'warning',
				'code'    => 'subdirectory_robots_txt',
				'message' => sprintf(
					/* translators: %s: WordPress installation subdirectory path. */
					__( 'WordPress is installed in a subdirectory (%s). Per RFC 9309, crawlers read /robots.txt at the domain root, where WordPress disables virtual robots.txt rewrites. Copy the previewed rules into your root /robots.txt.', 'timelygp-agent-friendly' ),
					$subdir_path
				),
			);
		}

		if ( null !== $ext_llms ) {
			$notices[] = array(
				'level'   => 'info',
				'code'    => 'external_llms_txt',
				'message' => sprintf(
					/* translators: %s: name of the plugin or physical file serving /llms.txt. */
					__( '/llms.txt is already provided by %s. TimelyGP Agent Friendly leaves it untouched and audits it directly.', 'timelygp-agent-friendly' ),
					$ext_llms
				),
			);
		}

		if ( $cloudflare ) {
			$notices[] = array(
				'level'   => 'info',
				'code'    => 'cloudflare_detected',
				'message' => __( 'Cloudflare detected. For Markdown delivery, prefer Cloudflare\'s edge "Markdown for Agents" feature rather than PHP routes, and align your Content-Signal header with your bot policy.', 'timelygp-agent-friendly' ),
			);
		}

		if ( ! empty( $builders['meta_only'] ) ) {
			$notices[] = array(
				'level'   => 'info',
				'code'    => 'meta_page_builders',
				'message' => sprintf(
					/* translators: %s: comma-separated list of detected page builders. */
					__( 'Page builder (%s) detected. Some builder layouts store content in post meta; verify raw SSR HTML readability in Audit.', 'timelygp-agent-friendly' ),
					implode( ', ', $builders['meta_only'] )
				),
			);
		}

		return array(
			'coexistence_ok'         => ! $physical_rob,
			'seo_plugins'            => $seo_plugins,
			'cache_layers'           => $cache_plugins,
			'page_builders'          => $builders['all'],
			'cloudflare_detected'    => $cloudflare,
			'woocommerce_active'     => $woocommerce,
			'physical_robots_txt'    => $physical_rob,
			'physical_llms_txt'      => $physical_llms,
			'external_llms_provider' => $ext_llms,
			'notices'                => $notices,
		);
	}

	/**
	 * Detect whether a third-party SEO plugin or physical file already serves /llms.txt.
	 * Checks known plugins via their native APIs first (e.g., Yoast writes ABSPATH/llms.txt
	 * when enable_llms_txt is active, so reporting "Yoast SEO" is clearer than "Physical file").
	 */
	public function detect_external_llms_provider(): ?string {
		if ( class_exists( 'WPSEO_Options' ) && method_exists( 'WPSEO_Options', 'get' ) ) {
			if ( ! empty( \WPSEO_Options::get( 'enable_llms_txt' ) ) ) {
				return 'Yoast SEO';
			}
		}

		if ( function_exists( 'get_option' ) ) {
			$yoast = get_option( 'wpseo', array() );
			if ( is_array( $yoast ) && ! empty( $yoast['enable_llms_txt'] ) ) {
				return 'Yoast SEO';
			}

			$rm_modules = get_option( 'rank_math_modules', array() );
			if ( is_array( $rm_modules ) && in_array( 'llms-txt', $rm_modules, true ) ) {
				return 'Rank Math SEO';
			}
		}

		if ( class_exists( 'Website_LLMs_Txt' ) || defined( 'WEBSITE_LLMS_TXT_VERSION' ) ) {
			return 'Website LLMs.txt plugin';
		}

		if ( defined( 'ABSPATH' ) && is_file( ABSPATH . 'llms.txt' ) ) {
			return 'Physical llms.txt file';
		}

		return null;
	}

	/**
	 * @return string[]
	 */
	private function detect_seo_plugins(): array {
		$found = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$found[] = 'Yoast SEO';
		}
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			$found[] = 'Rank Math';
		}
		if ( function_exists( 'aioseo' ) || defined( 'AIOSEO_VERSION' ) ) {
			$found[] = 'All in One SEO';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			$found[] = 'SEOPress';
		}
		return $found;
	}

	/**
	 * @return string[]
	 */
	private function detect_cache_layers(): array {
		$found = array();
		if ( defined( 'LSCWP_V' ) ) {
			$found[] = 'LiteSpeed Cache';
		}
		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$found[] = 'WP Rocket';
		}
		if ( defined( 'W3TC' ) ) {
			$found[] = 'W3 Total Cache';
		}
		if ( defined( 'WPCACHEHOME' ) ) {
			$found[] = 'WP Super Cache';
		}
		return $found;
	}

	/**
	 * @return array{all:string[], meta_only:string[]}
	 */
	private function detect_page_builders(): array {
		$all       = array();
		$meta_only = array();

		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$all[] = 'Elementor';
		}
		if ( defined( 'BRICKS_VERSION' ) ) {
			$all[]       = 'Bricks';
			$meta_only[] = 'Bricks';
		}
		if ( defined( 'CT_VERSION' ) ) {
			$all[]       = 'Oxygen';
			$meta_only[] = 'Oxygen';
		}
		if ( defined( '__BREAKDANCE_VERSION' ) ) {
			$all[]       = 'Breakdance';
			$meta_only[] = 'Breakdance';
		}
		if ( defined( 'ET_BUILDER_VERSION' ) ) {
			$all[] = 'Divi';
		}

		return array(
			'all'       => $all,
			'meta_only' => $meta_only,
		);
	}

	private function detect_cloudflare(): bool {
		if ( defined( 'CLOUDFLARE_PLUGIN_DIR' ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		return ! empty( $_SERVER['HTTP_CF_RAY'] ) || ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] );
	}
}
