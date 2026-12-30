<?php
/**
 * Versioned Extension Bridge between Free Core and Add-ons.
 *
 * Ensures add-ons check TIMELYGP_AGENT_FRIENDLY_API_VERSION major compatibility and never
 * reduce Free Core scores with Pro-only gated checks (WP.org Guideline 9).
 *
 * @package TimelygpAgentFriendly\Api
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Api;

final class ExtensionRegistry {
	public const API_VERSION = '1.0.0';

	/**
	 * Check whether a caller's required API version is compatible with Core.
	 *
	 * Major version must match; Core minor/patch must be >= required.
	 */
	public static function is_compatible( string $required_version ): bool {
		$core_version = defined( 'TIMELYGP_AGENT_FRIENDLY_API_VERSION' ) ? (string) TIMELYGP_AGENT_FRIENDLY_API_VERSION : self::API_VERSION;

		$core_parts = explode( '.', $core_version );
		$req_parts  = explode( '.', trim( $required_version ) );

		if ( count( $core_parts ) < 2 || count( $req_parts ) < 2 ) {
			return false;
		}

		if ( (int) $core_parts[0] !== (int) $req_parts[0] ) {
			return false;
		}

		return version_compare( $core_version, $required_version, '>=' );
	}

	/**
	 * Filter and validate registered CheckInterface instances.
	 *
	 * @param array<int, CheckInterface> $core_checks Default core checks.
	 * @return array<int, CheckInterface>
	 */
	public static function resolve_checks( array $core_checks ): array {
		$filtered = $core_checks;
		if ( function_exists( 'apply_filters' ) ) {
			$candidate = apply_filters( 'timelygp_agent_friendly_register_checks', $core_checks );
			if ( is_array( $candidate ) ) {
				$filtered = $candidate;
			}
		}

		$valid = array();
		$seen  = array();
		foreach ( $filtered as $check ) {
			if ( ! $check instanceof CheckInterface ) {
				continue;
			}
			$id = $check->get_id();
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$valid[]     = $check;
		}

		return $valid;
	}
}
