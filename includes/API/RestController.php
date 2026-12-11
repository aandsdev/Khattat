<?php
/**
 * WordPress REST API Controller for Khattat Admin Operations.
 *
 * Enforces capability checks (`manage_options`), WordPress REST Nonce authentication,
 * input sanitization, and automatic CSS cache regeneration.
 *
 * @package AandsDev\Khattat\API
 */

namespace AandsDev\Khattat\API;

use AandsDev\Khattat\Cache\CacheManager;
use AandsDev\Khattat\Colors\ColorManager;
use AandsDev\Khattat\Core\Plugin;
use AandsDev\Khattat\Core\Settings;
use AandsDev\Khattat\Extractor\FontExtractor;
use AandsDev\Khattat\Fonts\FontLibrary;
use AandsDev\Khattat\Fonts\FontUploader;
use AandsDev\Khattat\Fonts\GoogleFonts;
use AandsDev\Khattat\Typography\ElementsRegistry;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RestController extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'khattat/v1';

	/**
	 * Register all Khattat REST endpoints.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/state',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_state' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/settings/reset',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reset_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/settings/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/settings/import',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/preview/draft',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_preview_draft' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/fonts',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_fonts' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/fonts/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_font' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_font' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/fonts/variants/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_variant' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/fonts/upload',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload_font' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/google-fonts',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_google_fonts' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/google-fonts/add',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_google_font' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/extractor/analyze',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'analyze_external_fonts' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/extractor/import',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_extracted_fonts' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/cache/purge',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'purge_cache' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);
	}

	/**
	 * Verify administrator capability for all Khattat management endpoints.
	 *
	 * @return bool|WP_Error
	 */
	public function check_admin_permission() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'khattat_forbidden',
				__( 'شما سطح دسترسی لازم برای مدیریت تنظیمات خطاط را ندارید.', 'khattat' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * Return full initial application state.
	 *
	 * @return WP_REST_Response
	 */
	public function get_state() {
		return new WP_REST_Response( self::build_full_state(), 200 );
	}

	/**
	 * Assemble full state snapshot for the admin SPA.
	 *
	 * @return array
	 */
	public static function build_full_state() {
		$settings = Settings::get_all();
		$nonce    = wp_create_nonce( 'khattat_frontend_preview_' . get_current_user_id() );
		$prev_url = add_query_arg(
			array(
				'khattat_preview' => '1',
				'khattat_nonce'   => $nonce,
			),
			home_url( '/' )
		);

		return array(
			'version'          => KHATTAT_VERSION,
			'locale'           => Plugin::get_active_locale(),
			'is_rtl'           => Plugin::is_ui_rtl(),
			'home_url'         => home_url( '/' ),
			'preview_url'      => $prev_url,
			'settings'         => $settings,
			'fonts'            => FontLibrary::get_families(),
			'elements_groups'  => ElementsRegistry::get_all_groups(),
			'color_schema'     => ColorManager::get_fields_schema(),
			'cache_status'     => CacheManager::get_status(),
			'google_initial'   => GoogleFonts::search_catalog( '', 'all' ),
			'developer'        => array(
				'name'       => 'A&S Software Development Team',
				'url'        => 'https://dev.aandsglobal.com',
				'repository' => 'https://github.com/aandsdev/khattat',
				'license'    => 'GPL-2.0-or-later (100% Free)',
			),
		);
	}

	/**
	 * Save settings and rebuild compiled CSS cache.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_settings( WP_REST_Request $request ) {
		$prev_locale = Plugin::get_active_locale();
		$payload     = $request->get_json_params();
		if ( ! is_array( $payload ) || empty( $payload['settings'] ) || ! is_array( $payload['settings'] ) ) {
			return new WP_Error( 'khattat_invalid_payload', __( 'ساختار تنظیمات ارسال‌شده نامعتبر است.', 'khattat' ), array( 'status' => 400 ) );
		}

		$saved = Settings::update( $payload['settings'] );
		CacheManager::rebuild( true );

		$new_locale       = $saved['general']['language'] ?? 'fa_IR';
		$language_changed = ( $prev_locale !== $new_locale );

		if ( $language_changed ) {
			Plugin::instance()->load_translations();
		}

		return new WP_REST_Response(
			array(
				'success'          => true,
				'language_changed' => $language_changed,
				'message'          => __( 'تنظیمات خطاط با موفقیت ذخیره و فایل CSS به‌روزرسانی شد.', 'khattat' ),
				'settings'         => $saved,
				'fonts'            => FontLibrary::get_families(),
				'cache_status'     => CacheManager::get_status(),
			),
			200
		);
	}

	/**
	 * Reset settings back to defaults.
	 *
	 * @return WP_REST_Response
	 */
	public function reset_settings() {
		$reset = Settings::reset( true );
		CacheManager::rebuild( true );

		return new WP_REST_Response(
			array(
				'success'      => true,
				'message'      => __( 'تمام تنظیمات تایپوگرافی و رنگ به حالت پیش‌فرض بازنشانی شد.', 'khattat' ),
				'settings'     => $reset,
				'fonts'        => FontLibrary::get_families(),
				'cache_status' => CacheManager::get_status(),
			),
			200
		);
	}

	/**
	 * Export settings & remote font definitions as portable JSON package.
	 *
	 * @return WP_REST_Response
	 */
	public function export_settings() {
		$all_fonts    = FontLibrary::get_families();
		$remote_fonts = array();

		foreach ( $all_fonts as $fam ) {
			if ( 'remote' === $fam['hosting_mode'] ) {
				$remote_fonts[] = $fam;
			}
		}

		return new WP_REST_Response(
			Settings::build_export_package( $remote_fonts ),
			200
		);
	}

	/**
	 * Import settings & remote font definitions from JSON package.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_settings( WP_REST_Request $request ) {
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) || empty( $payload['settings'] ) || ! is_array( $payload['settings'] ) ) {
			return new WP_Error( 'khattat_invalid_import', __( 'فایل پشتیبان معتبر نیست یا ساختار تنظیمات خطاط را ندارد.', 'khattat' ), array( 'status' => 400 ) );
		}

		if ( isset( $payload['plugin'] ) && 'khattat' !== $payload['plugin'] ) {
			return new WP_Error( 'khattat_foreign_import', __( 'این فایل متعلق به افزونه خطاط نیست.', 'khattat' ), array( 'status' => 400 ) );
		}

		// Restore remote fonts if bundled in package.
		if ( ! empty( $payload['remote_fonts'] ) && is_array( $payload['remote_fonts'] ) ) {
			foreach ( $payload['remote_fonts'] as $rf ) {
				if ( empty( $rf['family_name'] ) ) {
					continue;
				}
				$fid = FontLibrary::find_or_create_family(
					array(
						'family_name'    => $rf['family_name'],
						'source'         => $rf['source'] ?? 'google',
						'hosting_mode'   => 'remote',
						'fallback_stack' => $rf['fallback_stack'] ?? 'sans-serif',
						'is_variable'    => ! empty( $rf['is_variable'] ),
						'axes'           => is_array( $rf['axes'] ?? null ) ? $rf['axes'] : array(),
						'remote_css_url' => $rf['remote_css_url'] ?? '',
					)
				);
				if ( ! is_wp_error( $fid ) && ! empty( $rf['variants'] ) && is_array( $rf['variants'] ) ) {
					foreach ( $rf['variants'] as $rv ) {
						$rv['hosting_mode'] = 'remote';
						FontLibrary::upsert_variant( $fid, $rv );
					}
				}
			}
		}

		$saved = Settings::update( $payload['settings'] );
		CacheManager::rebuild( true );

		return new WP_REST_Response(
			array(
				'success'      => true,
				'message'      => __( 'تنظیمات با موفقیت درون‌ریزی و اعمال شد.', 'khattat' ),
				'settings'     => $saved,
				'fonts'        => FontLibrary::get_families(),
				'cache_status' => CacheManager::get_status(),
			),
			200
		);
	}

	/**
	 * Store isolated Preview Draft state without modifying saved production options.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_preview_draft( WP_REST_Request $request ) {
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) || empty( $payload['settings'] ) || ! is_array( $payload['settings'] ) ) {
			return new WP_Error( 'khattat_invalid_draft', __( 'اطلاعات پیش‌نمایش نامعتبر است.', 'khattat' ), array( 'status' => 400 ) );
		}

		$nonce       = Settings::save_preview_draft( get_current_user_id(), $payload['settings'] );
		$preview_url = add_query_arg(
			array(
				'khattat_preview' => '1',
				'khattat_nonce'   => $nonce,
			),
			home_url( '/' )
		);

		return new WP_REST_Response(
			array(
				'success'     => true,
				'preview_url' => $preview_url,
			),
			200
		);
	}

	/**
	 * List/filter Central Font Library families.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function list_fonts( WP_REST_Request $request ) {
		$filters = array(
			'source' => sanitize_text_field( (string) $request->get_param( 'source' ) ),
			'search' => sanitize_text_field( (string) $request->get_param( 'search' ) ),
			'family' => sanitize_text_field( (string) $request->get_param( 'family' ) ),
			'weight' => sanitize_text_field( (string) $request->get_param( 'weight' ) ),
			'style'  => sanitize_text_field( (string) $request->get_param( 'style' ) ),
			'format' => sanitize_text_field( (string) $request->get_param( 'format' ) ),
		);

		return new WP_REST_Response(
			array(
				'fonts' => FontLibrary::get_families( $filters ),
			),
			200
		);
	}

	/**
	 * Update family metadata and variant preload/weight attributes.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_font( WP_REST_Request $request ) {
		$id      = (int) $request->get_param( 'id' );
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) ) {
			$payload = array();
		}

		$updated = FontLibrary::update_family( $id, $payload );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		CacheManager::rebuild( true );

		return new WP_REST_Response(
			array(
				'success'      => true,
				'message'      => __( 'اطلاعات خانواده فونت به‌روزرسانی شد.', 'khattat' ),
				'family'       => $updated,
				'fonts'        => FontLibrary::get_families(),
				'settings'     => Settings::get_all(),
				'cache_status' => CacheManager::get_status(),
			),
			200
		);
	}

	/**
	 * Smart Font Deletion endpoint (checks usage & requires confirmation when active).
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_font( WP_REST_Request $request ) {
		$id        = (int) $request->get_param( 'id' );
		$confirmed = filter_var( $request->get_param( 'confirmed' ), FILTER_VALIDATE_BOOLEAN );

		$res = FontLibrary::smart_delete_family( $id, $confirmed, true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		if ( ! empty( $res['deleted'] ) ) {
			CacheManager::rebuild( true );
		}

		$res['fonts']        = FontLibrary::get_families();
		$res['settings']     = Settings::get_all();
		$res['cache_status'] = CacheManager::get_status();

		return new WP_REST_Response( $res, 200 );
	}

	/**
	 * Delete an individual font weight/style variant.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_variant( WP_REST_Request $request ) {
		$variant_id = (int) $request->get_param( 'id' );
		$res        = FontLibrary::delete_variant( $variant_id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		CacheManager::rebuild( true );

		return new WP_REST_Response(
			array(
				'success'        => true,
				'family_deleted' => $res['family_deleted'],
				'message'        => __( 'وزن انتخاب‌شده حذف شد.', 'khattat' ),
				'fonts'          => FontLibrary::get_families(),
				'cache_status'   => CacheManager::get_status(),
			),
			200
		);
	}

	/**
	 * Handle custom font binary upload (WOFF2, WOFF, TTF).
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_font( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['font_file'] ) || ! is_array( $files['font_file'] ) ) {
			return new WP_Error( 'khattat_no_file', __( 'هیچ فایل فونتی انتخاب نشده است.', 'khattat' ), array( 'status' => 400 ) );
		}

		$meta_input = array(
			'family_name'    => (string) $request->get_param( 'family_name' ),
			'font_weight'    => (string) $request->get_param( 'font_weight' ),
			'font_style'     => (string) $request->get_param( 'font_style' ),
			'fallback_stack' => (string) $request->get_param( 'fallback_stack' ),
			'preload'        => filter_var( $request->get_param( 'preload' ), FILTER_VALIDATE_BOOLEAN ),
		);

		$family = FontUploader::handle_upload( $files['font_file'], $meta_input );
		if ( is_wp_error( $family ) ) {
			return $family;
		}

		CacheManager::rebuild( true );

		return new WP_REST_Response(
			array(
				'success'      => true,
				'message'      => sprintf(
					/* translators: %s: font family name */
					__( 'فونت «%s» با موفقیت اعتبارسنجی و به کتابخانه اضافه شد.', 'khattat' ),
					$family['family_name']
				),
				'family'       => $family,
				'fonts'        => FontLibrary::get_families(),
				'cache_status' => CacheManager::get_status(),
			),
			200
		);
	}

	/**
	 * Search Google Fonts catalog (plus live CSS2 API probe).
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function search_google_fonts( WP_REST_Request $request ) {
		$query  = sanitize_text_field( (string) $request->get_param( 'query' ) );
		$subset = sanitize_text_field( (string) $request->get_param( 'subset' ) );

		return new WP_REST_Response(
			array(
				'items' => GoogleFonts::search_catalog( $query, $subset ?: 'all' ),
			),
			200
		);
	}

	/**
	 * Add Google Font (Remote or Local Hosting) to Central Font Library.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_google_font( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$family = GoogleFonts::add_to_library( $params );
		if ( is_wp_error( $family ) ) {
			return $family;
		}

		CacheManager::rebuild( true );

		return new WP_REST_Response(
			array(
				'success'      => true,
				'message'      => sprintf(
					/* translators: %s: Google Font name */
					__( 'فونت گوگل «%s» با موفقیت به کتابخانه خطاط اضافه شد.', 'khattat' ),
					$family['family_name']
				),
				'family'       => $family,
				'fonts'        => FontLibrary::get_families(),
				'cache_status' => CacheManager::get_status(),
			),
			200
		);
	}

	/**
	 * Analyze external Page URL or CSS URL for Defined & Used Fonts.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function analyze_external_fonts( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$url    = isset( $params['url'] ) ? trim( (string) $params['url'] ) : '';
		$mode   = isset( $params['mode'] ) ? sanitize_key( $params['mode'] ) : 'page_url';

		$report = FontExtractor::analyze( $url, $mode );
		if ( is_wp_error( $report ) ) {
			return $report;
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'report'  => $report,
			),
			200
		);
	}

	/**
	 * Import user-selected extracted fonts into Central Font Library.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_extracted_fonts( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$items  = isset( $params['items'] ) && is_array( $params['items'] ) ? $params['items'] : array();

		if ( empty( $items ) ) {
			return new WP_Error( 'khattat_no_extracted_items', __( 'هیچ فونتی برای افزودن به کتابخانه انتخاب نشده است.', 'khattat' ), array( 'status' => 400 ) );
		}

		$result = FontExtractor::import_selected( $items );
		CacheManager::rebuild( true );

		return new WP_REST_Response(
			array(
				'success'      => $result['imported'] > 0,
				'imported'     => $result['imported'],
				'failed'       => $result['failed'],
				'errors'       => $result['errors'],
				'message'      => sprintf(
					/* translators: %d: imported count */
					__( '%d فونت استخراج‌شده به کتابخانه خطاط اضافه شد.', 'khattat' ),
					$result['imported']
				),
				'fonts'        => FontLibrary::get_families(),
				'cache_status' => CacheManager::get_status(),
			),
			200
		);
	}

	/**
	 * Manually purge & regenerate static CSS cache.
	 *
	 * @return WP_REST_Response
	 */
	public function purge_cache() {
		$status = CacheManager::purge_and_regenerate();

		return new WP_REST_Response(
			array(
				'success'      => true,
				'message'      => __( 'کش CSS پاک‌سازی و نسخه بهینه جدید تولید شد.', 'khattat' ),
				'cache_status' => $status,
			),
			200
		);
	}
}
