<?php
/**
 * Shared REST Authorization & Nonce Verification Helper.
 *
 * Enforces Blueprint v4.0 §5.3 & §08:
 * Every route requires manage_options capability AND verifies the wp_rest nonce
 * on cookie-authenticated requests (defense-in-depth alongside WP REST cookie auth).
 *
 * @package TimelygpAgentFriendly\Rest
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Rest;

trait RestPermissionTrait {
	/**
	 * Verify administrator capability and REST nonce.
	 *
	 * @param object $request WP_REST_Request instance.
	 * @return bool|\WP_Error
	 */
	public function check_admin_permission( object $request ): mixed {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			if ( class_exists( '\WP_Error' ) ) {
				return new \WP_Error(
					'timelygp_agent_friendly_forbidden',
					__( 'You do not have permission to manage TimelyGP Agent Friendly.', 'timelygp-agent-friendly' ),
					array( 'status' => 403 )
				);
			}
			return false;
		}

		// Require explicit X-WP-Nonce or _wpnonce verification when wp_verify_nonce is available
		// unless WordPress authenticated the request via Application Passwords.
		$is_app_password = function_exists( 'did_action' ) && did_action( 'application_password_did_authenticate' ) > 0;
		if ( ! $is_app_password && function_exists( 'wp_verify_nonce' ) ) {
			$nonce = '';
			if ( method_exists( $request, 'get_header' ) ) {
				$nonce = (string) $request->get_header( 'X-WP-Nonce' );
			}
			if ( '' === $nonce && method_exists( $request, 'get_param' ) ) {
				$nonce = (string) $request->get_param( '_wpnonce' );
			}

			if ( '' === $nonce || false === wp_verify_nonce( $nonce, 'wp_rest' ) ) {
				if ( class_exists( '\WP_Error' ) ) {
					return new \WP_Error(
						'timelygp_agent_friendly_invalid_nonce',
						__( 'Invalid or missing REST security nonce.', 'timelygp-agent-friendly' ),
						array( 'status' => 403 )
					);
				}
				return false;
			}
		}

		return true;
	}
}
