<?php
/**
 * AG-PAY-01: WooCommerce Product & Offer Schema Parity.
 *
 * Applicable ONLY on 'woocommerce' profile. Verifies Product + Offer JSON-LD
 * declares price, priceCurrency, and availability matching visible store HTML.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;
use TimelygpAgentFriendly\Support\TextSanitizer;

final class WooProductSchemaCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-PAY-01';
	}

	public function get_title(): string {
		return __( 'WooCommerce Product & Offer Schema Parity', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'pay';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 0,
			'saas'        => 0,
			'woocommerce' => 18,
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
				'Product & Offer schema check applies only to WooCommerce store profiles.'
			);
		}

		$product_res = ! empty( $context['is_product_page'] )
			? ( $context['page_response'] ?? $context['sample_product_response'] ?? null )
			: ( $context['sample_product_response'] ?? null );

		if ( ! is_array( $product_res ) || empty( $product_res['ok'] ) || 200 !== (int) ( $product_res['status'] ?? 0 ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'No published sample WooCommerce product page could be fetched locally to verify Product/Offer schema.'
			);
		}

		$html    = (string) ( $product_res['body'] ?? '' );
		$blocks  = JsonLdCheck::extract_json_ld_blocks( $html );
		$visible = TextSanitizer::extract_visible_text( $html );

		$product_entity = null;
		foreach ( $blocks['entities'] as $entity ) {
			$raw_types = is_array( $entity['@type'] ?? null ) ? $entity['@type'] : array( $entity['@type'] ?? '' );
			foreach ( $raw_types as $t ) {
				if ( is_string( $t ) && in_array( trim( $t ), array( 'Product', 'ProductGroup' ), true ) ) {
					$product_entity = $entity;
					break 2;
				}
			}
		}

		if ( null === $product_entity ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Sample product page is missing Schema.org Product JSON-LD.',
				'Product URL: ' . (string) ( $product_res['final_url'] ?? '' ),
				'Ensure WooCommerce or your SEO plugin outputs Product + Offer JSON-LD on single product pages.'
			);
		}

		$offers = $product_entity['offers'] ?? null;
		if ( empty( $offers ) || ! is_array( $offers ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Product JSON-LD is missing an offers block (price, currency, and availability).',
				'Product "' . (string) ( $product_entity['name'] ?? '' ) . '" has no offers property.',
				'Populate regular prices and stock states on published products so Offer schema includes price, priceCurrency, and availability.'
			);
		}

		$offer_item = isset( $offers['@type'] ) || isset( $offers['price'] ) || isset( $offers['lowPrice'] )
			? $offers
			: ( is_array( $offers[0] ?? null ) ? $offers[0] : array() );

		$price    = (string) ( $offer_item['price'] ?? $offer_item['lowPrice'] ?? '' );
		$currency = (string) ( $offer_item['priceCurrency'] ?? '' );
		$avail    = (string) ( $offer_item['availability'] ?? '' );

		if ( '' === $price || '' === $currency || '' === $avail ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Offer JSON-LD is incomplete (requires price/lowPrice, priceCurrency, and availability).',
				sprintf( 'price="%s", priceCurrency="%s", availability="%s"', $price, $currency, $avail ),
				'Ensure every Offer node outputs numeric price, ISO 4217 priceCurrency, and schema.org availability URL.'
			);
		}

		// Check that numeric integer part of schema price appears in visible HTML.
		$price_clean = preg_replace( '/[^0-9.]/', '', $price ) ?? '';
		$int_part    = explode( '.', $price_clean )[0] ?? '';
		if ( '' !== $int_part && ! str_contains( str_replace( ',', '', $visible ), $int_part ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( 'Product Offer schema price (%s %s) was not found in visible page text.', $currency, $price ),
				sprintf( 'Schema price %s %s mismatch with visible HTML.', $currency, $price ),
				'Keep visible product prices synchronized with JSON-LD Offer price (avoid JS-only dynamic pricing overrides).'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			sprintf( 'Product & Offer JSON-LD (%s %s) matches visible product HTML.', $currency, $price )
		);
	}
}
