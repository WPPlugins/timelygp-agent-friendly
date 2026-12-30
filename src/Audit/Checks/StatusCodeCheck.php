<?php
/**
 * AG-READ-02: True HTTP 404 Status Code (No Soft-404).
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class StatusCodeCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-READ-02';
	}

	public function get_title(): string {
		return __( 'True HTTP 404 Status (No Soft-404)', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'read';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 4,
			'saas'        => 4,
			'woocommerce' => 4,
		);
	}

	public function is_p0_cap(): bool {
		return false;
	}

	public function run( array $context ): CheckResult {
		$not_found_res = $context['not_found_response'] ?? null;

		if ( ! is_array( $not_found_res ) || empty( $not_found_res['ok'] ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Could not probe non-existent URL locally to verify HTTP 404 behavior.',
				(string) ( $not_found_res['error_message'] ?? '' )
			);
		}

		$status    = (int) ( $not_found_res['status'] ?? 0 );
		$redirects = (int) ( $not_found_res['redirects'] ?? 0 );

		if ( 404 === $status || 410 === $status ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_PASS,
				sprintf( 'Missing URLs accurately return HTTP %d.', $status )
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_FAIL,
			sprintf( 'Non-existent URL returned HTTP %d (%d redirect hops) instead of HTTP 404 (Soft-404).', $status, $redirects ),
			'Probe returned HTTP ' . $status . ' at ' . (string) ( $not_found_res['final_url'] ?? '' ),
			'Disable catch-all 404-to-homepage redirect plugins or broken rewrite rules so missing pages return a real HTTP 404 status.'
		);
	}
}
