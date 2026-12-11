<?php
/**
 * Performance & Static CSS File Cache Manager with Third-Party Cache Plugin Compatibility.
 *
 * Stores compiled frontend CSS inside `wp-content/uploads/khattat/css/khattat-frontend.css`
 * so zero dynamic CSS compilation or external requests occur on normal visitor page loads.
 *
 * @package AandsDev\Khattat\Cache
 */

namespace AandsDev\Khattat\Cache;

use AandsDev\Khattat\Core\Activator;
use AandsDev\Khattat\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CacheManager {

	const META_OPTION = 'khattat_css_meta';
	const CSS_FILE    = 'khattat-frontend.css';

	/**
	 * Retrieve compiled CSS metadata (and build file once if missing).
	 *
	 * @return array{
	 *     file_url:string,
	 *     file_path:string,
	 *     file_exists:bool,
	 *     inline_css:string,
	 *     hash:string,
	 *     file_size:int,
	 *     generated_at:string,
	 *     remote_google_urls:string[],
	 *     preload_links:array,
	 *     used_families:string[]
	 * }
	 */
	public static function get_or_build() {
		$settings      = Settings::get_all();
		$use_file      = ! isset( $settings['performance']['cache_css_file'] ) || ! empty( $settings['performance']['cache_css_file'] );
		$meta          = get_option( self::META_OPTION, array() );
		$paths         = self::get_css_file_paths();

		if ( $use_file && $paths && ! empty( $meta['hash'] ) && file_exists( $paths['path'] ) ) {
			return array(
				'file_url'           => set_url_scheme( $paths['url'] ),
				'file_path'          => $paths['path'],
				'file_exists'        => true,
				'inline_css'         => '',
				'hash'               => $meta['hash'],
				'file_size'          => (int) ( $meta['file_size'] ?? filesize( $paths['path'] ) ),
				'generated_at'       => (string) ( $meta['generated_at'] ?? '' ),
				'remote_google_urls' => is_array( $meta['remote_google_urls'] ?? null ) ? $meta['remote_google_urls'] : array(),
				'preload_links'      => is_array( $meta['preload_links'] ?? null ) ? $meta['preload_links'] : array(),
				'used_families'      => is_array( $meta['used_families'] ?? null ) ? $meta['used_families'] : array(),
			);
		}

		return self::rebuild( false );
	}

	/**
	 * Force rebuild of compiled CSS cache and notify third-party WordPress cache plugins.
	 *
	 * @param bool $purge_third_party Whether to flush external page/asset caches.
	 * @return array
	 */
	public static function rebuild( $purge_third_party = true ) {
		$settings = Settings::get_all();
		$compiled = CssGenerator::compile( $settings );
		$css      = $compiled['css'];
		$hash     = substr( md5( $css . KHATTAT_VERSION ), 0, 12 );
		$now      = current_time( 'mysql' );
		$use_file = ! isset( $settings['performance']['cache_css_file'] ) || ! empty( $settings['performance']['cache_css_file'] );
		$paths    = self::get_css_file_paths();

		$file_written = false;
		$file_size    = strlen( $css );

		if ( $use_file && $paths ) {
			if ( '' === $css ) {
				if ( file_exists( $paths['path'] ) ) {
					wp_delete_file( $paths['path'] );
				}
			} else {
				$bytes = @file_put_contents( $paths['path'], $css ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				if ( false !== $bytes ) {
					$file_written = true;
					$file_size    = (int) $bytes;
				}
			}
		} elseif ( $paths && file_exists( $paths['path'] ) ) {
			wp_delete_file( $paths['path'] );
		}

		$meta = array(
			'hash'               => $hash,
			'file_size'          => $file_size,
			'file_written'       => $file_written,
			'has_css'            => '' !== $css,
			'generated_at'       => $now,
			'remote_google_urls' => $compiled['remote_google_urls'],
			'preload_links'      => $compiled['preload_links'],
			'used_families'      => $compiled['used_families'],
		);

		update_option( self::META_OPTION, $meta, false );

		if ( $purge_third_party ) {
			self::purge_compatible_page_caches();
		}

		return array(
			'file_url'           => ( $file_written && $paths ) ? set_url_scheme( $paths['url'] ) : '',
			'file_path'          => $paths ? $paths['path'] : '',
			'file_exists'        => $file_written,
			'inline_css'         => $file_written ? '' : $css,
			'hash'               => $hash,
			'file_size'          => $file_size,
			'generated_at'       => $now,
			'remote_google_urls' => $compiled['remote_google_urls'],
			'preload_links'      => $compiled['preload_links'],
			'used_families'      => $compiled['used_families'],
		);
	}

	/**
	 * Purge compiled CSS file and rebuild clean state immediately.
	 *
	 * @return array Status summary.
	 */
	public static function purge_and_regenerate() {
		$paths = self::get_css_file_paths();
		if ( $paths && file_exists( $paths['path'] ) ) {
			wp_delete_file( $paths['path'] );
		}
		delete_option( self::META_OPTION );
		self::rebuild( true );
		return self::get_status();
	}

	/**
	 * Return detailed cache diagnostics for the Performance & Cache admin tab.
	 *
	 * @return array
	 */
	public static function get_status() {
		$paths    = self::get_css_file_paths();
		$meta     = get_option( self::META_OPTION, array() );
		$settings = Settings::get_all();
		$exists   = $paths && file_exists( $paths['path'] );

		return array(
			'cache_enabled'     => ! empty( $settings['performance']['cache_css_file'] ),
			'minify_enabled'    => ! empty( $settings['performance']['minify_css'] ),
			'load_only_used'    => ! empty( $settings['performance']['load_only_used'] ),
			'font_display'      => $settings['performance']['font_display'] ?? 'swap',
			'file_exists'       => $exists,
			'file_url'          => ( $exists && $paths ) ? set_url_scheme( $paths['url'] ) : '',
			'file_path_rel'     => 'wp-content/uploads/khattat/css/' . self::CSS_FILE,
			'file_size'         => $exists ? (int) filesize( $paths['path'] ) : (int) ( $meta['file_size'] ?? 0 ),
			'hash'              => (string) ( $meta['hash'] ?? '' ),
			'generated_at'      => (string) ( $meta['generated_at'] ?? '' ),
			'used_families'     => is_array( $meta['used_families'] ?? null ) ? $meta['used_families'] : array(),
			'preload_count'     => is_array( $meta['preload_links'] ?? null ) ? count( $meta['preload_links'] ) : 0,
			'remote_css_count'  => is_array( $meta['remote_google_urls'] ?? null ) ? count( $meta['remote_google_urls'] ) : 0,
		);
	}

	/**
	 * Return target path and URL for compiled CSS file inside uploads/khattat/css/.
	 *
	 * @return array{path:string, url:string}|false
	 */
	private static function get_css_file_paths() {
		$dirs = Activator::ensure_upload_directories();
		if ( ! is_array( $dirs ) ) {
			return false;
		}
		return array(
			'path' => $dirs['basedir'] . '/css/' . self::CSS_FILE,
			'url'  => $dirs['baseurl'] . '/css/' . self::CSS_FILE,
		);
	}

	/**
	 * Trigger standard cache flush hooks across popular WordPress caching & optimization plugins.
	 *
	 * @return void
	 */
	public static function purge_compatible_page_caches() {
		// WP Rocket.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		// LiteSpeed Cache.
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
		}
		// W3 Total Cache.
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		// WP Super Cache.
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		// Autoptimize.
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}
		// WP Fastest Cache.
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
		}
		// SiteGround Optimizer.
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}

		wp_cache_flush();
	}
}
