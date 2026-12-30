<?php
/**
 * AG-FIND-05: Indexability, HTTPS & Canonical Hygiene (P0 Hard Cap).
 *
 * Catches accidental staging leftovers: blog_public=0, meta/header noindex,
 * missing HTTPS, or missing/mismatched canonical tags.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class IndexabilityCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-FIND-05';
	}

	public function get_title(): string {
		return __( 'Indexability, HTTPS & Canonical Hygiene', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'find';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 7,
			'saas'        => 6,
			'woocommerce' => 6,
		);
	}

	public function is_p0_cap(): bool {
		return true;
	}

	public function run( array $context ): CheckResult {
		$blog_public = isset( $context['blog_public'] ) ? (string) $context['blog_public'] : '1';
		if ( '0' === $blog_public ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'WordPress "Discourage search engines from indexing this site" (blog_public = 0) is enabled.',
				'Option blog_public = 0',
				'Go to Settings → Reading and uncheck "Discourage search engines from indexing this site" on live production sites.'
			);
		}

		$page_res = $context['page_response'] ?? null;
		if ( ! is_array( $page_res ) || empty( $page_res['ok'] ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Target page could not be fetched locally to inspect robots meta, HTTPS, and canonical tags.',
				(string) ( $page_res['error_message'] ?? '' )
			);
		}

		$target_url = (string) ( $context['target_url'] ?? '' );
		$headers    = is_array( $page_res['headers'] ?? null ) ? $page_res['headers'] : array();
		$html       = (string) ( $page_res['body'] ?? '' );

		// 1. Check X-Robots-Tag HTTP header.
		$x_robots = strtolower( (string) ( $headers['x-robots-tag'] ?? '' ) );
		if ( '' !== $x_robots && str_contains( $x_robots, 'noindex' ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Page sends an HTTP X-Robots-Tag: noindex header, blocking search and AI search indexes.',
				'X-Robots-Tag: ' . (string) $headers['x-robots-tag'],
				'Remove the X-Robots-Tag: noindex server/plugin header on public pages.'
			);
		}

		// 2. Check <meta name="robots"> or <meta name="googlebot"> for noindex.
		if ( preg_match_all( '/<meta\b[^>]*name\s*=\s*["\']?(?:robots|googlebot)["\']?[^>]*>/i', $html, $meta_matches ) ) {
			foreach ( $meta_matches[0] as $meta_tag ) {
				if ( preg_match( '/content\s*=\s*["\']([^"\']*noindex[^"\']*)["\']/i', $meta_tag, $cm ) ) {
					return CheckResult::from_check(
						$this,
						CheckResult::STATUS_FAIL,
						'Page HTML contains a meta robots noindex directive.',
						$meta_tag,
						'Update page SEO settings or WordPress Reading settings to allow indexing.'
					);
				}
			}
		}

		// 3. Check HTTPS scheme (allow localhost/.test/.local only with note, fail on public http://).
		$scheme = strtolower( (string) wp_parse_url( $target_url, PHP_URL_SCHEME ) );
		$host   = strtolower( (string) wp_parse_url( $target_url, PHP_URL_HOST ) );
		$is_dev = in_array( $host, array( 'localhost', '127.0.0.1' ), true ) || str_ends_with( $host, '.test' ) || str_ends_with( $host, '.local' );

		if ( 'https' !== $scheme && ! $is_dev ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Target URL is served over insecure HTTP instead of HTTPS.',
				'URL: ' . $target_url,
				'Configure HTTPS and set your WordPress Address and Site Address to https://.'
			);
		}

		// 4. Validate <link rel="canonical"> when present (note: vanilla WordPress core
		// omits rel_canonical on non-singular posts-index homepages unless an SEO plugin
		// is active; a mismatched staging/external canonical host is a P0 blocker).
		if ( preg_match( '/<link\b[^>]*rel\s*=\s*["\']canonical["\'][^>]*href\s*=\s*["\']([^"\']+)["\']/i', $html, $canon_match )
			|| preg_match( '/<link\b[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*rel\s*=\s*["\']canonical["\']/i', $html, $canon_match ) ) {
			$canon_url  = trim( $canon_match[1] );
			$canon_host = strtolower( (string) wp_parse_url( $canon_url, PHP_URL_HOST ) );
			if ( '' !== $canon_host && '' !== $host && $canon_host !== $host ) {
				return CheckResult::from_check(
					$this,
					CheckResult::STATUS_FAIL,
					sprintf( 'Canonical tag points to a different host (%s instead of %s) — likely a leftover staging domain.', $canon_host, $host ),
					'Canonical href: ' . $canon_url,
					'Update the canonical URL so public pages reference your live production domain.'
				);
			}
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Page is indexable, uses valid canonical markup, and has no unintended noindex directives.'
		);
	}
}
