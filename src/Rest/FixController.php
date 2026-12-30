<?php
/**
 * REST Controller for Fix Previews, Safe 1-Click Fixes & AI Fix Prompts.
 *
 * Endpoints:
 * - POST /timelygp-agent-friendly/v1/fix/preview
 * - POST /timelygp-agent-friendly/v1/fix/apply
 * - POST /timelygp-agent-friendly/v1/prompt/generate
 *
 * @package TimelygpAgentFriendly\Rest
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Rest;

use TimelygpAgentFriendly\Audit\AuditRepository;
use TimelygpAgentFriendly\Fix\AiFixPromptBuilder;
use TimelygpAgentFriendly\Modules\LlmsGenerator;
use TimelygpAgentFriendly\Modules\RobotsManager;
use TimelygpAgentFriendly\Support\CacheInvalidator;
use TimelygpAgentFriendly\Support\Settings;

final class FixController {
	use RestPermissionTrait;

	private RobotsManager $robots_manager;
	private LlmsGenerator $llms_generator;
	private AiFixPromptBuilder $prompt_builder;
	private AuditRepository $audit_repository;
	private CacheInvalidator $cache_invalidator;

	public function __construct(
		RobotsManager $robots_manager,
		LlmsGenerator $llms_generator,
		AiFixPromptBuilder $prompt_builder,
		AuditRepository $audit_repository,
		CacheInvalidator $cache_invalidator
	) {
		$this->robots_manager    = $robots_manager;
		$this->llms_generator    = $llms_generator;
		$this->prompt_builder    = $prompt_builder;
		$this->audit_repository  = $audit_repository;
		$this->cache_invalidator = $cache_invalidator;
	}

	public function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		register_rest_route(
			AuditController::NAMESPACE,
			'/fix/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preview_fix' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			AuditController::NAMESPACE,
			'/fix/apply',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'apply_fix' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			AuditController::NAMESPACE,
			'/prompt/generate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'generate_prompt' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);
	}

	/**
	 * POST /timelygp-agent-friendly/v1/fix/preview
	 *
	 * @param object $request WP_REST_Request.
	 */
	public function preview_fix( object $request ): mixed {
		$params        = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : array();
		$params        = is_array( $params ) ? $params : array();
		$type          = strtolower( trim( (string) ( $params['type'] ?? 'robots' ) ) );
		$draft_cfg     = isset( $params['settings'] ) && is_array( $params['settings'] )
			? Settings::sanitize( array_merge( Settings::get(), $params['settings'] ) )
			: Settings::get();

		if ( 'llms' === $type ) {
			$preview = $this->llms_generator->generate_preview();
			$payload = array(
				'ok'      => true,
				'type'    => 'llms',
				'preview' => $preview,
			);
			return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
		}

		$live_status = $this->robots_manager->verify_live_robots();
		$base_robots = '' !== $live_status['body'] ? $live_status['body'] : "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
		$blog_public = ! function_exists( 'get_option' ) || '0' !== (string) get_option( 'blog_public', '1' );
		$preview     = $this->robots_manager->build_robots_output( $base_robots, $draft_cfg, $blog_public );

		$payload = array(
			'ok'          => true,
			'type'        => 'robots',
			'preview'     => $preview,
			'live_status' => $live_status,
		);

		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
	}

	/**
	 * POST /timelygp-agent-friendly/v1/fix/apply
	 *
	 * @param object $request WP_REST_Request.
	 */
	public function apply_fix( object $request ): mixed {
		$params = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : array();
		$params = is_array( $params ) ? $params : array();
		$action = strtolower( trim( (string) ( $params['action'] ?? '' ) ) );

		if ( 'configure_robots' === $action ) {
			$policy = isset( $params['bot_policy'] ) ? (string) $params['bot_policy'] : 'open';
			if ( 'none' === $policy ) {
				$policy = 'open';
			}
			$mode    = isset( $params['robots_mode'] ) ? (string) $params['robots_mode'] : 'active';
			$updated = Settings::update(
				array(
					'robots_enabled' => true,
					'robots_mode'    => $mode,
					'bot_policy'     => $policy,
				)
			);
			$verify  = 'active' === $updated['robots_mode'] ? $this->robots_manager->verify_live_robots() : null;
			$payload = array(
				'ok'                  => true,
				'message'             => __( 'AI bot policy updated.', 'timelygp-agent-friendly' ),
				'settings'            => $updated,
				'robots_verification' => $verify,
			);
			return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
		}

		if ( 'enable_llms' === $action ) {
			$updated = Settings::update(
				array(
					'llms_enabled'         => true,
					'link_headers_enabled' => true,
				)
			);
			$this->cache_invalidator->delete_static_llms_file();
			$this->cache_invalidator->schedule_llms_rebuild();
			$payload = array(
				'ok'       => true,
				'message'  => __( '/llms.txt enabled and scheduled for background generation.', 'timelygp-agent-friendly' ),
				'settings' => $updated,
			);
			return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
		}

		if ( 'create_trust_drafts' === $action ) {
			$created = $this->create_missing_trust_page_drafts();
			$created_count = count( $created );
			$payload       = array(
				'ok'      => true,
				'message' => empty( $created )
					? __( 'About, Contact, and Privacy pages already exist (check Drafts or Published pages).', 'timelygp-agent-friendly' )
					: sprintf(
						/* translators: %d: number of created draft trust pages. */
						_n(
							'Created %d draft page for review before publishing.',
							'Created %d draft pages for review before publishing.',
							$created_count,
							'timelygp-agent-friendly'
						),
						$created_count
					),
				'created' => $created,
			);
			return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
		}

		if ( class_exists( '\WP_Error' ) ) {
			return new \WP_Error(
				'timelygp_agent_friendly_unknown_fix',
				__( 'Unknown fix action requested.', 'timelygp-agent-friendly' ),
				array( 'status' => 400 )
			);
		}

		return array( 'ok' => false, 'error' => __( 'Unknown fix action.', 'timelygp-agent-friendly' ) );
	}

	/**
	 * POST /timelygp-agent-friendly/v1/prompt/generate
	 *
	 * @param object $request WP_REST_Request.
	 */
	public function generate_prompt( object $request ): mixed {
		$params     = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : array();
		$params     = is_array( $params ) ? $params : array();
		$check_id   = isset( $params['check_id'] ) && is_string( $params['check_id'] ) ? trim( $params['check_id'] ) : null;
		$target_url = isset( $params['target_url'] ) && is_string( $params['target_url'] ) ? trim( $params['target_url'] ) : null;

		$latest = $this->audit_repository->get_latest( '' !== (string) $target_url ? $target_url : null );
		if ( null === $latest ) {
			$payload = array(
				'ok'     => true,
				'prompt' => __( 'Run a TimelyGP Agent Friendly audit first to generate tailored AI remediation prompts.', 'timelygp-agent-friendly' ),
			);
			return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
		}

		$profile = (string) ( $latest['score']['profile'] ?? Settings::resolve_profile() );
		$prompt  = $this->prompt_builder->build_prompt(
			(string) $latest['target_url'],
			$profile,
			is_array( $latest['checks'] ?? null ) ? $latest['checks'] : array(),
			$check_id
		);

		$payload = array(
			'ok'     => true,
			'prompt' => $prompt,
		);

		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
	}

	/**
	 * Create safe Draft pages (never auto-publishing unreviewed legal/company text)
	 * for missing About, Contact, or Privacy Policy pages.
	 *
	 * @return array<int, array{title:string, post_id:int, edit_url:string}>
	 */
	private function create_missing_trust_page_drafts(): array {
		if ( ! function_exists( 'get_page_by_path' ) || ! function_exists( 'wp_insert_post' ) ) {
			return array();
		}

		$templates = array(
			'about'          => array(
				'title'   => 'About Us',
				'content' => "<!-- wp:paragraph -->\n<p>Describe what your organization does, who it serves, and where you operate.</p>\n<!-- /wp:paragraph -->",
			),
			'contact'        => array(
				'title'   => 'Contact Us',
				'content' => "<!-- wp:paragraph -->\n<p>Provide your official customer support email, business hours, and contact form or address.</p>\n<!-- /wp:paragraph -->",
			),
			'privacy-policy' => array(
				'title'   => 'Privacy Policy',
				'content' => "<!-- wp:paragraph -->\n<p>Outline what personal data your website collects, how it is used, and how visitors can exercise their privacy rights.</p>\n<!-- /wp:paragraph -->",
			),
		);

		$created = array();
		foreach ( $templates as $slug => $tpl ) {
			$existing = get_page_by_path( $slug );
			if ( null !== $existing ) {
				continue;
			}
			if ( 'privacy-policy' === $slug && function_exists( 'get_option' ) && (int) get_option( 'wp_page_for_privacy_policy', 0 ) > 0 ) {
				continue;
			}

			$post_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_name'    => $slug,
					'post_title'   => $tpl['title'],
					'post_content' => $tpl['content'],
				)
			);

			if ( is_int( $post_id ) && $post_id > 0 ) {
				$edit_url  = function_exists( 'get_edit_post_link' ) ? (string) get_edit_post_link( $post_id, 'raw' ) : '';
				$created[] = array(
					'title'    => $tpl['title'],
					'post_id'  => $post_id,
					'edit_url' => $edit_url,
				);
			}
		}

		return $created;
	}
}
