<?php
/**
 * AG-PAY-03: Published WooCommerce Shipping & Returns Policy.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class WooShippingReturnsCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-PAY-03';
	}

	public function get_title(): string {
		return __( 'Published Shipping & Returns Policy', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'pay';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 0,
			'saas'        => 0,
			'woocommerce' => 4,
		);
	}

	public function is_p0_cap(): bool {
		return false;
	}

	public function run( array $context ): CheckResult {
		if ( 'woocommerce' !== ( $context['profile'] ?? 'blog' ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_APPLICABLE,
				'Shipping & returns policy check applies only to WooCommerce store profiles.'
			);
		}

		$woo_info = $context['woo_info'] ?? null;
		$page_res = $context['page_response'] ?? null;
		$html     = is_array( $page_res ) && ! empty( $page_res['ok'] ) ? (string) ( $page_res['body'] ?? '' ) : '';

		if ( ! is_array( $woo_info ) && '' === $html ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Could not inspect store pages for shipping and returns policies.'
			);
		}

		$has_returns  = ( is_array( $woo_info ) && ! empty( $woo_info['returns_published'] ) )
			|| 1 === preg_match( '/<a\b[^>]*href\s*=\s*["\'][^"\']*(?:refund|return|রিটার্ন|রিফান্ড)[^"\']*["\'][^>]*>/iu', $html );
		$has_shipping = ( is_array( $woo_info ) && ! empty( $woo_info['shipping_published'] ) )
			|| 1 === preg_match( '/<a\b[^>]*href\s*=\s*["\'][^"\']*(?:shipping|delivery|ডেলিভারি|শিপিং)[^"\']*["\'][^>]*>/iu', $html );

		if ( ! $has_returns || ! $has_shipping ) {
			$missing = array();
			if ( ! $has_shipping ) {
				$missing[] = 'Shipping/Delivery Policy';
			}
			if ( ! $has_returns ) {
				$missing[] = 'Refund & Returns Policy';
			}

			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Missing discoverable policy pages: ' . implode( ', ', $missing ) . '. Shopping assistants check shipping and return terms before recommending merchants.',
				'Missing: ' . implode( ', ', $missing ),
				'Publish clear Shipping/Delivery and Refund & Returns policy pages and link them in your store footer.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Shipping and Refund/Returns policy pages are published and discoverable.'
		);
	}
}
