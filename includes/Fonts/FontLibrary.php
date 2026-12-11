<?php
/**
 * Central Font Library Manager.
 *
 * Groups multiple weights & styles under unified Font Families, supports filtering,
 * metadata editing, usage tracking across all Khattat settings, and Smart Deletion.
 *
 * @package AandsDev\Khattat\Fonts
 */

namespace AandsDev\Khattat\Fonts;

use AandsDev\Khattat\Core\Activator;
use AandsDev\Khattat\Core\Settings;
use AandsDev\Khattat\Typography\ElementsRegistry;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FontLibrary {

	/**
	 * Query families with their grouped variants and optional filters.
	 *
	 * @param array $filters Optional filters: source, search, weight, style, format.
	 * @return array
	 */
	public static function get_families( array $filters = array() ) {
		global $wpdb;

		$families_table = $wpdb->prefix . 'khattat_families';
		$variants_table = $wpdb->prefix . 'khattat_variants';

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['source'] ) && in_array( $filters['source'], array( 'google', 'upload', 'extracted' ), true ) ) {
			$where[]  = 'f.source = %s';
			$params[] = $filters['source'];
		}

		if ( ! empty( $filters['search'] ) ) {
			$where[]  = 'f.family_name LIKE %s';
			$params[] = '%' . $wpdb->esc_like( sanitize_text_field( $filters['search'] ) ) . '%';
		}

		if ( ! empty( $filters['family'] ) ) {
			$where[]  = 'f.family_name = %s';
			$params[] = sanitize_text_field( $filters['family'] );
		}

		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT f.* FROM {$families_table} f WHERE {$where_sql} ORDER BY f.family_name ASC";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$families = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$families = $wpdb->get_results( $sql, ARRAY_A );
		}

		if ( empty( $families ) ) {
			return array();
		}

		$family_ids   = array_map( 'intval', wp_list_pluck( $families, 'id' ) );
		$placeholders = implode( ',', array_fill( 0, count( $family_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$variants_sql = $wpdb->prepare( "SELECT * FROM {$variants_table} WHERE family_id IN ({$placeholders}) ORDER BY font_weight ASC, font_style ASC", $family_ids );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$all_variants = $wpdb->get_results( $variants_sql, ARRAY_A );

		$variants_by_family = array();
		foreach ( $all_variants as $v ) {
			$fid               = (int) $v['family_id'];
			$v['id']           = (int) $v['id'];
			$v['family_id']    = $fid;
			$v['file_size']    = (int) $v['file_size'];
			$v['is_variable']  = (bool) $v['is_variable'];
			$v['preload']      = (bool) $v['preload'];
			$v['axes']         = ! empty( $v['axes_json'] ) ? ( json_decode( $v['axes_json'], true ) ?: array() ) : array();
			unset( $v['axes_json'] );
			$variants_by_family[ $fid ][] = $v;
		}

		$usage_map     = self::get_all_usage_locations();
		$filter_weight = isset( $filters['weight'] ) && '' !== $filters['weight'] ? sanitize_text_field( $filters['weight'] ) : '';
		$filter_style  = isset( $filters['style'] ) && '' !== $filters['style'] ? sanitize_key( $filters['style'] ) : '';
		$filter_format = isset( $filters['format'] ) && '' !== $filters['format'] ? sanitize_key( $filters['format'] ) : '';

		$results = array();
		foreach ( $families as $fam ) {
			$fid      = (int) $fam['id'];
			$variants = isset( $variants_by_family[ $fid ] ) ? $variants_by_family[ $fid ] : array();

			// Apply variant-level filters while preserving grouped family model.
			if ( '' !== $filter_weight || '' !== $filter_style || '' !== $filter_format ) {
				$matched_variants = array_filter(
					$variants,
					static function ( $v ) use ( $filter_weight, $filter_style, $filter_format ) {
						if ( '' !== $filter_weight && (string) $v['font_weight'] !== $filter_weight ) {
							return false;
						}
						if ( '' !== $filter_style && $v['font_style'] !== $filter_style ) {
							return false;
						}
						if ( '' !== $filter_format && $v['font_format'] !== $filter_format ) {
							return false;
						}
						return true;
					}
				);
				if ( empty( $matched_variants ) ) {
					continue;
				}
			}

			$name_lower = strtolower( $fam['family_name'] );
			$usages     = isset( $usage_map[ $name_lower ] ) ? $usage_map[ $name_lower ] : array();

			$results[] = array(
				'id'             => $fid,
				'family_name'    => $fam['family_name'],
				'slug'           => $fam['slug'],
				'source'         => $fam['source'],
				'hosting_mode'   => $fam['hosting_mode'],
				'fallback_stack' => $fam['fallback_stack'],
				'is_variable'    => (bool) $fam['is_variable'],
				'axes'           => ! empty( $fam['axes_json'] ) ? ( json_decode( $fam['axes_json'], true ) ?: array() ) : array(),
				'remote_css_url' => (string) $fam['remote_css_url'],
				'notes'          => (string) $fam['notes'],
				'variants'       => $variants,
				'usage_count'    => count( $usages ),
				'usages'         => $usages,
				'created_at'     => $fam['created_at'],
			);
		}

		return $results;
	}

	/**
	 * Retrieve a single family by ID with all variants and usage locations.
	 *
	 * @param int $family_id Family ID.
	 * @return array|null
	 */
	public static function get_family( $family_id ) {
		global $wpdb;
		$families_table = $wpdb->prefix . 'khattat_families';
		$row            = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$families_table} WHERE id = %d", (int) $family_id ),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		$list = self::get_families( array( 'family' => $row['family_name'] ) );
		foreach ( $list as $item ) {
			if ( (int) $item['id'] === (int) $family_id ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Find or create a Font Family entry so variants are ALWAYS grouped under one family!
	 * Never creates separate duplicate family rows for individual weights.
	 *
	 * @param array $data Family fields: family_name, source, hosting_mode, fallback_stack, is_variable, axes, remote_css_url, notes.
	 * @return int|WP_Error Family ID.
	 */
	public static function find_or_create_family( array $data ) {
		global $wpdb;

		$family_name = self::sanitize_family_name( $data['family_name'] ?? '' );
		if ( '' === $family_name ) {
			return new WP_Error( 'khattat_empty_family', __( 'نام خانواده فونت نمی‌تواند خالی باشد.', 'khattat' ) );
		}

		$slug           = sanitize_title( $family_name );
		if ( '' === $slug ) {
			$slug = 'font-' . substr( md5( $family_name ), 0, 10 );
		}

		$families_table = $wpdb->prefix . 'khattat_families';

		// Match existing family case-insensitively by family_name or slug.
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$families_table} WHERE LOWER(family_name) = LOWER(%s) OR slug = %s LIMIT 1",
				$family_name,
				$slug
			),
			ARRAY_A
		);

		$source         = in_array( $data['source'] ?? '', array( 'google', 'upload', 'extracted' ), true ) ? $data['source'] : 'upload';
		$hosting_mode   = in_array( $data['hosting_mode'] ?? '', array( 'local', 'remote' ), true ) ? $data['hosting_mode'] : 'local';
		$fallback_stack = self::sanitize_fallback_stack( $data['fallback_stack'] ?? 'sans-serif' );
		$is_variable    = ! empty( $data['is_variable'] ) ? 1 : 0;
		$axes           = isset( $data['axes'] ) && is_array( $data['axes'] ) ? $data['axes'] : array();
		$remote_css_url = ! empty( $data['remote_css_url'] ) ? esc_url_raw( $data['remote_css_url'] ) : '';
		$notes          = isset( $data['notes'] ) ? sanitize_text_field( $data['notes'] ) : '';
		$now            = current_time( 'mysql' );

		if ( $existing ) {
			$existing_axes = ! empty( $existing['axes_json'] ) ? ( json_decode( $existing['axes_json'], true ) ?: array() ) : array();
			$merged_axes   = array_merge( $existing_axes, $axes );
			$merged_var    = ( (int) $existing['is_variable'] || $is_variable ) ? 1 : 0;

			$update_fields = array(
				'is_variable' => $merged_var,
				'axes_json'   => wp_json_encode( $merged_axes ),
				'updated_at'  => $now,
			);
			if ( '' !== $remote_css_url ) {
				$update_fields['remote_css_url'] = $remote_css_url;
				$update_fields['hosting_mode']   = $hosting_mode;
			}

			$wpdb->update(
				$families_table,
				$update_fields,
				array( 'id' => (int) $existing['id'] )
			);

			return (int) $existing['id'];
		}

		$inserted = $wpdb->insert(
			$families_table,
			array(
				'family_name'    => $family_name,
				'slug'           => $slug,
				'source'         => $source,
				'hosting_mode'   => $hosting_mode,
				'fallback_stack' => $fallback_stack,
				'is_variable'    => $is_variable,
				'axes_json'      => wp_json_encode( $axes ),
				'remote_css_url' => $remote_css_url,
				'notes'          => $notes,
				'created_at'     => $now,
				'updated_at'     => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'khattat_db_insert_family', __( 'خطا در ثبت خانواده فونت در پایگاه داده.', 'khattat' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Add or replace a specific weight/style/format/subset variant under a family.
	 *
	 * @param int   $family_id Family ID.
	 * @param array $variant   Variant attributes.
	 * @return int|WP_Error Variant ID.
	 */
	public static function upsert_variant( $family_id, array $variant ) {
		global $wpdb;

		$variants_table = $wpdb->prefix . 'khattat_variants';
		$weight         = self::sanitize_weight_value( $variant['font_weight'] ?? '400' );
		$style          = in_array( $variant['font_style'] ?? 'normal', array( 'normal', 'italic', 'oblique' ), true ) ? $variant['font_style'] : 'normal';
		$format         = in_array( $variant['font_format'] ?? 'woff2', array( 'woff2', 'woff', 'ttf', 'css2' ), true ) ? $variant['font_format'] : 'woff2';
		$hosting_mode   = in_array( $variant['hosting_mode'] ?? 'local', array( 'local', 'remote' ), true ) ? $variant['hosting_mode'] : 'local';
		$file_path      = isset( $variant['file_path'] ) ? wp_normalize_path( (string) $variant['file_path'] ) : '';
		$file_url       = esc_url_raw( (string) ( $variant['file_url'] ?? '' ) );
		$source_url     = ! empty( $variant['source_url'] ) ? esc_url_raw( (string) $variant['source_url'] ) : '';
		$unicode_range  = isset( $variant['unicode_range'] ) ? preg_replace( '/[^a-fA-F0-9U+\-,\s\?]/', '', (string) $variant['unicode_range'] ) : '';
		$file_size      = isset( $variant['file_size'] ) ? max( 0, (int) $variant['file_size'] ) : 0;
		$is_variable    = ! empty( $variant['is_variable'] ) ? 1 : 0;
		$axes_json      = wp_json_encode( isset( $variant['axes'] ) && is_array( $variant['axes'] ) ? $variant['axes'] : array() );
		$preload        = ! empty( $variant['preload'] ) ? 1 : 0;

		if ( '' === $file_url ) {
			return new WP_Error( 'khattat_empty_variant_url', __( 'آدرس فایل فونت نامعتبر است.', 'khattat' ) );
		}

		// Check if identical variant (family + weight + style + format + unicode_range) already exists.
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$variants_table} WHERE family_id = %d AND font_weight = %s AND font_style = %s AND font_format = %s AND COALESCE(unicode_range, '') = %s LIMIT 1",
				(int) $family_id,
				$weight,
				$style,
				$format,
				$unicode_range
			),
			ARRAY_A
		);

		if ( $existing ) {
			// Clean up superseded Khattat-owned local file if path changed.
			if ( ! empty( $existing['file_path'] ) && $existing['file_path'] !== $file_path ) {
				self::safe_delete_owned_file( $existing['file_path'] );
			}

			$wpdb->update(
				$variants_table,
				array(
					'hosting_mode'  => $hosting_mode,
					'file_path'     => $file_path,
					'file_url'      => $file_url,
					'source_url'    => $source_url,
					'file_size'     => $file_size,
					'is_variable'   => $is_variable,
					'axes_json'     => $axes_json,
					'preload'       => $preload,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d' ),
				array( '%d' )
			);

			return (int) $existing['id'];
		}

		$inserted = $wpdb->insert(
			$variants_table,
			array(
				'family_id'     => (int) $family_id,
				'font_weight'   => $weight,
				'font_style'    => $style,
				'font_format'   => $format,
				'hosting_mode'  => $hosting_mode,
				'file_path'     => $file_path,
				'file_url'      => $file_url,
				'source_url'    => $source_url,
				'unicode_range' => $unicode_range,
				'file_size'     => $file_size,
				'is_variable'   => $is_variable,
				'axes_json'     => $axes_json,
				'preload'       => $preload,
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'khattat_db_insert_variant', __( 'خطا در ذخیره وزن فونت در پایگاه داده.', 'khattat' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update editable family metadata (name, fallback stack, notes, variant preload flags).
	 * Also updates references in active Khattat settings if family name is renamed!
	 *
	 * @param int   $family_id Family ID.
	 * @param array $payload   Updated fields.
	 * @return array|WP_Error Updated family record.
	 */
	public static function update_family( $family_id, array $payload ) {
		global $wpdb;

		$current = self::get_family( $family_id );
		if ( ! $current ) {
			return new WP_Error( 'khattat_not_found', __( 'فونت موردنظر یافت نشد.', 'khattat' ) );
		}

		$families_table = $wpdb->prefix . 'khattat_families';
		$variants_table = $wpdb->prefix . 'khattat_variants';

		$new_name = isset( $payload['family_name'] ) ? self::sanitize_family_name( $payload['family_name'] ) : $current['family_name'];
		if ( '' === $new_name ) {
			return new WP_Error( 'khattat_empty_family', __( 'نام خانواده فونت نمی‌تواند خالی باشد.', 'khattat' ) );
		}

		$fallback = isset( $payload['fallback_stack'] ) ? self::sanitize_fallback_stack( $payload['fallback_stack'] ) : $current['fallback_stack'];
		$notes    = isset( $payload['notes'] ) ? sanitize_text_field( $payload['notes'] ) : $current['notes'];

		$update_data = array(
			'family_name'    => $new_name,
			'fallback_stack' => $fallback,
			'notes'          => $notes,
			'updated_at'     => current_time( 'mysql' ),
		);

		if ( isset( $payload['axes'] ) && is_array( $payload['axes'] ) ) {
			$update_data['axes_json'] = wp_json_encode( $payload['axes'] );
		}
		if ( isset( $payload['is_variable'] ) ) {
			$update_data['is_variable'] = ! empty( $payload['is_variable'] ) ? 1 : 0;
		}

		$wpdb->update(
			$families_table,
			$update_data,
			array( 'id' => (int) $family_id )
		);

		// Update variant preload flags or weights/styles if passed.
		if ( ! empty( $payload['variants'] ) && is_array( $payload['variants'] ) ) {
			foreach ( $payload['variants'] as $v_edit ) {
				if ( empty( $v_edit['id'] ) ) {
					continue;
				}
				$v_fields = array();
				if ( isset( $v_edit['preload'] ) ) {
					$v_fields['preload'] = ! empty( $v_edit['preload'] ) ? 1 : 0;
				}
				if ( isset( $v_edit['font_weight'] ) ) {
					$v_fields['font_weight'] = self::sanitize_weight_value( $v_edit['font_weight'] );
				}
				if ( isset( $v_edit['font_style'] ) && in_array( $v_edit['font_style'], array( 'normal', 'italic', 'oblique' ), true ) ) {
					$v_fields['font_style'] = $v_edit['font_style'];
				}
				if ( ! empty( $v_fields ) ) {
					$wpdb->update(
						$variants_table,
						$v_fields,
						array(
							'id'        => (int) $v_edit['id'],
							'family_id' => (int) $family_id,
						)
					);
				}
			}
		}

		// Keep settings references synchronized if family was renamed.
		if ( strtolower( $current['family_name'] ) !== strtolower( $new_name ) ) {
			self::rename_family_in_settings( $current['family_name'], $new_name );
		}

		return self::get_family( $family_id );
	}

	/**
	 * Delete a single variant from a family. If it was the last variant, deletes the family too.
	 *
	 * @param int $variant_id Variant ID.
	 * @return array{deleted:bool, family_deleted:bool}|WP_Error
	 */
	public static function delete_variant( $variant_id ) {
		global $wpdb;
		$variants_table = $wpdb->prefix . 'khattat_variants';
		$families_table = $wpdb->prefix . 'khattat_families';

		$variant = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$variants_table} WHERE id = %d", (int) $variant_id ),
			ARRAY_A
		);

		if ( ! $variant ) {
			return new WP_Error( 'khattat_variant_not_found', __( 'وزن موردنظر یافت نشد.', 'khattat' ) );
		}

		if ( ! empty( $variant['file_path'] ) ) {
			self::safe_delete_owned_file( $variant['file_path'] );
		}

		$wpdb->delete( $variants_table, array( 'id' => (int) $variant_id ), array( '%d' ) );

		$remaining = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$variants_table} WHERE family_id = %d", (int) $variant['family_id'] )
		);

		$family_deleted = false;
		if ( 0 === $remaining ) {
			$wpdb->delete( $families_table, array( 'id' => (int) $variant['family_id'] ), array( '%d' ) );
			$family_deleted = true;
		}

		return array(
			'deleted'        => true,
			'family_deleted' => $family_deleted,
		);
	}

	/**
	 * Smart Font Deletion:
	 * 1. Inspects all usage locations in Khattat settings.
	 * 2. Blocks deletion and returns exact usage warning unless $force_confirmed is true.
	 * 3. Once confirmed, deletes ONLY Khattat-owned local files inside wp-content/uploads/khattat/fonts/
	 *    and removes DB records (+ optionally clears stale references if requested).
	 *
	 * @param int  $family_id        Family ID.
	 * @param bool $force_confirmed  Whether user confirmed final deletion despite active usage.
	 * @param bool $clean_references Whether to clear references in settings upon confirmed delete.
	 * @return array|WP_Error
	 */
	public static function smart_delete_family( $family_id, $force_confirmed = false, $clean_references = true ) {
		global $wpdb;

		$family = self::get_family( $family_id );
		if ( ! $family ) {
			return new WP_Error( 'khattat_not_found', __( 'فونت موردنظر در کتابخانه یافت نشد.', 'khattat' ) );
		}

		$usages = $family['usages'];
		if ( ! empty( $usages ) && ! $force_confirmed ) {
			return array(
				'requires_confirmation' => true,
				'deleted'               => false,
				'family_name'           => $family['family_name'],
				'usage_count'           => count( $usages ),
				'usages'                => $usages,
				'message'               => sprintf(
					/* translators: 1: font family name, 2: usage count */
					__( 'فونت «%1$s» هم‌اکنون در %2$d بخش از تنظیمات خطاط استفاده شده است. آیا از حذف نهایی آن اطمینان دارید؟', 'khattat' ),
					$family['family_name'],
					count( $usages )
				),
			);
		}

		// Delete ONLY local files strictly owned by Khattat inside uploads/khattat/fonts/.
		$deleted_files = 0;
		foreach ( $family['variants'] as $variant ) {
			if ( 'local' === $variant['hosting_mode'] && ! empty( $variant['file_path'] ) ) {
				if ( self::safe_delete_owned_file( $variant['file_path'] ) ) {
					$deleted_files++;
				}
			}
		}

		$variants_table = $wpdb->prefix . 'khattat_variants';
		$families_table = $wpdb->prefix . 'khattat_families';

		$wpdb->delete( $variants_table, array( 'family_id' => (int) $family_id ), array( '%d' ) );
		$wpdb->delete( $families_table, array( 'id' => (int) $family_id ), array( '%d' ) );

		if ( ! empty( $usages ) && $clean_references ) {
			self::rename_family_in_settings( $family['family_name'], '' );
		}

		return array(
			'requires_confirmation' => false,
			'deleted'               => true,
			'deleted_files_count'   => $deleted_files,
			'family_name'           => $family['family_name'],
		);
	}

	/**
	 * Safely delete a file ONLY if it physically resides inside wp-content/uploads/khattat/fonts/.
	 * Never touches external, theme, core, or non-Khattat files.
	 *
	 * @param string $file_path Candidate absolute path.
	 * @return bool True if deleted.
	 */
	public static function safe_delete_owned_file( $file_path ) {
		$file_path = wp_normalize_path( trim( (string) $file_path ) );
		if ( '' === $file_path || ! file_exists( $file_path ) || is_link( $file_path ) || is_dir( $file_path ) ) {
			return false;
		}

		$dirs = Activator::ensure_upload_directories();
		if ( ! is_array( $dirs ) || empty( $dirs['basedir'] ) ) {
			return false;
		}

		$allowed_root = realpath( $dirs['basedir'] . '/fonts' );
		$real_target  = realpath( $file_path );

		if ( false === $allowed_root || false === $real_target ) {
			return false;
		}

		$allowed_prefix = trailingslashit( wp_normalize_path( $allowed_root ) );
		$normalized_tgt = wp_normalize_path( $real_target );

		if ( strpos( $normalized_tgt, $allowed_prefix ) !== 0 ) {
			return false;
		}

		$ext = strtolower( pathinfo( $normalized_tgt, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'woff2', 'woff', 'ttf' ), true ) ) {
			return false;
		}

		wp_delete_file( $normalized_tgt );
		return ! file_exists( $normalized_tgt );
	}

	/**
	 * Scan all Khattat settings (General Typography, WooCommerce, Builders, Custom Selectors)
	 * and return exact human-readable usage locations indexed by lowercase font_family name.
	 *
	 * @param array|null $settings Optional settings tree (defaults to active saved settings).
	 * @return array<string, array<int, array{section:string, element:string, device:string}>>
	 */
	public static function get_all_usage_locations( $settings = null ) {
		if ( ! is_array( $settings ) ) {
			$settings = Settings::get_all();
		}

		$usage_map      = array();
		$registry       = ElementsRegistry::get_all_groups();
		$section_labels = array(
			'general'     => __( 'تایپوگرافی عمومی', 'khattat' ),
			'woocommerce' => __( 'ووکامرس (WooCommerce)', 'khattat' ),
			'builders'    => __( 'المنتور و گوتنبرگ', 'khattat' ),
		);
		$device_labels  = array(
			'default' => __( 'پیش‌فرض (همه دستگاه‌ها)', 'khattat' ),
			'desktop' => __( 'دسکتاپ', 'khattat' ),
			'tablet'  => __( 'تبلت', 'khattat' ),
			'mobile'  => __( 'موبایل', 'khattat' ),
		);

		foreach ( array( 'general', 'woocommerce', 'builders' ) as $group ) {
			$group_rules = $settings['typography'][ $group ] ?? array();
			if ( ! is_array( $group_rules ) ) {
				continue;
			}
			foreach ( $group_rules as $el_key => $devices ) {
				if ( ! is_array( $devices ) ) {
					continue;
				}
				$el_label = isset( $registry[ $group ]['elements'][ $el_key ]['label'] )
					? $registry[ $group ]['elements'][ $el_key ]['label']
					: $el_key;

				foreach ( $devices as $tier => $props ) {
					if ( ! empty( $props['font_family'] ) ) {
						$fam_key                 = strtolower( trim( $props['font_family'] ) );
						$usage_map[ $fam_key ][] = array(
							'section' => $section_labels[ $group ],
							'element' => $el_label,
							'device'  => $device_labels[ $tier ] ?? $tier,
						);
					}
				}
			}
		}

		// Custom Selectors.
		if ( ! empty( $settings['custom_selectors'] ) && is_array( $settings['custom_selectors'] ) ) {
			foreach ( $settings['custom_selectors'] as $item ) {
				if ( empty( $item['typography'] ) || ! is_array( $item['typography'] ) ) {
					continue;
				}
				$sel_title = ! empty( $item['label'] ) ? $item['label'] . ' (' . ( $item['selector'] ?? '' ) . ')' : ( $item['selector'] ?? '' );
				foreach ( $item['typography'] as $tier => $props ) {
					if ( ! empty( $props['font_family'] ) ) {
						$fam_key                 = strtolower( trim( $props['font_family'] ) );
						$usage_map[ $fam_key ][] = array(
							'section' => __( 'سلکتورهای سفارشی CSS', 'khattat' ),
							'element' => $sel_title,
							'device'  => $device_labels[ $tier ] ?? $tier,
						);
					}
				}
			}
		}

		return $usage_map;
	}

	/**
	 * Rename or clear references to a font family across saved settings.
	 *
	 * @param string $old_name Old family name.
	 * @param string $new_name New family name (or empty string to unset).
	 * @return void
	 */
	private static function rename_family_in_settings( $old_name, $new_name ) {
		$settings = Settings::get_all();
		$changed  = false;
		$target   = strtolower( trim( $old_name ) );

		foreach ( array( 'general', 'woocommerce', 'builders' ) as $group ) {
			if ( empty( $settings['typography'][ $group ] ) || ! is_array( $settings['typography'][ $group ] ) ) {
				continue;
			}
			foreach ( $settings['typography'][ $group ] as $el_key => &$devices ) {
				foreach ( $devices as $tier => &$props ) {
					if ( isset( $props['font_family'] ) && strtolower( trim( $props['font_family'] ) ) === $target ) {
						if ( '' === $new_name ) {
							unset( $props['font_family'] );
						} else {
							$props['font_family'] = $new_name;
						}
						$changed = true;
					}
				}
			}
		}

		if ( ! empty( $settings['custom_selectors'] ) && is_array( $settings['custom_selectors'] ) ) {
			foreach ( $settings['custom_selectors'] as &$rule ) {
				if ( empty( $rule['typography'] ) || ! is_array( $rule['typography'] ) ) {
					continue;
				}
				foreach ( $rule['typography'] as $tier => &$props ) {
					if ( isset( $props['font_family'] ) && strtolower( trim( $props['font_family'] ) ) === $target ) {
						if ( '' === $new_name ) {
							unset( $props['font_family'] );
						} else {
							$props['font_family'] = $new_name;
						}
						$changed = true;
					}
				}
			}
		}

		if ( $changed ) {
			Settings::update( $settings );
		}
	}

	/**
	 * Sanitize font family display name safely.
	 *
	 * @param string $name Raw family name.
	 * @return string
	 */
	public static function sanitize_family_name( $name ) {
		$name = wp_strip_all_tags( (string) $name );
		$name = trim( $name, " \t\n\r\0\x0B\"'" );
		$name = preg_replace( '/[^a-zA-Z0-9\p{Arabic}\s\-_]/u', '', $name );
		$name = preg_replace( '/\s+/', ' ', (string) $name );
		return substr( trim( (string) $name ), 0, 120 );
	}

	/**
	 * Sanitize CSS fallback stack.
	 *
	 * @param string $stack Fallback stack.
	 * @return string
	 */
	public static function sanitize_fallback_stack( $stack ) {
		$allowed = array(
			'sans-serif',
			'serif',
			'monospace',
			'system-ui, -apple-system, sans-serif',
			'Tahoma, Arial, sans-serif',
		);
		$stack   = trim( (string) $stack );
		return in_array( $stack, $allowed, true ) ? $stack : 'sans-serif';
	}

	/**
	 * Sanitize font weight value (supports 100..900 or variable range '100 900').
	 *
	 * @param string $weight Raw weight.
	 * @return string
	 */
	public static function sanitize_weight_value( $weight ) {
		$weight = strtolower( trim( (string) $weight ) );
		if ( 'normal' === $weight ) {
			return '400';
		}
		if ( 'bold' === $weight ) {
			return '700';
		}
		if ( preg_match( '/^(\d{2,4})\s+(\d{2,4})$/', $weight, $m ) ) {
			$min = max( 1, min( 1000, (int) $m[1] ) );
			$max = max( $min, min( 1000, (int) $m[2] ) );
			return $min . ' ' . $max;
		}
		if ( preg_match( '/^\d{2,4}$/', $weight ) ) {
			return (string) max( 1, min( 1000, (int) $weight ) );
		}
		return '400';
	}
}
