<?php
/**
 * AG-READ-01: Server-Rendered HTML Readability Without JavaScript (P0 Hard Cap).
 *
 * Verifies that raw HTML (without executing client-side JS) contains meaningful
 * visible prose and internal navigation links. Marks not_measured if loopback fails.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;
use TimelygpAgentFriendly\Support\TextSanitizer;

final class HtmlNoJsCheck implements CheckInterface {
	public const MIN_VISIBLE_CHARS = 200;
	public const MIN_LINKS         = 2;

	public function get_id(): string {
		return 'AG-READ-01';
	}

	public function get_title(): string {
		return __( 'Server-Rendered HTML Without JavaScript', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'read';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 15,
			'saas'        => 12,
			'woocommerce' => 10,
		);
	}

	public function is_p0_cap(): bool {
		return true;
	}

	public function run( array $context ): CheckResult {
		$page_res = $context['page_response'] ?? null;

		if ( ! is_array( $page_res ) || empty( $page_res['ok'] ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Loopback fetch failed or was blocked (host/auth/DNS); raw HTML readability could not be measured.',
				(string) ( $page_res['error_message'] ?? '' )
			);
		}

		$status = (int) ( $page_res['status'] ?? 0 );
		if ( 200 !== $status ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				sprintf( 'Target page returned HTTP %d; SSR body check skipped.', $status )
			);
		}

		$html         = (string) ( $page_res['body'] ?? '' );
		$visible_text = TextSanitizer::extract_visible_text( $html );
		$char_count   = function_exists( 'mb_strlen' ) ? mb_strlen( $visible_text, 'UTF-8' ) : strlen( $visible_text );

		// Count visible <a href="..."> links after stripping hidden/script containers.
		$visible_html = TextSanitizer::strip_hidden_html( $html );
		$link_count   = preg_match_all( '/<a\b[^>]*href\s*=\s*["\'](?!#|javascript:)[^"\']+["\']/i', $visible_html );
		$link_count   = false === $link_count ? 0 : $link_count;

		if ( $char_count < self::MIN_VISIBLE_CHARS ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( 'Raw HTML contains only %d characters of visible text without JavaScript (minimum %d required). Many AI agents do not execute client-side JS.', $char_count, self::MIN_VISIBLE_CHARS ),
				'Visible SSR text length: ' . $char_count . ' chars. Sample: ' . $visible_text,
				'Render primary body copy server-side in PHP/HTML templates instead of client-only JavaScript widgets or SPA mounts.'
			);
		}

		if ( $link_count < self::MIN_LINKS ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( 'Raw HTML contains fewer than %d crawlable <a href> navigation links (%d found).', self::MIN_LINKS, $link_count ),
				'Crawlable <a href> links in SSR HTML: ' . $link_count,
				'Use semantic <a href="..."> anchors in navigation menus instead of JS-only onClick handlers.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			sprintf( 'Page renders %d visible characters and %d crawlable links in raw HTML without JavaScript.', $char_count, $link_count )
		);
	}
}
