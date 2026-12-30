<?php
/**
 * AG-FIND-02: XML Sitemap Reachability & robots.txt Reference.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class SitemapCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-FIND-02';
	}

	public function get_title(): string {
		return __( 'XML Sitemap Reachability & Discovery', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'find';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 8,
			'saas'        => 5,
			'woocommerce' => 6,
		);
	}

	public function is_p0_cap(): bool {
		return false;
	}

	public function run( array $context ): CheckResult {
		$sitemap_res = $context['sitemap_response'] ?? null;
		$robots_res  = $context['robots_response'] ?? null;

		if ( ! is_array( $sitemap_res ) || empty( $sitemap_res['ok'] ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Could not fetch XML sitemap locally to verify reachability.',
				(string) ( $sitemap_res['error_message'] ?? '' )
			);
		}

		$status = (int) ( $sitemap_res['status'] ?? 0 );
		$body   = (string) ( $sitemap_res['body'] ?? '' );

		$is_valid_xml = 200 === $status && ( str_contains( $body, '<urlset' ) || str_contains( $body, '<sitemapindex' ) );
		if ( ! $is_valid_xml ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( 'No valid XML sitemap found (HTTP %d). AI crawlers rely on sitemaps to discover pages.', $status ),
				'Sitemap URL checked: ' . (string) ( $sitemap_res['final_url'] ?? '/wp-sitemap.xml' ),
				'Ensure WordPress core XML sitemaps or your SEO plugin sitemap is enabled and publicly reachable.'
			);
		}

		$robots_body = is_array( $robots_res ) ? (string) ( $robots_res['body'] ?? '' ) : '';
		$has_ref     = 1 === preg_match( '/^\s*Sitemap\s*:\s*https?:\/\/\S+/im', $robots_body );

		if ( ! $has_ref && is_array( $robots_res ) && ! empty( $robots_res['ok'] ) && 200 === (int) ( $robots_res['status'] ?? 0 ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'XML sitemap is reachable, but robots.txt does not include a Sitemap: directive.',
				'Valid sitemap at ' . (string) ( $sitemap_res['final_url'] ?? '/wp-sitemap.xml' ) . ' without Sitemap: line in robots.txt.',
				'Add a Sitemap: directive pointing to your site /wp-sitemap.xml URL in robots.txt.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Valid XML sitemap is reachable and discoverable.'
		);
	}
}
