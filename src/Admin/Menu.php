<?php
/**
 * WordPress Admin Menu & React UI Asset Loader.
 *
 * Confines all TimelyGP Agent Friendly UI and notices strictly to TimelyGP Agent Friendly's own admin page
 * (WordPress.org Guideline 11).
 *
 * @package TimelygpAgentFriendly\Admin
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Admin;

use TimelygpAgentFriendly\Audit\ScoreCalculator;

final class Menu {
	public const MENU_SLUG = 'timelygp-agent-friendly';

	public function register(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_admin_menu(): void {
		if ( ! function_exists( 'add_menu_page' ) || ! function_exists( 'add_submenu_page' ) ) {
			return;
		}

		add_menu_page(
			__( 'TimelyGP Agent Friendly – AI Agent Readiness', 'timelygp-agent-friendly' ),
			__( 'TimelyGP Agent Friendly', 'timelygp-agent-friendly' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_mount_root' ),
			'dashicons-yes-alt',
			58
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Dashboard & Quick Fixes', 'timelygp-agent-friendly' ),
			__( 'Dashboard', 'timelygp-agent-friendly' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_mount_root' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Audit & Page Scanner', 'timelygp-agent-friendly' ),
			__( 'Audit Scanner', 'timelygp-agent-friendly' ),
			'manage_options',
			self::MENU_SLUG . '-audit',
			array( $this, 'render_mount_root' )
		);
	}

	/**
	 * Enqueue compiled build/index.js and build/index.css only on TimelyGP Agent Friendly admin screens.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, self::MENU_SLUG ) ) {
			return;
		}

		$asset_path = TIMELYGP_AGENT_FRIENDLY_PLUGIN_DIR . 'build/index.asset.php';
		$asset      = is_readable( $asset_path )
			? require $asset_path
			: array(
				'dependencies' => array( 'wp-element', 'wp-i18n' ),
				'version'      => TIMELYGP_AGENT_FRIENDLY_VERSION,
			);

		wp_enqueue_style(
			'timelygp-agent-friendly-admin-ui',
			TIMELYGP_AGENT_FRIENDLY_PLUGIN_URL . 'build/index.css',
			array(),
			(string) ( $asset['version'] ?? TIMELYGP_AGENT_FRIENDLY_VERSION )
		);

		wp_enqueue_script(
			'timelygp-agent-friendly-admin-ui',
			TIMELYGP_AGENT_FRIENDLY_PLUGIN_URL . 'build/index.js',
			is_array( $asset['dependencies'] ?? null ) ? $asset['dependencies'] : array( 'wp-element', 'wp-i18n' ),
			(string) ( $asset['version'] ?? TIMELYGP_AGENT_FRIENDLY_VERSION ),
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations(
				'timelygp-agent-friendly-admin-ui',
				'timelygp-agent-friendly',
				TIMELYGP_AGENT_FRIENDLY_PLUGIN_DIR . 'languages'
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page_param   = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : self::MENU_SLUG;
		$initial_view = ( self::MENU_SLUG . '-audit' === $page_param ) ? 'audit' : 'dashboard';

		$config = array(
			'restRoot'    => esc_url_raw( rest_url( 'timelygp-agent-friendly/v1' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'homeUrl'     => esc_url_raw( home_url( '/' ) ),
			'version'     => TIMELYGP_AGENT_FRIENDLY_VERSION,
			'apiVersion'  => TIMELYGP_AGENT_FRIENDLY_API_VERSION,
			'initialView' => $initial_view,
			'disclaimer'  => ScoreCalculator::get_disclaimer(),
		);

		wp_add_inline_script(
			'timelygp-agent-friendly-admin-ui',
			'window.TIMELYGP_AGENT_FRIENDLY_ADMIN = ' . wp_json_encode( $config ) . ';',
			'before'
		);
	}

	/**
	 * Render root container for the React application.
	 */
	public function render_mount_root(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'timelygp-agent-friendly' ) );
		}

		echo '<div class="wrap"><div id="timelygp-agent-friendly-admin-root" class="timelygp-agent-friendly-shell">' . esc_html__( 'Loading TimelyGP Agent Friendly…', 'timelygp-agent-friendly' ) . '</div></div>';
	}
}
