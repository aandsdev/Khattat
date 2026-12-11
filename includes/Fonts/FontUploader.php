<?php
/**
 * Custom Font Uploader (WOFF2, WOFF, TTF) with Binary Verification & Variable Font Detection.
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

class FontUploader {

	/**
	 * Handle custom font file upload and register in Central Font Library.
	 *
	 * @param array $file_entry $_FILES['font_file'] entry.
	 * @param array $meta_input {
	 *     @type string $family_name    Font family name.
	 *     @type string $font_weight    Weight ('400', '700', '100 900', etc.).
	 *     @type string $font_style     'normal' or 'italic'.
	 *     @type string $fallback_stack Optional fallback stack.
	 *     @type bool   $preload        Optional preload flag.
	 * }
	 * @return array|WP_Error Updated family record.
	 */
	public static function handle_upload( array $file_entry, array $meta_input ) {
		$family_name = FontLibrary::sanitize_family_name( $meta_input['family_name'] ?? '' );
		if ( '' === $family_name ) {
			return new WP_Error( 'khattat_missing_family_name', __( 'لطفاً نام خانواده فونت را وارد کنید.', 'khattat' ) );
		}

		$validated = FontValidator::validate_uploaded_file( $file_entry );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		$dirs = Activator::ensure_upload_directories();
		if ( ! is_array( $dirs ) ) {
			return new WP_Error( 'khattat_upload_dir_error', __( 'ایجاد پوشه ذخیره فونت‌ها در وردپرس ممکن نیست.', 'khattat' ) );
		}

		$bin_meta = $validated['meta'];
		$weight   = FontLibrary::sanitize_weight_value( $meta_input['font_weight'] ?? '400' );
		$style    = in_array( $meta_input['font_style'] ?? 'normal', array( 'normal', 'italic' ), true ) ? $meta_input['font_style'] : 'normal';
		$preload  = ! empty( $meta_input['preload'] );

		// If binary inspector detected a variable wght axis, automatically set CSS weight range (e.g. '100 900') if single weight was left at default.
		if ( $bin_meta['is_variable'] && ! empty( $bin_meta['axes']['wght'] ) && strpos( $weight, ' ' ) === false ) {
			$w_min  = (int) round( $bin_meta['axes']['wght']['min'] );
			$w_max  = (int) round( $bin_meta['axes']['wght']['max'] );
			if ( $w_max > $w_min ) {
				$weight = $w_min . ' ' . $w_max;
			}
		}

		$filename   = UrlGuard::sanitize_storage_filename(
			$family_name . '-' . str_replace( ' ', '-', $weight ) . '-' . $style,
			$bin_meta['format']
		);
		$local_path = $dirs['basedir'] . '/fonts/custom/' . $filename;
		$local_url  = $dirs['baseurl'] . '/fonts/custom/' . $filename;

		$written = @file_put_contents( $local_path, $validated['binary'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === $written ) {
			return new WP_Error( 'khattat_write_failed', __( 'ذخیره فایل فونت در پوشه آپلود با خطا مواجه شد.', 'khattat' ) );
		}

		$family_id = FontLibrary::find_or_create_family(
			array(
				'family_name'    => $family_name,
				'source'         => 'upload',
				'hosting_mode'   => 'local',
				'fallback_stack' => $meta_input['fallback_stack'] ?? 'sans-serif',
				'is_variable'    => $bin_meta['is_variable'],
				'axes'           => $bin_meta['axes'],
			)
		);

		if ( is_wp_error( $family_id ) ) {
			FontLibrary::safe_delete_owned_file( $local_path );
			return $family_id;
		}

		$variant_id = FontLibrary::upsert_variant(
			$family_id,
			array(
				'font_weight'  => $weight,
				'font_style'   => $style,
				'font_format'  => $bin_meta['format'],
				'hosting_mode' => 'local',
				'file_path'    => $local_path,
				'file_url'     => $local_url,
				'source_url'   => '',
				'file_size'    => $bin_meta['size'],
				'is_variable'  => $bin_meta['is_variable'],
				'axes'         => $bin_meta['axes'],
				'preload'      => $preload,
			)
		);

		if ( is_wp_error( $variant_id ) ) {
			FontLibrary::safe_delete_owned_file( $local_path );
			return $variant_id;
		}

		return FontLibrary::get_family( $family_id );
	}
}
