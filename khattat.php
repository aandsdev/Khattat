<?php
/**
 * Plugin Name:       Khattat
 * Plugin URI:        https://github.com/aandsdev/khattat
 * Description:       A free WordPress plugin for managing website typography, fonts, colors, and font extraction.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            A&S Software Development Team
 * Author URI:        https://dev.aandsglobal.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       khattat
 * Domain Path:       /languages
 *
 * Khattat (خطاط) — Open-source WordPress Typography & Font Manager.
 *
 * @package AandsDev\Khattat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KHATTAT_VERSION', '1.0.0' );
define( 'KHATTAT_PLUGIN_FILE', __FILE__ );
define( 'KHATTAT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KHATTAT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KHATTAT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'KHATTAT_DB_VERSION', '1.0.0' );

/**
 * PSR-4 Autoloader for AandsDev\Khattat namespace.
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix   = 'AandsDev\\Khattat\\';
		$base_dir = KHATTAT_PLUGIN_DIR . 'includes/';

		$len = strlen( $prefix );
		if ( strncmp( $prefix, $class_name, $len ) !== 0 ) {
			return;
		}

		$relative_class = substr( $class_name, $len );
		$file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		\AandsDev\Khattat\Core\Activator::activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		\AandsDev\Khattat\Core\Activator::deactivate();
	}
);

add_action(
	'plugins_loaded',
	static function () {
		\AandsDev\Khattat\Core\Plugin::instance()->boot();
	}
);
