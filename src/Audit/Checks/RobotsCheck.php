<?php
/**
 * AG-FIND-01: AI Crawler Access in robots.txt (P0 Hard Cap).
 *
 * Evaluates RFC 9309 group rules. Missing robots.txt = Allow (Pass).
 * Blocking training bots (GPTBot, ClaudeBot, Google-Extended, CCBot) does NOT fail.
 * Blocking live/search AI crawlers (ChatGPT-User, Claude-User, PerplexityBot, OAI-SearchBot) fails.
 *
 * @package TimelygpAgentFriendly\Audit\Checks
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit\Checks;

use TimelygpAgentFriendly\Api\CheckInterface;
use TimelygpAgentFriendly\Api\CheckResult;
use TimelygpAgentFriendly\Modules\RobotsManager;
use TimelygpAgentFriendly\Support\Settings;

final class RobotsCheck implements CheckInterface {
	public function get_id(): string {
		return 'AG-FIND-01';
	}

	public function get_title(): string {
		return __( 'AI Crawler Access (robots.txt)', 'timelygp-agent-friendly' );
	}

	public function get_pillar(): string {
		return 'find';
	}

	public function get_weights(): array {
		return array(
			'blog'        => 12,
			'saas'        => 10,
			'woocommerce' => 8,
		);
	}

	public function is_p0_cap(): bool {
		return true;
	}

	public function run( array $context ): CheckResult {
		$robots_res = $context['robots_response'] ?? null;

		if ( ! is_array( $robots_res ) || empty( $robots_res['ok'] ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				'Could not fetch /robots.txt locally to verify crawler rules (note: external CDN/WAF bot walls also require external probing).',
				(string) ( $robots_res['error_message'] ?? 'Loopback fetch unavailable.' )
			);
		}

		$status = (int) ( $robots_res['status'] ?? 0 );
		if ( 401 === $status || 403 === $status || $status >= 500 ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_NOT_MEASURED,
				sprintf( '/robots.txt returned HTTP %d during local probe; crawler access could not be deterministically measured.', $status )
			);
		}

		// Per RFC 9309: HTTP 404 or empty robots.txt means full Allow.
		if ( 404 === $status || 410 === $status || '' === trim( (string) ( $robots_res['body'] ?? '' ) ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_PASS,
				'No restrictive robots.txt rules found (missing or empty robots.txt means Allow per RFC 9309).'
			);
		}

		$body       = (string) $robots_res['body'];
		$known_bots = Settings::known_bots();
		$critical   = array_merge( $known_bots['live_agents'], $known_bots['search_crawlers'] );

		$blocked = array();
		foreach ( $critical as $bot ) {
			if ( ! RobotsManager::is_bot_allowed( $body, $bot, '/' ) ) {
				$blocked[] = $bot;
			}
		}

		if ( ! empty( $blocked ) ) {
			return CheckResult::from_check(
				$this,
				CheckResult::STATUS_FAIL,
				sprintf( 'Live/search AI agents are blocked in robots.txt (%s). Note: CDN/WAF bot blocks outside WordPress are not visible locally.', implode( ', ', $blocked ) ),
				'Blocked bots: ' . implode( ', ', $blocked ),
				'Allow live user-triggered and AI search agents in robots.txt (you may still block training crawlers if desired).',
				'configure_robots'
			);
		}

		return CheckResult::from_check(
			$this,
			CheckResult::STATUS_PASS,
			'Live and search AI crawlers are allowed in robots.txt (note: external CDN/WAF bot protection is not visible from local PHP).'
		);
	}
}
