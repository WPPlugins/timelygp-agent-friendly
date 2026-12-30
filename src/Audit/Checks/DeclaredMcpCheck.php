<?php
/**
 * AG-ACT-05: Declared Action Endpoint (MCP or CLI).
 *
 * Applicable ONLY on SaaS/Service sites where the owner explicitly declared
 * that autonomous agents are expected to execute actions on the site.
 * Never self-grades uninstalled Pro features.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;

final class DeclaredMcpCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-ACT-05';
	}

	public function get_title(): string {
		return __( 'Declared Action Endpoint (MCP or OpenAPI/CLI)', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'act';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 0,
			'saas'        => 7,
			'woocommerce' => 0,
		);
	}

	public function is_p0_cap(): bool {
		return false;
	}

	public function run( array $context ): CheckResult {
		$profile  = (string) ( $context['profile'] ?? 'blog' );
		$settings = is_array( $context['settings'] ?? null ) ? $context['settings'] : array();
		$declared = ! empty( $settings['actionable_site_declared'] );

		if ( 'saas' !== $profile || ! $declared ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_APPLICABLE,
				'Applicable only when a SaaS/Service owner declares that agents should perform programmatic actions on this site.'
			);
		}

		$page_res = $context['page_response'] ?? null;
		$llms_res = $context['llms_response'] ?? null;

		$html      = is_array( $page_res ) && ! empty( $page_res['ok'] ) ? (string) ( $page_res['body'] ?? '' ) : '';
		$llms_body = is_array( $llms_res ) && ! empty( $llms_res['ok'] ) ? (string) ( $llms_res['body'] ?? '' ) : '';

		$has_mcp_link = 1 === preg_match( '/<link\b[^>]*rel\s*=\s*["\'](?:mcp-server|service-desc|ai-catalog)["\'][^>]*>/i', $html )
			|| 1 === preg_match( '/\b(?:mcp|openapi\.json|swagger\.json|wp-abilities)\b/i', $llms_body );

		if ( ! $has_mcp_link ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				'Actionable site mode is declared, but no discoverable MCP server, OpenAPI service-desc link, or CLI documentation reference was found.',
				'No rel="mcp-server" / rel="service-desc" link or OpenAPI/MCP documentation in /llms.txt.',
				'Link your public MCP server, OpenAPI specification (<link rel="service-desc">), or CLI docs from your homepage and /llms.txt.'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Actionable endpoint or service specification is linked and discoverable.'
		);
	}
}
