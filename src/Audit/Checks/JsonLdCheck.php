<?php
/**
 * AG-READ-04: Valid, Non-Duplicate JSON-LD Structured Data.
 *
 * Verifies <script type="application/ld+json"> parses cleanly, declares relevant
 * Schema.org @type entities, and has no duplicate conflicting primary schemas.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class JsonLdCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-READ-04';
	}

	public function get_title(): string {
		return __( 'Valid Non-Duplicate JSON-LD Structured Data', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'read';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 14,
			'saas'        => 12,
			'woocommerce' => 8,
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
				'Target page HTML unavailable; JSON-LD blocks could not be inspected.'
			);
		}

		$html = (string) ( $page_res['body'] ?? '' );
		$blocks = self::extract_json_ld_blocks( $html );

		if ( empty( $blocks['raw'] ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'No <script type="application/ld+json"> structured data found on this page.',
				'0 JSON-LD blocks found.',
				'Output valid Schema.org JSON-LD (WebSite, Organization, Article, Service, or Product) via your SEO plugin or theme.'
			);
		}

		if ( ! empty( $blocks['parse_errors'] ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( 'Found %d malformed JSON-LD script block(s) with JSON syntax errors.', count( $blocks['parse_errors'] ) ),
				$blocks['parse_errors'][0],
				'Fix invalid JSON syntax or unescaped quotes inside application/ld+json blocks.'
			);
		}

		$types = $blocks['types'];
		if ( empty( $types ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'JSON-LD script parsed, but no Schema.org @type entities were declared.',
				'JSON-LD present without @type.',
				'Include explicit @context ("https://schema.org") and @type declarations in JSON-LD.'
			);
		}

		// Detect duplicate primary entity blocks emitted separately by multiple plugins.
		$singleton_types = array( 'WebSite', 'Product', 'Article', 'BlogPosting', 'NewsArticle' );
		$duplicates      = array();
		foreach ( $singleton_types as $st ) {
			if ( ( $blocks['block_type_counts'][ $st ] ?? 0 ) > 1 ) {
				$duplicates[] = $st . ' (×' . $blocks['block_type_counts'][ $st ] . ' separate blocks)';
			}
		}

		if ( ! empty( $duplicates ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Duplicate conflicting JSON-LD blocks detected across separate scripts: ' . implode( ', ', $duplicates ) . '.',
				'Detected types: ' . implode( ', ', array_keys( $types ) ),
				'Disable overlapping Schema output when running multiple SEO or schema plugins simultaneously.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Valid JSON-LD structured data detected (' . implode( ', ', array_keys( $types ) ) . ').'
		);
	}

	/**
	 * Extract and parse all JSON-LD blocks from HTML.
	 *
	 * @return array{
	 *   raw: string[],
	 *   parsed: array<int, mixed>,
	 *   parse_errors: string[],
	 *   types: array<string, int>,
	 *   block_type_counts: array<string, int>,
	 *   entities: array<int, array<string, mixed>>
	 * }
	 */
	public static function extract_json_ld_blocks( string $html ): array {
		$raw               = array();
		$parsed            = array();
		$parse_errors      = array();
		$types             = array();
		$block_type_counts = array();
		$entities          = array();

		if ( preg_match_all( '/<script\b[^>]*type\s*=\s*["\']application\/ld\+json["\'][^>]*>([\s\S]*?)<\/script>/i', $html, $matches ) ) {
			foreach ( $matches[1] as $script_body ) {
				$trimmed = trim( $script_body );
				if ( '' === $trimmed ) {
					continue;
				}
				$raw[]   = $trimmed;
				$decoded = json_decode( $trimmed, true );
				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
					$parse_errors[] = json_last_error_msg() . ': ' . substr( $trimmed, 0, 140 );
					continue;
				}

				$parsed[]         = $decoded;
				$types_in_script  = array();
				self::collect_entities( $decoded, $types, $types_in_script, $entities );
				foreach ( array_keys( $types_in_script ) as $t ) {
					$block_type_counts[ $t ] = ( $block_type_counts[ $t ] ?? 0 ) + 1;
				}
			}
		}

		return array(
			'raw'               => $raw,
			'parsed'            => $parsed,
			'parse_errors'      => $parse_errors,
			'types'             => $types,
			'block_type_counts' => $block_type_counts,
			'entities'          => $entities,
		);
	}

	/**
	 * Recursively collect Schema.org @type values and entity nodes.
	 *
	 * @param mixed                        $node            Decoded JSON node.
	 * @param array<string, int>           $all_types       Total count per type.
	 * @param array<string, bool>          $types_in_script Unique types in current script tag.
	 * @param array<int, array<string, mixed>> $entities    Flattened entity objects.
	 */
	private static function collect_entities( mixed $node, array &$all_types, array &$types_in_script, array &$entities ): void {
		if ( ! is_array( $node ) ) {
			return;
		}

		if ( isset( $node['@type'] ) ) {
			$entities[] = $node;
			$raw_types  = is_array( $node['@type'] ) ? $node['@type'] : array( $node['@type'] );
			foreach ( $raw_types as $t ) {
				if ( is_string( $t ) && '' !== trim( $t ) ) {
					$clean                     = trim( $t );
					$all_types[ $clean ]       = ( $all_types[ $clean ] ?? 0 ) + 1;
					$types_in_script[ $clean ] = true;
				}
			}
		}

		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				self::collect_entities( $child, $all_types, $types_in_script, $entities );
			}
		}
	}
}
