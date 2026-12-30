<?php
/**
 * Plugin Name:       TimelyGP Agent Friendly
 * Description:       AI readiness & agent-ready SEO audit for WordPress & WooCommerce: manage AI crawlers in robots.txt, serve /llms.txt, and check JSON-LD schema.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Timely Growth Partner
 * Author URI:        https://timelygp.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       timelygp-agent-friendly
 * Domain Path:       /languages
 *
 * @package TimelygpAgentFriendly
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TIMELYGP_AGENT_FRIENDLY_VERSION', '0.1.0' );
define( 'TIMELYGP_AGENT_FRIENDLY_API_VERSION', '1.0.0' );
define( 'TIMELYGP_AGENT_FRIENDLY_DB_VERSION', '1.0.0' );
define( 'TIMELYGP_AGENT_FRIENDLY_PLUGIN_FILE', __FILE__ );
define( 'TIMELYGP_AGENT_FRIENDLY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TIMELYGP_AGENT_FRIENDLY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

if ( file_exists( TIMELYGP_AGENT_FRIENDLY_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once TIMELYGP_AGENT_FRIENDLY_PLUGIN_DIR . 'vendor/autoload.php';
} else {
	require_once TIMELYGP_AGENT_FRIENDLY_PLUGIN_DIR . 'src/Autoloader.php';
	\TimelygpAgentFriendly\Autoloader::register();
}

register_activation_hook(
	__FILE__,
	static function ( bool $network_wide = false ): void {
		\TimelygpAgentFriendly\Database\Installer::activate( $network_wide );
	}
);

register_deactivation_hook(
	__FILE__,
	static function ( bool $network_wide = false ): void {
		\TimelygpAgentFriendly\Database\Installer::deactivate( $network_wide );
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		\TimelygpAgentFriendly\Plugin::instance()->boot();
	}
);
