<?php
/**
 * AG-ACT-01: Static Accessible Names on Buttons, Links & Form Controls.
 *
 * Honest scope note: Performs deterministic static HTML inspection for missing
 * labels/accessible names (does not claim to replace full browser axe rendering).
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;
use TimelygpAgentFriendly\Support\TextSanitizer;

final class AccessibleControlsCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-ACT-01';
	}

	public function get_title(): string {
		return __( 'Static Accessible Names on Links, Buttons & Inputs', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'act';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 8,
			'saas'        => 10,
			'woocommerce' => 10,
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
				'Target page HTML unavailable; static control accessibility names could not be checked.'
			);
		}

		$html    = TextSanitizer::strip_hidden_html( (string) ( $page_res['body'] ?? '' ) );
		$unlabeled = array();

		// Collect <label for="id"> associations.
		$labeled_ids = array();
		if ( preg_match_all( '/<label\b[^>]*for\s*=\s*["\']([^"\']+)["\'][^>]*>([\s\S]*?)<\/label>/i', $html, $label_matches, PREG_SET_ORDER ) ) {
			foreach ( $label_matches as $lm ) {
				if ( '' !== trim( TextSanitizer::extract_visible_text( $lm[2] ) ) ) {
					$labeled_ids[ trim( $lm[1] ) ] = true;
				}
			}
		}

		// 1. Check <button> elements.
		if ( preg_match_all( '/<button\b([^>]*)>([\s\S]*?)<\/button>/i', $html, $btn_matches, PREG_SET_ORDER ) ) {
			foreach ( $btn_matches as $bm ) {
				$attrs = $bm[1];
				$inner = trim( TextSanitizer::extract_visible_text( $bm[2] ) );
				$img_alt = 1 === preg_match( '/<img\b[^>]*alt\s*=\s*["\']([^"\']+)["\']/i', $bm[2], $am ) ? trim( $am[1] ) : '';
				if ( '' === $inner && '' === $img_alt && ! self::has_aria_or_title( $attrs ) ) {
					$unlabeled[] = '<button> without text or aria-label';
				}
			}
		}

		// 2. Check <a href="..."> elements.
		if ( preg_match_all( '/<a\b([^>]*href\s*=\s*["\'][^"\']+["\'][^>]*)>([\s\S]*?)<\/a>/i', $html, $a_matches, PREG_SET_ORDER ) ) {
			foreach ( $a_matches as $am ) {
				$attrs   = $am[1];
				$inner   = trim( TextSanitizer::extract_visible_text( $am[2] ) );
				$img_alt = 1 === preg_match( '/<img\b[^>]*alt\s*=\s*["\']([^"\']+)["\']/i', $am[2], $im ) ? trim( $im[1] ) : '';
				if ( '' === $inner && '' === $img_alt && ! self::has_aria_or_title( $attrs ) ) {
					$unlabeled[] = '<a> icon/image link without text or aria-label';
				}
			}
		}

		// 3. Check <input> (excluding hidden, submit, reset, button, image with alt).
		// Strip wrapping <label>...</label> first so implicitly wrapped inputs pass cleanly.
		$html_outside_labels = preg_replace( '/<label\b[^>]*>[\s\S]*?<\/label>/i', ' ', $html ) ?? $html;
		if ( preg_match_all( '/<input\b([^>]*)>/i', $html_outside_labels, $in_matches ) ) {
			foreach ( $in_matches[1] as $attrs ) {
				$type = 'text';
				if ( preg_match( '/\btype\s*=\s*["\']?([a-z0-9_-]+)/i', $attrs, $tm ) ) {
					$type = strtolower( $tm[1] );
				}
				if ( in_array( $type, array( 'hidden', 'submit', 'button', 'reset' ), true ) ) {
					continue;
				}
				$id = '';
				if ( preg_match( '/\bid\s*=\s*["\']([^"\']+)["\']/i', $attrs, $idm ) ) {
					$id = trim( $idm[1] );
				}
				if ( ( '' === $id || empty( $labeled_ids[ $id ] ) ) && ! self::has_aria_or_title( $attrs ) ) {
					$unlabeled[] = sprintf( '<input type="%s"> without <label> or aria-label', $type );
				}
			}
		}

		if ( ! empty( $unlabeled ) ) {
			$count  = count( $unlabeled );
			$sample = implode( '; ', array_slice( array_values( array_unique( $unlabeled ) ), 0, 4 ) );
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( 'Found %d interactive element(s) missing static accessible names (static HTML check). Agents rely on accessible names to operate buttons, links, and forms.', $count ),
				$sample,
				'Add visible text, associated <label for="..."> elements, or descriptive aria-label attributes to icon-only buttons, links, and form inputs.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Buttons, links, and form inputs expose static accessible names (local static HTML check).'
		);
	}

	private static function has_aria_or_title( string $attrs ): bool {
		if ( preg_match( '/\baria-label\s*=\s*["\']([^"\']+)["\']/i', $attrs, $m ) && '' !== trim( $m[1] ) ) {
			return true;
		}
		if ( preg_match( '/\baria-labelledby\s*=\s*["\']([^"\']+)["\']/i', $attrs, $m ) && '' !== trim( $m[1] ) ) {
			return true;
		}
		if ( preg_match( '/\btitle\s*=\s*["\']([^"\']+)["\']/i', $attrs, $m ) && '' !== trim( $m[1] ) ) {
			return true;
		}
		return false;
	}
}
