<?php
/**
 * AG-ACT-02: Layout Stability (Lab CLS <= 0.1).
 *
 * Returns STATUS_NOT_MEASURED (excluded from score denominator) unless external
 * browser-measured lab CLS data is provided in the scan context.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class LabClsCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-ACT-02';
	}

	public function get_title(): string {
		return __( 'Layout Stability (Lab CLS <= 0.1)', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'act';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 3,
			'saas'        => 3,
			'woocommerce' => 4,
		);
	}

	public function is_p0_cap(): bool {
		return false;
	}

	public function run( array $context ): CheckResult {
		if ( ! array_key_exists( 'external_cls', $context ) || null === $context['external_cls'] || ! is_numeric( $context['external_cls'] ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Lab Cumulative Layout Shift requires a real browser engine and cannot be measured by local PHP. Excluded from score denominator.'
			);
		}

		$cls = (float) $context['external_cls'];
		if ( $cls <= 0.1 ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_PASS,
				sprintf( 'Lab Cumulative Layout Shift is %.3f (<= 0.10 threshold).', $cls )
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_FAIL,
			sprintf( 'Lab Cumulative Layout Shift is %.3f (> 0.10), causing visual target shifts for browser agents.', $cls ),
			sprintf( 'CLS = %.3f', $cls ),
			'Set explicit width and height attributes on images, embeds, and dynamic banners to prevent layout shifts.'
		);
	}
}
