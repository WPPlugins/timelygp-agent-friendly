<?php
/**
 * AG-READ-05: Discoverable About, Contact & Privacy Pages.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class TrustPagesCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-READ-05';
	}

	public function get_title(): string {
		return __( 'Discoverable About, Contact & Privacy Pages', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'read';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 6,
			'saas'        => 4,
			'woocommerce' => 3,
		);
	}

	public function is_p0_cap(): bool {
		return false;
	}

	public function run( array $context ): CheckResult {
		$page_res    = $context['page_response'] ?? null;
		$trust_flags = $context['trust_pages'] ?? null;

		$html = is_array( $page_res ) && ! empty( $page_res['ok'] ) ? (string) ( $page_res['body'] ?? '' ) : '';

		if ( '' === $html && ! is_array( $trust_flags ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Could not inspect published pages or links for About, Contact, and Privacy pages.'
			);
		}

		$found_about   = is_array( $trust_flags ) && ! empty( $trust_flags['about'] );
		$found_contact = is_array( $trust_flags ) && ! empty( $trust_flags['contact'] );
		$found_privacy = is_array( $trust_flags ) && ! empty( $trust_flags['privacy'] );

		if ( '' !== $html ) {
			if ( ! $found_about && 1 === preg_match( '/<a\b[^>]*href\s*=\s*["\'][^"\']*(?:about|company|who-we-are|আমাদের-সম্পর্কে)[^"\']*["\'][^>]*>/iu', $html ) ) {
				$found_about = true;
			}
			if ( ! $found_contact && 1 === preg_match( '/<a\b[^>]*href\s*=\s*["\'][^"\']*(?:contact|support|get-in-touch|যোগাযোগ)[^"\']*["\'][^>]*>/iu', $html ) ) {
				$found_contact = true;
			}
			if ( ! $found_privacy && 1 === preg_match( '/<a\b[^>]*href\s*=\s*["\'][^"\']*(?:privacy|গোপনীয়তা)[^"\']*["\'][^>]*>/iu', $html ) ) {
				$found_privacy = true;
			}
		}

		$missing = array();
		if ( ! $found_about ) {
			$missing[] = 'About';
		}
		if ( ! $found_contact ) {
			$missing[] = 'Contact';
		}
		if ( ! $found_privacy ) {
			$missing[] = 'Privacy Policy';
		}

		if ( ! empty( $missing ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Missing discoverable trust pages: ' . implode( ', ', $missing ) . '.',
				'Missing: ' . implode( ', ', $missing ),
				'Publish clear About, Contact, and Privacy Policy pages and link them in your header or footer navigation.',
				'create_trust_drafts'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'About, Contact, and Privacy Policy pages are published and discoverable.'
		);
	}
}
