<?php
/**
 * REST Controller for Plugin Settings & Conflict Guard Reports.
 *
 * Endpoints:
 * - GET  /timelygp-agent-friendly/v1/settings
 * - POST /timelygp-agent-friendly/v1/settings
 * - GET  /timelygp-agent-friendly/v1/conflicts
 *
 * @package TimelygpAgentFriendly\Rest
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Rest;

use TimelygpAgentFriendly\Admin\ConflictGuard;
use TimelygpAgentFriendly\Modules\RobotsManager;
use TimelygpAgentFriendly\Support\CacheInvalidator;
use TimelygpAgentFriendly\Support\Settings;

final class SettingsController {
	use RestPermissionTrait;

	private ConflictGuard $conflict_guard;
	private CacheInvalidator $cache_invalidator;
	private RobotsManager $robots_manager;

	public function __construct(
		ConflictGuard $conflict_guard,
		CacheInvalidator $cache_invalidator,
		RobotsManager $robots_manager
	) {
		$this->conflict_guard    = $conflict_guard;
		$this->cache_invalidator = $cache_invalidator;
		$this->robots_manager    = $robots_manager;
	}

	public function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		register_rest_route(
			AuditController::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			AuditController::NAMESPACE,
			'/conflicts',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_conflicts' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);
	}

	/**
	 * GET /timelygp-agent-friendly/v1/settings
	 */
	public function get_settings(): mixed {
		$settings = Settings::get();
		$payload  = array(
			'settings'         => $settings,
			'resolved_profile' => Settings::resolve_profile( $settings ),
			'known_bots'       => Settings::known_bots(),
		);

		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
	}

	/**
	 * POST /timelygp-agent-friendly/v1/settings
	 *
	 * @param object $request WP_REST_Request.
	 */
	public function update_settings( object $request ): mixed {
		$params = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : array();
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$updated = Settings::update( $params );

		// Refresh or clean static /llms.txt cache according to updated state.
		if ( ! empty( $updated['llms_enabled'] ) ) {
			$this->cache_invalidator->delete_static_llms_file();
			$this->cache_invalidator->schedule_llms_rebuild();
		} else {
			$this->cache_invalidator->delete_static_llms_file();
		}

		$robots_verification = null;
		if ( ! empty( $updated['robots_enabled'] ) && 'active' === ( $updated['robots_mode'] ?? 'suggest' ) ) {
			$robots_verification = $this->robots_manager->verify_live_robots();
		}

		$payload = array(
			'ok'                  => true,
			'settings'            => $updated,
			'resolved_profile'    => Settings::resolve_profile( $updated ),
			'robots_verification' => $robots_verification,
		);

		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
	}

	/**
	 * GET /timelygp-agent-friendly/v1/conflicts
	 */
	public function get_conflicts(): mixed {
		$report = $this->conflict_guard->get_report();
		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $report ) : $report;
	}
}
