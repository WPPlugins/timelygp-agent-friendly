<?php
/**
 * Deterministic v4.0 Score Calculator.
 *
 * Implements all Blueprint v4.0 §06 rules:
 * - Denominator includes ONLY applicable AND measured (pass | fail) checks.
 * - not_applicable, not_measured, and emerging checks are excluded from the denominator.
 * - Reports "Based on N of M applicable checks" and unmeasured weight %.
 * - Grade is NULL if >25% of applicable weight is unmeasured (and remains NULL until
 *   50-site empirical grade band calibration).
 * - P0 Hard Cap 59 applies ONLY when AG-FIND-01, AG-FIND-05, or AG-READ-01 has a
 *   measured fail—and does NOT apply when owner selected 'strict_custom' bot policy.
 * - If AG-FIND-01 or AG-READ-01 is not_measured, cap_status is 'unknown'.
 * - Mandatory disclaimer accompanies every score payload.
 *
 * @package TimelygpAgentFriendly\Audit
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit;

use TimelygpAgentFriendly\Api\CheckResult;

final class ScoreCalculator {
	public const DISCLAIMER = 'This is TimelyGP Agent Friendly\'s own technical checklist — not a Google or AI platform ranking.';

	/**
	 * Localized checklist disclaimer string.
	 */
	public static function get_disclaimer(): string {
		return __( 'This is TimelyGP Agent Friendly\'s own technical checklist — not a Google or AI platform ranking.', 'timelygp-agent-friendly' );
	}

	/**
	 * Calculate overall score, pillar breakdown, P0 cap state, and emerging list.
	 *
	 * @param CheckResult[] $results    Evaluated check results.
	 * @param string        $profile    Effective profile ('blog' | 'saas' | 'woocommerce').
	 * @param string        $bot_policy Active bot policy ('none' | 'open' | 'balanced_commerce' | 'strict_custom').
	 * @return array<string, mixed>
	 */
	public function calculate( array $results, string $profile = 'blog', string $bot_policy = 'none' ): array {
		$valid_profile = in_array( $profile, array( 'blog', 'saas', 'woocommerce' ), true ) ? $profile : 'blog';

		$pillars = array(
			'find' => $this->empty_pillar( __( 'Find', 'timelygp-agent-friendly' ) ),
			'read' => $this->empty_pillar( __( 'Read', 'timelygp-agent-friendly' ) ),
			'act'  => $this->empty_pillar( __( 'Act', 'timelygp-agent-friendly' ) ),
			'pay'  => $this->empty_pillar( __( 'Pay', 'timelygp-agent-friendly' ) ),
		);

		$applicable_count     = 0;
		$measured_count       = 0;
		$passed_count         = 0;
		$failed_count         = 0;
		$not_measured_count   = 0;
		$not_applicable_count = 0;

		$applicable_weight = 0;
		$measured_weight   = 0;
		$earned_weight     = 0;
		$unmeasured_weight = 0;

		$p0_failed_ids     = array();
		$p0_unmeasured_ids = array();

		foreach ( $results as $res ) {
			if ( ! $res instanceof CheckResult ) {
				continue;
			}

			if ( CheckResult::STATUS_EMERGING === $res->status || 'emerging' === $res->pillar ) {
				continue;
			}

			$pillar_key = isset( $pillars[ $res->pillar ] ) ? $res->pillar : 'read';
			$weight     = (int) ( $res->weights[ $valid_profile ] ?? 0 );

			if ( CheckResult::STATUS_NOT_APPLICABLE === $res->status || $weight <= 0 ) {
				++$not_applicable_count;
				++$pillars[ $pillar_key ]['not_applicable_checks'];
				continue;
			}

			++$applicable_count;
			$applicable_weight += $weight;
			$pillars[ $pillar_key ]['applicable_weight'] += $weight;
			++$pillars[ $pillar_key ]['applicable_checks'];

			if ( CheckResult::STATUS_NOT_MEASURED === $res->status ) {
				++$not_measured_count;
				$unmeasured_weight += $weight;
				$pillars[ $pillar_key ]['unmeasured_weight'] += $weight;
				++$pillars[ $pillar_key ]['unmeasured_checks'];

				if ( in_array( $res->id, array( 'AG-FIND-01', 'AG-READ-01' ), true ) ) {
					$p0_unmeasured_ids[] = $res->id;
				}
				continue;
			}

			++$measured_count;
			$measured_weight += $weight;
			$pillars[ $pillar_key ]['measured_weight'] += $weight;
			++$pillars[ $pillar_key ]['measured_checks'];

			if ( CheckResult::STATUS_PASS === $res->status ) {
				++$passed_count;
				$earned_weight += $weight;
				$pillars[ $pillar_key ]['earned_weight'] += $weight;
				++$pillars[ $pillar_key ]['passed_checks'];
			} else {
				++$failed_count;
				++$pillars[ $pillar_key ]['failed_checks'];
				if ( $res->is_p0_cap ) {
					$p0_failed_ids[] = $res->id;
				}
			}
		}

		// Finalize pillar display ratios.
		foreach ( $pillars as $k => $p ) {
			if ( 0 === $p['applicable_checks'] ) {
				$pillars[ $k ]['status'] = 'not_applicable';
				$pillars[ $k ]['score']  = null;
			} elseif ( 0 === $p['measured_weight'] ) {
				$pillars[ $k ]['status'] = 'not_measured';
				$pillars[ $k ]['score']  = null;
			} else {
				$pillars[ $k ]['status'] = 'measured';
				$pillars[ $k ]['score']  = (int) round( ( $p['earned_weight'] / $p['measured_weight'] ) * 100 );
			}
		}

		$raw_score        = $measured_weight > 0 ? (int) round( ( $earned_weight / $measured_weight ) * 100 ) : null;
		$unmeasured_ratio = $applicable_weight > 0 ? ( $unmeasured_weight / $applicable_weight ) : 1.0;
		$unmeasured_pct   = (int) round( $unmeasured_ratio * 100 );

		// P0 Hard Cap 59 evaluation.
		$strict_owner_choice = ( 'strict_custom' === $bot_policy );
		$cap_applied         = false;
		$cap_status          = 'clear';
		$policy_note         = null;
		$overall_score       = $raw_score;

		if ( $strict_owner_choice ) {
			$cap_status  = 'owner_strict_policy';
			$policy_note = __( 'Limited by your own policy choice — score is not comparable across sites.', 'timelygp-agent-friendly' );
		} elseif ( ! empty( $p0_failed_ids ) && null !== $overall_score ) {
			if ( $overall_score > 59 ) {
				$overall_score = 59;
				$cap_applied   = true;
			}
			$cap_status = 'capped_at_59';
		} elseif ( ! empty( $p0_unmeasured_ids ) ) {
			$cap_status = 'unknown';
		}

		// Blueprint §06: If >25% of applicable weight is unmeasured, grade MUST be null.
		// Additionally, letter-grade cutoffs are pending 50-site calibration, so grade stays null.
		$grade             = null;
		$grade_suppressed  = $unmeasured_ratio > 0.25 || null === $overall_score;

		return array(
			'overall_score'         => $overall_score,
			'raw_score'             => $raw_score,
			'grade'                 => $grade,
			'grade_suppressed'      => $grade_suppressed,
			'profile'               => $valid_profile,
			'disclaimer'            => self::get_disclaimer(),
			'basis_label'           => sprintf(
				/* translators: 1: number of measured checks, 2: number of applicable checks. */
				__( 'Based on %1$d of %2$d applicable checks', 'timelygp-agent-friendly' ),
				$measured_count,
				$applicable_count
			),
			'applicable_checks'     => $applicable_count,
			'measured_checks'       => $measured_count,
			'passed_checks'         => $passed_count,
			'failed_checks'         => $failed_count,
			'not_measured_checks'   => $not_measured_count,
			'not_applicable_checks' => $not_applicable_count,
			'applicable_weight'     => $applicable_weight,
			'measured_weight'       => $measured_weight,
			'earned_weight'         => $earned_weight,
			'unmeasured_weight'     => $unmeasured_weight,
			'unmeasured_percent'    => $unmeasured_pct,
			'cap_status'            => $cap_status,
			'cap_applied'           => $cap_applied,
			'p0_failed_ids'         => $p0_failed_ids,
			'p0_unmeasured_ids'     => $p0_unmeasured_ids,
			'policy_note'           => $policy_note,
			'pillars'               => $pillars,
			'emerging'              => self::emerging_items(),
		);
	}

	/**
	 * Emerging draft standards displayed informatively with 0 points (never scored).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function emerging_items(): array {
		return array(
			array(
				'id'      => 'EMERGING-WEBMCP',
				'title'   => __( 'WebMCP (document.modelContext)', 'timelygp-agent-friendly' ),
				'badge'   => __( 'Emerging · Unscored', 'timelygp-agent-friendly' ),
				'summary' => __( 'W3C Community Group draft (Chrome origin trial; opposed by WebKit). Tracked informatively without affecting your score.', 'timelygp-agent-friendly' ),
			),
			array(
				'id'      => 'EMERGING-ARD',
				'title'   => __( 'ARD (/.well-known/ai-catalog.json)', 'timelygp-agent-friendly' ),
				'badge'   => __( 'Emerging · Unscored', 'timelygp-agent-friendly' ),
				'summary' => __( 'Optional AgentReady MAY discovery manifest. Unscored so sites are never penalized for omitting draft files.', 'timelygp-agent-friendly' ),
			),
			array(
				'id'      => 'EMERGING-UCP',
				'title'   => __( 'Agentic Commerce Protocols (ACP / x402 / UCP)', 'timelygp-agent-friendly' ),
				'badge'   => __( 'Emerging · Unscored', 'timelygp-agent-friendly' ),
				'summary' => __( 'Early commerce protocols with low ecosystem adoption. Listed for awareness with zero score weight.', 'timelygp-agent-friendly' ),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function empty_pillar( string $label ): array {
		return array(
			'label'                 => $label,
			'score'                 => null,
			'status'                => 'not_applicable',
			'earned_weight'         => 0,
			'measured_weight'       => 0,
			'applicable_weight'     => 0,
			'unmeasured_weight'     => 0,
			'applicable_checks'     => 0,
			'measured_checks'       => 0,
			'passed_checks'         => 0,
			'failed_checks'         => 0,
			'unmeasured_checks'     => 0,
			'not_applicable_checks' => 0,
		);
	}
}
