<?php
/**
 * Versioned Check Interface for Core and Add-ons.
 *
 * Pro and third-party extensions MUST implement this interface and verify
 * TIMELYGP_AGENT_FRIENDLY_API_VERSION compatibility before registering checks.
 *
 * @package TimelygpAgentFriendly\Api
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Api;

interface CheckInterface {
	/**
	 * Unique deterministic check identifier (e.g. "AG-FIND-01").
	 */
	public function get_id(): string;

	/**
	 * Human-readable check title.
	 */
	public function get_title(): string;

	/**
	 * Pillar identifier: "find" | "read" | "act" | "pay" | "emerging".
	 */
	public function get_pillar(): string;

	/**
	 * Baseline profile weights keyed by "blog", "saas", "woocommerce".
	 *
	 * @return array{blog:int, saas:int, woocommerce:int}
	 */
	public function get_weights(): array;

	/**
	 * Whether a measured failure triggers the P0 Hard Cap (59).
	 */
	public function is_p0_cap(): bool;

	/**
	 * Execute deterministic check against collected target context.
	 *
	 * @param array<string, mixed> $context Target scan context (url, html, headers, status, settings, etc.).
	 */
	public function run( array $context ): CheckResult;
}
