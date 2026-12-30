<?php
/**
 * AG-PAY-02: WooCommerce Guest Checkout & Cart/Checkout Reachability.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class WooCheckoutAccessCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-PAY-02';
	}

	public function get_title(): string {
		return __( 'Guest Checkout & Cart/Checkout Accessibility', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'pay';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 0,
			'saas'        => 0,
			'woocommerce' => 8,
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
				'Checkout accessibility check applies only to WooCommerce store profiles.'
			);
		}

		$woo_info = $context['woo_info'] ?? null;
		if ( ! is_array( $woo_info ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'WooCommerce store options were not available during this scan.'
			);
		}

		$guest_ok     = ! empty( $woo_info['guest_checkout_enabled'] );
		$cart_ok      = ! empty( $woo_info['cart_published'] );
		$checkout_ok  = ! empty( $woo_info['checkout_published'] );
		$robots_block = ! empty( $woo_info['checkout_disallowed_for_live_agents'] );

		$issues = array();
		if ( ! $guest_ok ) {
			$issues[] = 'guest checkout is disabled (forces account creation)';
		}
		if ( ! $cart_ok ) {
			$issues[] = 'Cart page is missing or unpublished';
		}
		if ( ! $checkout_ok ) {
			$issues[] = 'Checkout page is missing or unpublished';
		}
		if ( $robots_block ) {
			$issues[] = 'robots.txt explicitly blocks user-assisted live agents from /cart or /checkout';
		}

		if ( ! empty( $issues ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'WooCommerce purchase flow barriers detected: ' . implode( '; ', $issues ) . '.',
				implode( '; ', $issues ),
				'Enable "Allow customers to place orders without an account" in WooCommerce → Settings → Accounts & Privacy, and ensure Cart & Checkout pages are published.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Guest checkout is enabled and Cart & Checkout pages are published.'
		);
	}
}
