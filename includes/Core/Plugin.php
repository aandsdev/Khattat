<?php
/**
 * Main Plugin Singleton & Lifecycle Bootstrapper.
 *
 * @package AandsDev\Khattat\Core
 */

namespace AandsDev\Khattat\Core;

use AandsDev\Khattat\Admin\AdminManager;
use AandsDev\Khattat\API\RestController;
use AandsDev\Khattat\Frontend\FrontendLoader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether plugin has booted.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Retrieve singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot plugin subsystems strictly respecting Admin vs Frontend separation.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		$this->maybe_upgrade_db();
		$this->load_translations();

		add_action( 'admin_init', array( Settings::class, 'register' ) );
		add_action( 'rest_api_init', array( new RestController(), 'register_routes' ) );

		if ( is_admin() ) {
			( new AdminManager() )->init();
		} else {
			( new FrontendLoader() )->init();
		}
	}

	/**
	 * Ensure database tables exist if DB version changed.
	 *
	 * @return void
	 */
	private function maybe_upgrade_db() {
		$installed_ver = get_option( 'khattat_db_version', '' );
		if ( KHATTAT_DB_VERSION !== $installed_ver ) {
			Activator::create_tables();
			Activator::ensure_upload_directories();
			update_option( 'khattat_db_version', KHATTAT_DB_VERSION, false );
		}
	}

	/**
	 * Load Khattat textdomain honoring user's explicit in-plugin language preference
	 * (Default: Persian fa_IR, Switchable to English en_US).
	 *
	 * @return void
	 */
	public function load_translations() {
		$locale  = self::get_active_locale();
		$mo_file = KHATTAT_PLUGIN_DIR . 'languages/khattat-' . $locale . '.mo';

		unload_textdomain( 'khattat' );

		if ( is_readable( $mo_file ) ) {
			load_textdomain( 'khattat', $mo_file );
		} else {
			load_plugin_textdomain( 'khattat', false, dirname( KHATTAT_PLUGIN_BASENAME ) . '/languages' );
		}
	}

	/**
	 * Return active Khattat UI locale ('fa_IR' default or 'en_US').
	 *
	 * @return string
	 */
	public static function get_active_locale() {
		$saved = get_option( Settings::OPTION_KEY, array() );
		$lang  = isset( $saved['general']['language'] ) ? sanitize_text_field( $saved['general']['language'] ) : 'fa_IR';
		return in_array( $lang, array( 'fa_IR', 'en_US' ), true ) ? $lang : 'fa_IR';
	}

	/**
	 * Determine if Khattat UI should render in RTL direction.
	 *
	 * @return bool
	 */
	public static function is_ui_rtl() {
		return 'fa_IR' === self::get_active_locale();
	}
}
