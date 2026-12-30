<?php
/**
 * Lightweight PSR-4 Autoloader for TimelyGP Agent Friendly.
 *
 * @package TimelygpAgentFriendly
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly;

final class Autoloader {
	/**
	 * Register PSR-4 autoloader for the TimelyGP Agent Friendly namespace.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'autoload' ) );
	}

	/**
	 * Load class file when in TimelygpAgentFriendly\ namespace.
	 *
	 * @param string $class Fully-qualified class name.
	 */
	public static function autoload( string $class ): void {
		$prefix   = 'TimelygpAgentFriendly\\';
		$base_dir = dirname( __DIR__ ) . '/src/';

		$len = strlen( $prefix );
		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}

		$relative_class = substr( $class, $len );
		$file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
