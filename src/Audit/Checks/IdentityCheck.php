<?php
/**
 * AG-ID-01: Consistent Business / Organization Identity in Schema & Visible Page.
 *
 * Checks that Organization or LocalBusiness JSON-LD declares name & url (plus
 * contact/address/sameAs) and that the name matches visible page/footer text.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;
use TimelygpAgentFriendly\Support\TextSanitizer;

final class IdentityCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-ID-01';
	}

	public function get_title(): string {
		return __( 'Consistent Organization / Business Identity', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'read';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 10,
			'saas'        => 8,
			'woocommerce' => 5,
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
				'Target page HTML unavailable; Organization/LocalBusiness identity could not be verified.'
			);
		}

		$html    = (string) ( $page_res['body'] ?? '' );
		$blocks  = JsonLdCheck::extract_json_ld_blocks( $html );
		$visible = mb_strtolower( TextSanitizer::extract_visible_text( $html ), 'UTF-8' );

		$org_types = array( 'Organization', 'LocalBusiness', 'Corporation', 'OnlineStore', 'Store', 'ProfessionalService', 'EducationalOrganization' );
		$matched   = null;

		foreach ( $blocks['entities'] as $entity ) {
			$raw_types = is_array( $entity['@type'] ?? null ) ? $entity['@type'] : array( $entity['@type'] ?? '' );
			foreach ( $raw_types as $t ) {
				if ( is_string( $t ) && in_array( trim( $t ), $org_types, true ) ) {
					$matched = $entity;
					break 2;
				}
			}
		}

		if ( null === $matched ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'No Organization or LocalBusiness JSON-LD entity found to anchor site identity.',
				'Missing Organization / LocalBusiness schema.',
				'Configure Organization or LocalBusiness details (name, URL, logo, contactPoint/address, sameAs) in your SEO plugin or theme.'
			);
		}

		$org_name = trim( (string) ( $matched['name'] ?? '' ) );
		$org_url  = trim( (string) ( $matched['url'] ?? '' ) );
		$has_meta = ! empty( $matched['sameAs'] ) || ! empty( $matched['telephone'] ) || ! empty( $matched['address'] ) || ! empty( $matched['contactPoint'] ) || ! empty( $matched['logo'] );

		if ( '' === $org_name || '' === $org_url ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Organization/LocalBusiness schema is incomplete (missing name or url).',
				'name="' . $org_name . '", url="' . $org_url . '"',
				'Populate both name and canonical url in your Organization / LocalBusiness JSON-LD.'
			);
		}

		if ( ! $has_meta ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( 'Organization "%s" is missing corroborating identity signals (sameAs, contactPoint, telephone, address, or logo).', $org_name ),
				'Organization "' . $org_name . '" lacks sameAs/contact/address/logo fields.',
				'Add social profile URLs (sameAs), logo, or business contact/address fields to your Organization schema.'
			);
		}

		if ( ! str_contains( $visible, mb_strtolower( $org_name, 'UTF-8' ) ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( 'Organization schema name "%s" does not appear in visible page/footer text.', $org_name ),
				'Schema name "' . $org_name . '" not found in visible HTML.',
				'Ensure the Organization name in JSON-LD matches your visible header/footer brand name.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			sprintf( 'Organization identity ("%s") is consistent across JSON-LD and visible HTML.', $org_name )
		);
	}
}
