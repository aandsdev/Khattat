<?php
/**
 * Font Binary Signature, Extension, Size, and MIME Validator.
 *
 * @package AandsDev\Khattat\Security
 */

namespace AandsDev\Khattat\Security;

use AandsDev\Khattat\Fonts\VariableFontInspector;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FontValidator {

	const MAX_FILE_SIZE = 15728640; // 15 MB.
	const MIN_FILE_SIZE = 64;       // Minimum valid header size.

	/**
	 * Supported font formats and canonical MIME types.
	 *
	 * @return array<string, array{mime:string[], css_format:string}>
	 */
	public static function get_supported_formats() {
		return array(
			'woff2' => array(
				'mime'       => array( 'font/woff2', 'application/font-woff2', 'application/octet-stream' ),
				'css_format' => 'woff2',
			),
			'woff'  => array(
				'mime'       => array( 'font/woff', 'application/font-woff', 'application/x-font-woff', 'application/octet-stream' ),
				'css_format' => 'woff',
			),
			'ttf'   => array(
				'mime'       => array( 'font/ttf', 'font/sfnt', 'application/x-font-ttf', 'application/x-font-truetype', 'application/octet-stream' ),
				'css_format' => 'truetype',
			),
		);
	}

	/**
	 * Validate raw binary font data and optionally verify expected extension.
	 *
	 * @param string      $binary        Raw font file contents.
	 * @param string|null $expected_ext  Optional expected extension ('woff2', 'woff', 'ttf').
	 * @param array       $css_hints     Optional @font-face hints for variable font ranges.
	 * @return array{format:string, css_format:string, mime:string, size:int, is_variable:bool, axes:array}|WP_Error
	 */
	public static function validate_binary( $binary, $expected_ext = null, array $css_hints = array() ) {
		if ( ! is_string( $binary ) ) {
			return new WP_Error( 'khattat_empty_font', __( 'محتوای فایل فونت قابل خواندن نیست.', 'khattat' ) );
		}

		$size = strlen( $binary );
		if ( $size < self::MIN_FILE_SIZE ) {
			return new WP_Error( 'khattat_font_too_small', __( 'فایل فونت ناقص یا نامعتبر است.', 'khattat' ) );
		}

		if ( $size > self::MAX_FILE_SIZE ) {
			return new WP_Error( 'khattat_font_too_large', __( 'حجم فایل فونت بیش از حد مجاز (۱۵ مگابایت) است.', 'khattat' ) );
		}

		// Detect actual binary format via magic signature bytes.
		$magic           = substr( $binary, 0, 4 );
		$detected_format = '';

		if ( 'wOF2' === $magic ) {
			$detected_format = 'woff2';
		} elseif ( 'wOFF' === $magic ) {
			$detected_format = 'woff';
		} elseif ( "\x00\x01\x00\x00" === $magic || 'true' === $magic ) {
			$detected_format = 'ttf';
		}

		if ( '' === $detected_format ) {
			return new WP_Error(
				'khattat_invalid_font_signature',
				__( 'امضای باینری فایل معتبر نیست. فقط فرمت‌های استاندارد WOFF2، WOFF و TTF مجاز هستند.', 'khattat' )
			);
		}

		if ( null !== $expected_ext && '' !== $expected_ext ) {
			$clean_ext = strtolower( ltrim( trim( $expected_ext ), '.' ) );
			$supported = self::get_supported_formats();
			if ( ! isset( $supported[ $clean_ext ] ) ) {
				return new WP_Error( 'khattat_unsupported_ext', __( 'پسوند فایل پشتیبانی نمی‌شود. فقط WOFF2، WOFF و TTF مجازند.', 'khattat' ) );
			}
			if ( $clean_ext !== $detected_format ) {
				return new WP_Error(
					'khattat_ext_mismatch',
					sprintf(
						/* translators: 1: file extension, 2: detected binary format */
						__( 'پسوند فایل (%1$s) با محتوای واقعی باینری فونت (%2$s) مطابقت ندارد.', 'khattat' ),
						strtoupper( $clean_ext ),
						strtoupper( $detected_format )
					)
				);
			}
		}

		// Scan header slice against polyglot PHP/HTML script tags.
		$header_probe = substr( $binary, 0, 2048 );
		if ( stripos( $header_probe, '<?php' ) !== false || stripos( $header_probe, '<script' ) !== false ) {
			return new WP_Error( 'khattat_malicious_payload', __( 'فایل بارگذاری‌شده حاوی کدهای غیرمجاز است و مسدود شد.', 'khattat' ) );
		}

		$formats  = self::get_supported_formats();
		$var_info = VariableFontInspector::inspect_binary( $binary, $detected_format, $css_hints );

		return array(
			'format'      => $detected_format,
			'css_format'  => $formats[ $detected_format ]['css_format'],
			'mime'        => $formats[ $detected_format ]['mime'][0],
			'size'        => $size,
			'is_variable' => $var_info['is_variable'],
			'axes'        => $var_info['axes'],
		);
	}

	/**
	 * Validate an uploaded temporary file path from $_FILES.
	 *
	 * @param array $file_entry Single $_FILES entry.
	 * @return array{binary:string, meta:array, original_name:string}|WP_Error
	 */
	public static function validate_uploaded_file( array $file_entry ) {
		if ( ! empty( $file_entry['error'] ) && UPLOAD_ERR_OK !== (int) $file_entry['error'] ) {
			return new WP_Error( 'khattat_upload_error', __( 'خطا در بارگذاری فایل فونت.', 'khattat' ) );
		}

		if ( empty( $file_entry['tmp_name'] ) || ! is_readable( $file_entry['tmp_name'] ) ) {
			return new WP_Error( 'khattat_upload_missing', __( 'فایل موقت بارگذاری‌شده یافت نشد.', 'khattat' ) );
		}

		$original_name = isset( $file_entry['name'] ) ? sanitize_file_name( $file_entry['name'] ) : '';
		$ext           = strtolower( pathinfo( $original_name, PATHINFO_EXTENSION ) );

		$supported = self::get_supported_formats();
		if ( ! isset( $supported[ $ext ] ) ) {
			return new WP_Error( 'khattat_invalid_extension', __( 'فرمت فایل مجاز نیست. لطفاً فایل WOFF2، WOFF یا TTF انتخاب کنید.', 'khattat' ) );
		}

		if ( isset( $file_entry['size'] ) && (int) $file_entry['size'] > self::MAX_FILE_SIZE ) {
			return new WP_Error( 'khattat_upload_too_large', __( 'حجم فایل بیش از سقف ۱۵ مگابایت است.', 'khattat' ) );
		}

		// Verify MIME via finfo if available.
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$detected_mime = (string) finfo_file( $finfo, $file_entry['tmp_name'] );
				finfo_close( $finfo );
				// Block text/html, text/x-php, image/*, etc.
				if ( '' !== $detected_mime && preg_match( '#^(text/|image/|audio/|video/|application/x-httpd-php|application/x-php)#i', $detected_mime ) ) {
					return new WP_Error( 'khattat_disallowed_mime', __( 'نوع MIME فایل معتبر نیست.', 'khattat' ) );
				}
			}
		}

		$binary = @file_get_contents( $file_entry['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $binary ) {
			return new WP_Error( 'khattat_read_failed', __( 'خواندن فایل بارگذاری‌شده با خطا مواجه شد.', 'khattat' ) );
		}

		$meta = self::validate_binary( $binary, $ext );
		if ( is_wp_error( $meta ) ) {
			return $meta;
		}

		return array(
			'binary'        => $binary,
			'meta'          => $meta,
			'original_name' => $original_name,
		);
	}
}
