<?php
/**
 * AG-READ-07: Plain-HTML SaaS / Service Pricing (Applicable on 'saas' profile only).
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;
use TimelygpAgentFriendly\Support\TextSanitizer;

final class PricingPlainTextCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-READ-07';
	}

	public function get_title(): string {
		return __( 'Plain-HTML SaaS/Service Pricing', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'read';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 0,
			'saas'        => 10,
			'woocommerce' => 0,
		);
	}

	public function is_p0_cap(): bool {
		return false;
	}

	public function run( array $context ): CheckResult {
		$profile = (string) ( $context['profile'] ?? 'blog' );
		if ( 'saas' !== $profile ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_APPLICABLE,
				'Plain-HTML SaaS pricing check applies only to SaaS / Service site profiles.'
			);
		}

		$pricing_html = (string) ( $context['pricing_html'] ?? '' );
		$page_res     = $context['page_response'] ?? null;
		if ( '' === $pricing_html && is_array( $page_res ) && ! empty( $page_res['ok'] ) ) {
			$pricing_html = (string) ( $page_res['body'] ?? '' );
		}

		if ( '' === trim( $pricing_html ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Could not fetch page HTML to verify plain-text pricing availability.'
			);
		}

		$visible = TextSanitizer::extract_visible_text( $pricing_html );
		// Match explicit currency/price markers ($49, €29, £19, ৳500, USD 99, Free / $0).
		$has_price = 1 === preg_match( '/(?:(?:\$|€|£|৳|USD|EUR|GBP|BDT)\s?\d+(?:[.,]\d{1,2})?|\b\d+\s?(?:\/mo|\/yr|\/month|\/year|per\s+month|per\s+year)\b)/iu', $visible );

		if ( ! $has_price ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'No plain-HTML pricing figures detected for SaaS/Service profile. Agents frequently hallucinate pricing when hidden behind JS sliders or contact walls.',
				'No currency/tier numbers found in SSR text.',
				'Publish clear starting tier prices in server-rendered HTML text on your Pricing or Services page.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Plain-HTML pricing figures are readable without JavaScript execution.'
		);
	}
}
