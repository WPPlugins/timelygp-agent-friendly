<?php
/**
 * AG-FIND-03: /llms.txt Presence & Format Validation (Any Source).
 *
 * Counts valid /llms.txt served by Yoast, Rank Math, Elementor, physical file,
 * or TimelyGP Agent Friendly. Fails on Soft-200 HTML pages or files > 100,000 characters.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class LlmsTxtCheck implements CheckInterface {
	public const MAX_CHARS = 100000;

	public function get_id(): string {
		return 'AG-FIND-03';
	}

	public function get_title(): string {
		return __( '/llms.txt Presence & Format', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'find';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 3,
			'saas'        => 3,
			'woocommerce' => 2,
		);
	}

	public function is_p0_cap(): bool {
		return false;
	}

	public function run( array $context ): CheckResult {
		$llms_res = $context['llms_response'] ?? null;

		if ( ! is_array( $llms_res ) || empty( $llms_res['ok'] ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Could not fetch /llms.txt locally to verify availability.',
				(string) ( $llms_res['error_message'] ?? '' )
			);
		}

		$status = (int) ( $llms_res['status'] ?? 0 );
		$body   = trim( (string) ( $llms_res['body'] ?? '' ) );

		if ( 200 !== $status || '' === $body ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( '/llms.txt is not active (HTTP %d).', $status ),
				'HTTP status ' . $status . ' on /llms.txt',
				'Enable /llms.txt in TimelyGP Agent Friendly or your SEO plugin to provide a concise Markdown site index.',
				'enable_llms'
			);
		}

		// Reject soft-200 HTML theme pages masquerading as /llms.txt.
		if ( 1 === preg_match( '/^\s*(?:<!doctype\s+html|<html\b|<head\b|<body\b)/i', $body ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'/llms.txt returned an HTML page (Soft-200) instead of plain Markdown.',
				substr( $body, 0, 180 ),
				'Serve /llms.txt with Content-Type: text/plain and Markdown headings/links rather than an HTML template.',
				'enable_llms'
			);
		}

		$char_len = function_exists( 'mb_strlen' ) ? mb_strlen( $body, 'UTF-8' ) : strlen( $body );
		if ( $char_len > self::MAX_CHARS ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( '/llms.txt exceeds the 100,000-character context budget (%d chars).', $char_len ),
				'Length: ' . $char_len . ' characters',
				'Keep /llms.txt concise (key pages & summaries under 100,000 characters).'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			sprintf( 'Valid /llms.txt detected (%d characters).', $char_len )
		);
	}
}
