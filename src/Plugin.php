<?php
/**
 * Main Plugin Service Container & Hook Orchestrator.
 *
 * @package TimelygpAgentFriendly
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly;

use TimelygpAgentFriendly\Admin\ConflictGuard;
use TimelygpAgentFriendly\Admin\Menu;
use TimelygpAgentFriendly\Audit\AuditRepository;
use TimelygpAgentFriendly\Audit\AuditRunner;
use TimelygpAgentFriendly\Audit\ScoreCalculator;
use TimelygpAgentFriendly\Database\Installer;
use TimelygpAgentFriendly\Fix\AiFixPromptBuilder;
use TimelygpAgentFriendly\Modules\LlmsGenerator;
use TimelygpAgentFriendly\Modules\PublicGate;
use TimelygpAgentFriendly\Modules\RobotsManager;
use TimelygpAgentFriendly\Rest\AuditController;
use TimelygpAgentFriendly\Rest\FixController;
use TimelygpAgentFriendly\Rest\SettingsController;
use TimelygpAgentFriendly\Support\CacheInvalidator;
use TimelygpAgentFriendly\Support\SafeHttp;

final class Plugin {
	private static ?self $instance = null;
	private bool $booted           = false;

	private SafeHttp $http;
	private PublicGate $public_gate;
	private ConflictGuard $conflict_guard;
	private CacheInvalidator $cache_invalidator;
	private RobotsManager $robots_manager;
	private LlmsGenerator $llms_generator;
	private ScoreCalculator $score_calculator;
	private AuditRepository $audit_repository;
	private AuditRunner $audit_runner;
	private AiFixPromptBuilder $prompt_builder;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire services and WordPress hooks.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		$this->http              = new SafeHttp();
		$this->public_gate       = new PublicGate();
		$this->conflict_guard    = new ConflictGuard( $this->http );
		$this->cache_invalidator = new CacheInvalidator();
		$this->robots_manager    = new RobotsManager( $this->http );
		$this->llms_generator    = new LlmsGenerator( $this->public_gate, $this->conflict_guard );
		$this->score_calculator  = new ScoreCalculator();
		$this->audit_repository  = new AuditRepository();
		$this->audit_runner      = new AuditRunner( $this->http, $this->score_calculator, $this->audit_repository, $this->conflict_guard );
		$this->prompt_builder    = new AiFixPromptBuilder();

		$this->cache_invalidator->register();
		$this->robots_manager->register();
		$this->llms_generator->register();

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			( new Menu() )->register();
		}

		if ( function_exists( 'add_action' ) ) {
			add_action(
				'wp_initialize_site',
				static function ( object $new_site ): void {
					$blog_id = isset( $new_site->blog_id ) ? (int) $new_site->blog_id : 0;
					if ( $blog_id > 0 && function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) ) {
						switch_to_blog( $blog_id );
						try {
							Installer::activate_single_site();
						} finally {
							restore_current_blog();
						}
					}
				},
				20,
				1
			);

			add_action(
				'rest_api_init',
				function (): void {
					( new AuditController( $this->audit_runner, $this->audit_repository ) )->register_routes();
					( new SettingsController( $this->conflict_guard, $this->cache_invalidator, $this->robots_manager ) )->register_routes();
					( new FixController( $this->robots_manager, $this->llms_generator, $this->prompt_builder, $this->audit_repository, $this->cache_invalidator ) )->register_routes();
				}
			);
		}
	}
}
