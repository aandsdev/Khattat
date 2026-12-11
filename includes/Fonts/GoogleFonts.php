<?php
/**
 * Google Fonts Manager (CSS2 API, Built-in Rich Persian/Arabic & Latin Catalog, Remote & Local Hosting).
 *
 * @package AandsDev\Khattat\Fonts
 */

namespace AandsDev\Khattat\Fonts;

use AandsDev\Khattat\Core\Activator;
use AandsDev\Khattat\Security\FontValidator;
use AandsDev\Khattat\Security\UrlGuard;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GoogleFonts {

	/**
	 * Search built-in Google Fonts catalog (with full Persian/Arabic & Latin coverage)
	 * and optionally probe any custom Google Font name via CSS2 API.
	 *
	 * @param string $query  Search term.
	 * @param string $subset Optional subset filter ('all', 'arabic', 'latin').
	 * @return array
	 */
	public static function search_catalog( $query = '', $subset = 'all' ) {
		$catalog = self::get_builtin_catalog();
		$query   = strtolower( trim( (string) $query ) );
		$subset  = strtolower( trim( (string) $subset ) );

		$results = array();
		foreach ( $catalog as $item ) {
			if ( 'all' !== $subset && '' !== $subset && ! in_array( $subset, $item['subsets'], true ) ) {
				continue;
			}
			if ( '' !== $query && strpos( strtolower( $item['family'] ), $query ) === false ) {
				continue;
			}
			$results[] = $item;
		}

		// If user searched an exact Google Font name not in the local index, allow probing Google Fonts CSS2 API directly!
		if ( '' !== $query && empty( $results ) && strlen( $query ) >= 2 ) {
			$probed = self::probe_live_google_font( $query );
			if ( $probed ) {
				$results[] = $probed;
			}
		}

		return $results;
	}

	/**
	 * Probe Google Fonts CSS2 API live for any valid family name not in the offline index.
	 *
	 * @param string $raw_query Raw family query.
	 * @return array|null
	 */
	private static function probe_live_google_font( $raw_query ) {
		$candidate = ucwords( preg_replace( '/[^a-zA-Z0-9\s\-]/', '', $raw_query ) );
		$candidate = trim( preg_replace( '/\s+/', ' ', (string) $candidate ) );
		if ( '' === $candidate ) {
			return null;
		}

		$css2_url = self::build_css2_url( $candidate, array( '400', '700' ), array( 'normal' ) );
		$res      = UrlGuard::safe_get(
			$css2_url,
			array(
				'timeout'    => 6,
				'user_agent' => self::get_woff2_user_agent(),
			)
		);

		if ( is_wp_error( $res ) || 200 !== (int) $res['status'] || strpos( $res['body'], '@font-face' ) === false ) {
			return null;
		}

		// Extract canonical family name from returned CSS.
		$canonical = $candidate;
		if ( preg_match( "/font-family:\s*['\"]?([^'\";]+)['\"]?/i", $res['body'], $m ) ) {
			$canonical = trim( $m[1] );
		}

		return array(
			'family'      => $canonical,
			'category'    => 'sans-serif',
			'subsets'     => array( 'latin' ),
			'weights'     => array( '300', '400', '500', '600', '700' ),
			'styles'      => array( 'normal', 'italic' ),
			'is_variable' => false,
			'axes'        => array(),
		);
	}

	/**
	 * Build official Google Fonts CSS2 API URL for a family and selected weights/styles.
	 *
	 * @param string   $family        Exact Google Font family name.
	 * @param string[] $weights       Selected numeric weights (e.g. ['400', '700']).
	 * @param string[] $styles        Selected styles (['normal'] or ['normal', 'italic']).
	 * @param string   $font_display  CSS font-display value.
	 * @return string
	 */
	public static function build_css2_url( $family, array $weights = array( '400' ), array $styles = array( 'normal' ), $font_display = 'swap' ) {
		$family  = trim( (string) $family );
		$encoded = str_replace( '%20', '+', rawurlencode( $family ) );

		$clean_weights = array();
		foreach ( $weights as $w ) {
			$w = (int) $w;
			if ( $w >= 100 && $w <= 900 ) {
				$clean_weights[] = $w;
			}
		}
		if ( empty( $clean_weights ) ) {
			$clean_weights = array( 400 );
		}
		$clean_weights = array_values( array_unique( $clean_weights ) );
		sort( $clean_weights, SORT_NUMERIC );

		$has_italic = in_array( 'italic', $styles, true );
		$has_normal = in_array( 'normal', $styles, true ) || ! $has_italic;

		if ( $has_italic ) {
			$tuples = array();
			if ( $has_normal ) {
				foreach ( $clean_weights as $w ) {
					$tuples[] = '0,' . $w;
				}
			}
			foreach ( $clean_weights as $w ) {
				$tuples[] = '1,' . $w;
			}
			$spec = ':ital,wght@' . implode( ';', $tuples );
		} else {
			$spec = ':wght@' . implode( ';', $clean_weights );
		}

		$display = in_array( $font_display, array( 'swap', 'auto', 'block', 'fallback', 'optional' ), true ) ? $font_display : 'swap';

		return 'https://fonts.googleapis.com/css2?family=' . $encoded . $spec . '&display=' . $display;
	}

	/**
	 * Add a Google Font to the Central Font Library using either Remote Loading or Local Hosting.
	 * In Local Hosting mode, ONLY the user-selected weights and styles are fetched and stored!
	 *
	 * @param array $params {
	 *     @type string   $family       Font family name.
	 *     @type string[] $weights      Selected weights.
	 *     @type string[] $styles       Selected styles ('normal', 'italic').
	 *     @type string   $hosting_mode 'remote' or 'local'.
	 * }
	 * @return array|WP_Error Added/updated FontLibrary family record.
	 */
	public static function add_to_library( array $params ) {
		$family_name  = FontLibrary::sanitize_family_name( $params['family'] ?? '' );
		$hosting_mode = in_array( $params['hosting_mode'] ?? 'local', array( 'local', 'remote' ), true ) ? $params['hosting_mode'] : 'local';
		$weights      = isset( $params['weights'] ) && is_array( $params['weights'] ) ? $params['weights'] : array( '400' );
		$styles       = isset( $params['styles'] ) && is_array( $params['styles'] ) ? $params['styles'] : array( 'normal' );

		if ( '' === $family_name ) {
			return new WP_Error( 'khattat_invalid_google_family', __( 'نام فونت گوگل نامعتبر است.', 'khattat' ) );
		}

		$clean_weights = array();
		foreach ( $weights as $w ) {
			if ( preg_match( '/^\d{3}$/', trim( (string) $w ) ) ) {
				$clean_weights[] = trim( (string) $w );
			}
		}
		if ( empty( $clean_weights ) ) {
			$clean_weights = array( '400' );
		}

		$clean_styles = array_values( array_intersect( $styles, array( 'normal', 'italic' ) ) );
		if ( empty( $clean_styles ) ) {
			$clean_styles = array( 'normal' );
		}

		$catalog_meta = self::find_in_catalog( $family_name );
		$fallback     = $catalog_meta ? self::category_to_fallback( $catalog_meta['category'] ) : 'sans-serif';
		$is_variable  = $catalog_meta ? (bool) $catalog_meta['is_variable'] : false;
		$axes         = $catalog_meta ? $catalog_meta['axes'] : array();

		$css2_url = self::build_css2_url( $family_name, $clean_weights, $clean_styles, 'swap' );

		// Mode 1: Remote Loading directly from Google Fonts CSS2 servers.
		if ( 'remote' === $hosting_mode ) {
			$family_id = FontLibrary::find_or_create_family(
				array(
					'family_name'    => $family_name,
					'source'         => 'google',
					'hosting_mode'   => 'remote',
					'fallback_stack' => $fallback,
					'is_variable'    => $is_variable,
					'axes'           => $axes,
					'remote_css_url' => $css2_url,
					'notes'          => 'Google Fonts (Remote CSS2)',
				)
			);

			if ( is_wp_error( $family_id ) ) {
				return $family_id;
			}

			foreach ( $clean_styles as $st ) {
				foreach ( $clean_weights as $wt ) {
					FontLibrary::upsert_variant(
						$family_id,
						array(
							'font_weight'  => $wt,
							'font_style'   => $st,
							'font_format'  => 'css2',
							'hosting_mode' => 'remote',
							'file_path'    => '',
							'file_url'     => $css2_url,
							'source_url'   => $css2_url,
							'file_size'    => 0,
							'is_variable'  => $is_variable,
							'axes'         => $axes,
						)
					);
				}
			}

			return FontLibrary::get_family( $family_id );
		}

		// Mode 2: Local Hosting — Fetch CSS2 stylesheet for selected weights & styles only, download WOFF2 subsets to uploads/khattat/fonts/google/.
		$css_res = UrlGuard::safe_get(
			$css2_url,
			array(
				'timeout'    => 15,
				'user_agent' => self::get_woff2_user_agent(),
			)
		);

		if ( is_wp_error( $css_res ) ) {
			return $css_res;
		}

		if ( 200 !== (int) $css_res['status'] || strpos( $css_res['body'], '@font-face' ) === false ) {
			return new WP_Error(
				'khattat_google_css_failed',
				__( 'دریافت اطلاعات فونت از Google Fonts با خطا مواجه شد. نام فونت یا اتصال اینترنت سرور را بررسی کنید.', 'khattat' )
			);
		}

		$dirs = Activator::ensure_upload_directories();
		if ( ! is_array( $dirs ) ) {
			return new WP_Error( 'khattat_upload_dir_error', __( 'پوشه ذخیره فونت‌ها قابل دسترسی نیست.', 'khattat' ) );
		}

		$parsed_faces = self::parse_google_css2_blocks( $css_res['body'] );
		if ( empty( $parsed_faces ) ) {
			return new WP_Error( 'khattat_google_parse_empty', __( 'هیچ فایل فونتی در پاسخ Google Fonts یافت نشد.', 'khattat' ) );
		}

		$family_id = FontLibrary::find_or_create_family(
			array(
				'family_name'    => $family_name,
				'source'         => 'google',
				'hosting_mode'   => 'local',
				'fallback_stack' => $fallback,
				'is_variable'    => $is_variable,
				'axes'           => $axes,
				'remote_css_url' => '',
				'notes'          => 'Google Fonts (Local Hosted)',
			)
		);

		if ( is_wp_error( $family_id ) ) {
			return $family_id;
		}

		// Deduplicate downloads when multiple unicode-range blocks point to the exact same WOFF2 file URL!
		$downloaded_cache = array();
		$saved_variants   = 0;

		foreach ( $parsed_faces as $face ) {
			// Strict filter: ensure only requested weights & styles are processed.
			if ( ! in_array( $face['style'], $clean_styles, true ) ) {
				continue;
			}

			$remote_font_url = $face['url'];
			if ( ! isset( $downloaded_cache[ $remote_font_url ] ) ) {
				$bin_res = UrlGuard::safe_get(
					$remote_font_url,
					array(
						'max_bytes' => UrlGuard::MAX_FONT_BYTES,
						'timeout'   => 15,
					)
				);
				if ( is_wp_error( $bin_res ) || 200 !== (int) $bin_res['status'] ) {
					continue;
				}

				$validated = FontValidator::validate_binary( $bin_res['body'] );
				if ( is_wp_error( $validated ) ) {
					continue;
				}

				$filename   = UrlGuard::sanitize_storage_filename(
					$family_name . '-' . $face['weight'] . '-' . $face['style'] . '-' . $face['subset'],
					$validated['format']
				);
				$local_path = $dirs['basedir'] . '/fonts/google/' . $filename;
				$local_url  = $dirs['baseurl'] . '/fonts/google/' . $filename;

				$written = @file_put_contents( $local_path, $bin_res['body'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				if ( false === $written ) {
					continue;
				}

				$downloaded_cache[ $remote_font_url ] = array(
					'path' => $local_path,
					'url'  => $local_url,
					'meta' => $validated,
				);
			}

			$cached = $downloaded_cache[ $remote_font_url ];
			$v_id   = FontLibrary::upsert_variant(
				$family_id,
				array(
					'font_weight'   => $face['weight'],
					'font_style'    => $face['style'],
					'font_format'   => $cached['meta']['format'],
					'hosting_mode'  => 'local',
					'file_path'     => $cached['path'],
					'file_url'      => $cached['url'],
					'source_url'    => $remote_font_url,
					'unicode_range' => $face['unicode_range'],
					'file_size'     => $cached['meta']['size'],
					'is_variable'   => $cached['meta']['is_variable'] || $is_variable,
					'axes'          => ! empty( $cached['meta']['axes'] ) ? $cached['meta']['axes'] : $axes,
				)
			);

			if ( ! is_wp_error( $v_id ) ) {
				$saved_variants++;
			}
		}

		if ( 0 === $saved_variants ) {
			return new WP_Error( 'khattat_google_download_zero', __( 'دانلود فایل‌های فونت روی هاست با خطا مواجه شد.', 'khattat' ) );
		}

		return FontLibrary::get_family( $family_id );
	}

	/**
	 * Parse Google Fonts CSS2 response blocks including subset comments and unicode-range.
	 *
	 * @param string $css Raw CSS2 response.
	 * @return array<int, array{subset:string, weight:string, style:string, url:string, unicode_range:string}>
	 */
	public static function parse_google_css2_blocks( $css ) {
		$blocks = array();
		$regex  = '#(?:/\*\s*([a-z0-9\-]+)\s*\*/\s*)?@font-face\s*\{([^}]+)\}#i';

		if ( ! preg_match_all( $regex, $css, $matches, PREG_SET_ORDER ) ) {
			return array();
		}

		foreach ( $matches as $m ) {
			$subset = ! empty( $m[1] ) ? sanitize_key( $m[1] ) : 'default';
			$body   = $m[2];

			$style = 'normal';
			if ( preg_match( '/font-style\s*:\s*(normal|italic|oblique)/i', $body, $sm ) ) {
				$style = strtolower( $sm[1] );
			}

			$weight = '400';
			if ( preg_match( '/font-weight\s*:\s*([0-9]+\s*[0-9]*|normal|bold)/i', $body, $wm ) ) {
				$weight = FontLibrary::sanitize_weight_value( $wm[1] );
			}

			$url = '';
			if ( preg_match( '/url\(\s*[\'"]?(https:\/\/fonts\.gstatic\.com\/[^\'")\s]+)[\'"]?\s*\)/i', $body, $um ) ) {
				$url = trim( $um[1] );
			}
			if ( '' === $url ) {
				continue;
			}

			$u_range = '';
			if ( preg_match( '/unicode-range\s*:\s*([^;]+);?/i', $body, $rm ) ) {
				$u_range = trim( $rm[1] );
			}

			$blocks[] = array(
				'subset'        => $subset,
				'weight'        => $weight,
				'style'         => $style,
				'url'           => $url,
				'unicode_range' => $u_range,
			);
		}

		return $blocks;
	}

	/**
	 * Modern browser User-Agent so Google Fonts CSS2 serves compact WOFF2 subsets.
	 *
	 * @return string
	 */
	private static function get_woff2_user_agent() {
		return 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';
	}

	/**
	 * Look up family metadata in built-in catalog.
	 *
	 * @param string $family_name Family name.
	 * @return array|null
	 */
	private static function find_in_catalog( $family_name ) {
		$target = strtolower( trim( $family_name ) );
		foreach ( self::get_builtin_catalog() as $item ) {
			if ( strtolower( $item['family'] ) === $target ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Convert Google category to valid CSS fallback stack.
	 *
	 * @param string $category Category name.
	 * @return string
	 */
	private static function category_to_fallback( $category ) {
		if ( 'serif' === $category ) {
			return 'serif';
		}
		if ( 'monospace' === $category ) {
			return 'monospace';
		}
		return 'sans-serif';
	}

	/**
	 * Built-in catalog of top Persian/Arabic & Global Google Fonts with weights, styles, and Variable axes.
	 *
	 * @return array
	 */
	public static function get_builtin_catalog() {
		$wght_100_900 = array( 'wght' => array( 'min' => 100, 'max' => 900, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) );
		$wght_200_900 = array( 'wght' => array( 'min' => 200, 'max' => 900, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) );
		$wght_300_800 = array( 'wght' => array( 'min' => 300, 'max' => 800, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) );
		$wght_wdth    = array(
			'wght' => array( 'min' => 100, 'max' => 900, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ),
			'wdth' => array( 'min' => 75, 'max' => 125, 'default' => 100, 'step' => 1, 'label' => 'Width (wdth)' ),
		);
		$inter_axes   = array(
			'wght' => array( 'min' => 100, 'max' => 900, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ),
			'opsz' => array( 'min' => 14, 'max' => 32, 'default' => 16, 'step' => 1, 'label' => 'Optical Size (opsz)' ),
		);

		$all_w = array( '100', '200', '300', '400', '500', '600', '700', '800', '900' );
		$std_w = array( '300', '400', '500', '600', '700', '800' );

		return array(
			// Persian & Arabic Priority Families.
			array( 'family' => 'Vazirmatn', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => $wght_100_900 ),
			array( 'family' => 'Noto Sans Arabic', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => $wght_wdth ),
			array( 'family' => 'Noto Naskh Arabic', 'category' => 'serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 400, 'max' => 700, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Readex Pro', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '200', '300', '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 200, 'max' => 700, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Rubik', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '300', '400', '500', '600', '700', '800', '900' ), 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 300, 'max' => 900, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Cairo', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '200', '300', '400', '500', '600', '700', '800', '900' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => $wght_200_900 ),
			array( 'family' => 'Tajawal', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '200', '300', '400', '500', '700', '800', '900' ), 'styles' => array( 'normal' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'IBM Plex Sans Arabic', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '100', '200', '300', '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Almarai', 'category' => 'sans-serif', 'subsets' => array( 'arabic' ), 'weights' => array( '300', '400', '700', '800' ), 'styles' => array( 'normal' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Lalezar', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '400' ), 'styles' => array( 'normal' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Markazi Text', 'category' => 'serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 400, 'max' => 700, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'El Messiri', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 400, 'max' => 700, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Changa', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '200', '300', '400', '500', '600', '700', '800' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 200, 'max' => 800, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Amiri', 'category' => 'serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '400', '700' ), 'styles' => array( 'normal', 'italic' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Scheherazade New', 'category' => 'serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Mirza', 'category' => 'serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Harmattan', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Baloo Bhaijaan 2', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => array( '400', '500', '600', '700', '800' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 400, 'max' => 800, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Alexandria', 'category' => 'sans-serif', 'subsets' => array( 'arabic', 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => $wght_100_900 ),
			array( 'family' => 'Noto Kufi Arabic', 'category' => 'sans-serif', 'subsets' => array( 'arabic' ), 'weights' => $all_w, 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => $wght_100_900 ),

			// Global Latin / Multilingual Priority Families.
			array( 'family' => 'Inter', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => $inter_axes ),
			array( 'family' => 'Roboto', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => $wght_wdth ),
			array( 'family' => 'Open Sans', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => $std_w, 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 300, 'max' => 800, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ), 'wdth' => array( 'min' => 75, 'max' => 100, 'default' => 100, 'step' => 1, 'label' => 'Width (wdth)' ) ) ),
			array( 'family' => 'Poppins', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal', 'italic' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Montserrat', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => $wght_100_900 ),
			array( 'family' => 'Lato', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => array( '100', '300', '400', '700', '900' ), 'styles' => array( 'normal', 'italic' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Plus Jakarta Sans', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => array( '200', '300', '400', '500', '600', '700', '800' ), 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 200, 'max' => 800, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'DM Sans', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 100, 'max' => 900, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ), 'opsz' => array( 'min' => 9, 'max' => 40, 'default' => 14, 'step' => 1, 'label' => 'Optical Size (opsz)' ) ) ),
			array( 'family' => 'Nunito', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => array( '200', '300', '400', '500', '600', '700', '800', '900' ), 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => $wght_200_900 ),
			array( 'family' => 'Raleway', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => $wght_100_900 ),
			array( 'family' => 'Oswald', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => array( '200', '300', '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 200, 'max' => 700, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Playfair Display', 'category' => 'serif', 'subsets' => array( 'latin' ), 'weights' => array( '400', '500', '600', '700', '800', '900' ), 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 400, 'max' => 900, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Merriweather', 'category' => 'serif', 'subsets' => array( 'latin' ), 'weights' => array( '300', '400', '700', '900' ), 'styles' => array( 'normal', 'italic' ), 'is_variable' => false, 'axes' => array() ),
			array( 'family' => 'Lora', 'category' => 'serif', 'subsets' => array( 'latin' ), 'weights' => array( '400', '500', '600', '700' ), 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 400, 'max' => 700, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Work Sans', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => $wght_100_900 ),
			array( 'family' => 'Manrope', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => array( '200', '300', '400', '500', '600', '700', '800' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 200, 'max' => 800, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'Outfit', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => $all_w, 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => $wght_100_900 ),
			array( 'family' => 'Space Grotesk', 'category' => 'sans-serif', 'subsets' => array( 'latin' ), 'weights' => array( '300', '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => $wght_300_800 ),
			array( 'family' => 'Fira Code', 'category' => 'monospace', 'subsets' => array( 'latin' ), 'weights' => array( '300', '400', '500', '600', '700' ), 'styles' => array( 'normal' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 300, 'max' => 700, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
			array( 'family' => 'JetBrains Mono', 'category' => 'monospace', 'subsets' => array( 'latin' ), 'weights' => array( '100', '200', '300', '400', '500', '600', '700', '800' ), 'styles' => array( 'normal', 'italic' ), 'is_variable' => true, 'axes' => array( 'wght' => array( 'min' => 100, 'max' => 800, 'default' => 400, 'step' => 1, 'label' => 'Weight (wght)' ) ) ),
		);
	}
}
