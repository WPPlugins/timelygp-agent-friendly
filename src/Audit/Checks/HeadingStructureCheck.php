<?php
/**
 * AG-READ-03: Clean Heading Outline & Semantic Landmarks (<main>, <nav>).
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;
use TimelygpAgentFriendly\Support\TextSanitizer;

final class HeadingStructureCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-READ-03';
	}

	public function get_title(): string {
		return __( 'Clean Heading Outline & Semantic Landmarks', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'read';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 10,
			'saas'        => 6,
			'woocommerce' => 4,
		);
	}

	public function is_p0_cap(): bool {
		return false;
	}

	public function run( array $context ): CheckResult {
		$page_res = $context['page_response'] ?? null;
		if ( ! is_array( $page_res ) || empty( $page_res['ok'] ) || 200 !== (int) ( $page_res['status'] ?? 0 ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Target page HTML unavailable; heading outline and landmarks could not be parsed.'
			);
		}

		$visible_html = TextSanitizer::strip_hidden_html( (string) ( $page_res['body'] ?? '' ) );

		$has_main = 1 === preg_match( '/<(?:main\b|[^>]+role\s*=\s*["\']main["\'])/i', $visible_html );
		$has_nav  = 1 === preg_match( '/<(?:nav\b|[^>]+role\s*=\s*["\']navigation["\'])/i', $visible_html );

		$levels   = array();
		$h1_count = 0;
		if ( preg_match_all( '/<h([1-6])\b[^>]*>([\s\S]*?)<\/h\1>/i', $visible_html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$lvl  = (int) $m[1];
				$text = trim( TextSanitizer::extract_visible_text( $m[2] ) );
				if ( '' === $text ) {
					continue;
				}
				$levels[] = $lvl;
				if ( 1 === $lvl ) {
					++$h1_count;
				}
			}
		}

		$problems = array();
		if ( 0 === $h1_count ) {
			$problems[] = 'missing <h1> heading';
		} elseif ( $h1_count > 1 ) {
			$problems[] = sprintf( 'multiple <h1> headings (%d found)', $h1_count );
		}

		$prev = 0;
		foreach ( $levels as $lvl ) {
			if ( $prev > 0 && $lvl > $prev + 1 ) {
				$problems[] = sprintf( 'skipped heading level (h%d → h%d)', $prev, $lvl );
				break;
			}
			$prev = $lvl;
		}

		if ( ! $has_main ) {
			$problems[] = 'missing <main> landmark';
		}
		if ( ! $has_nav ) {
			$problems[] = 'missing <nav> landmark';
		}

		if ( ! empty( $problems ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Semantic structure issues found: ' . implode( '; ', $problems ) . '.',
				'Heading sequence: [' . implode( ', ', array_map( static fn( int $l ): string => 'H' . $l, array_slice( $levels, 0, 12 ) ) ) . ']',
				'Use exactly one <h1> per page, follow sequential <h2>/<h3> nesting without skipping levels, and wrap primary content in <main> and menus in <nav>.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Page has a single <h1>, sequential heading hierarchy, and semantic <main> and <nav> landmarks.'
		);
	}
}
