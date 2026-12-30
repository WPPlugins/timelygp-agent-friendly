<?php
/**
 * REST Controller for Audit Execution & Snapshot Retrieval.
 *
 * Endpoints:
 * - GET  /timelygp-agent-friendly/v1/audit/latest
 * - POST /timelygp-agent-friendly/v1/audit/run
 *
 * @package TimelygpAgentFriendly\Rest
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Rest;

use TimelygpAgentFriendly\Audit\AuditRepository;
use TimelygpAgentFriendly\Audit\AuditRunner;

final class AuditController {
	use RestPermissionTrait;

	public const NAMESPACE = 'timelygp-agent-friendly/v1';

	private AuditRunner $runner;
	private AuditRepository $repository;

	public function __construct( AuditRunner $runner, AuditRepository $repository ) {
		$this->runner     = $runner;
		$this->repository = $repository;
	}

	public function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		register_rest_route(
			self::NAMESPACE,
			'/audit/latest',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_latest_audit' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/audit/run',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'run_audit' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);
	}

	/**
	 * GET /timelygp-agent-friendly/v1/audit/latest
	 *
	 * @param object $request WP_REST_Request.
	 */
	public function get_latest_audit( object $request ): mixed {
		$url    = method_exists( $request, 'get_param' ) ? (string) ( $request->get_param( 'url' ) ?? '' ) : '';
		$latest = $this->repository->get_latest( '' !== $url ? $url : null );
		$recent = $this->repository->get_recent( 15 );

		$payload = array(
			'latest'          => $latest,
			'history'         => $recent,
			'selectable_urls' => $this->list_selectable_site_urls(),
		);

		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
	}

	/**
	 * POST /timelygp-agent-friendly/v1/audit/run
	 *
	 * @param object $request WP_REST_Request.
	 */
	public function run_audit( object $request ): mixed {
		$raw_urls = method_exists( $request, 'get_param' ) ? $request->get_param( 'urls' ) : array();
		$urls     = array();

		if ( is_array( $raw_urls ) ) {
			foreach ( $raw_urls as $u ) {
				if ( is_string( $u ) && '' !== trim( $u ) ) {
					$urls[] = function_exists( 'esc_url_raw' ) ? (string) esc_url_raw( trim( $u ) ) : trim( $u );
				}
			}
		}

		$result = $this->runner->run_urls( $urls );
		if ( empty( $result['ok'] ) ) {
			if ( class_exists( '\WP_Error' ) ) {
				return new \WP_Error(
					(string) ( $result['error_code'] ?? 'timelygp_agent_friendly_audit_failed' ),
					(string) ( $result['error_message'] ?? __( 'Audit could not be completed.', 'timelygp-agent-friendly' ) ),
					array(
						'status'        => 400,
						'rejected_urls' => $result['rejected_urls'] ?? array(),
					)
				);
			}
			return $result;
		}

		$response = array(
			'ok'            => true,
			'run_id'        => $result['run_id'],
			'latest'        => $result['primary'],
			'snapshots'     => $result['snapshots'],
			'rejected_urls' => $result['rejected_urls'],
			'history'       => $this->repository->get_recent( 15 ),
		);

		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $response ) : $response;
	}

	/**
	 * List published site URLs for convenient multi-page selection in the Admin UI (no quotas).
	 *
	 * @return array<int, array{title:string, url:string, type:string}>
	 */
	private function list_selectable_site_urls(): array {
		$items = array();
		if ( function_exists( 'home_url' ) ) {
			$items[] = array(
				'title' => __( 'Homepage', 'timelygp-agent-friendly' ),
				'url'   => (string) home_url( '/' ),
				'type'  => 'home',
			);
		}

		if ( ! function_exists( 'get_posts' ) || ! function_exists( 'get_permalink' ) ) {
			return $items;
		}

		$post_types = array( 'page', 'post' );
		if ( class_exists( 'WooCommerce' ) ) {
			$post_types[] = 'product';
		}

		$posts = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'has_password'   => false,
			)
		);

		if ( is_array( $posts ) ) {
			foreach ( $posts as $post ) {
				if ( empty( $post->ID ) ) {
					continue;
				}
				$url = get_permalink( (int) $post->ID );
				if ( is_string( $url ) && '' !== $url ) {
					$items[] = array(
						'title' => '' !== trim( (string) ( $post->post_title ?? '' ) )
							? (string) $post->post_title
							: sprintf(
								/* translators: %d: WordPress post ID. */
								__( '(Untitled #%d)', 'timelygp-agent-friendly' ),
								(int) $post->ID
							),
						'url'   => $url,
						'type'  => (string) ( $post->post_type ?? 'page' ),
					);
				}
			}
		}

		return $items;
	}
}
