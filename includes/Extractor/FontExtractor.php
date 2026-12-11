<?php
/**
 * Smart External Font Extractor (Page URL & CSS URL Modes) with Anti-SSRF,
 * Defined vs Used Fonts DOM Separation, Accessibility Probing, and Safe Import.
 *
 * @package AandsDev\Khattat\Extractor
 */

namespace AandsDev\Khattat\Extractor;

use AandsDev\Khattat\Core\Activator;
use AandsDev\Khattat\Fonts\FontLibrary;
use AandsDev\Khattat\Fonts\VariableFontInspector;
use AandsDev\Khattat\Security\FontValidator;
use AandsDev\Khattat\Security\UrlGuard;
use DOMDocument;
use DOMXPath;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FontExtractor {

	const MAX_CSS_RESOURCES = 15;
	const MAX_IMPORT_DEPTH  = 2;
	const MAX_FONT_PROBES   = 25;

	/**
	 * Analyze a Page URL or CSS URL to extract Defined Fonts and Used Fonts.
	 * Never downloads or saves any font files to disk automatically.
	 *
	 * @param string $url  Target URL.
	 * @param string $mode 'page_url' or 'css_url'.
	 * @return array|WP_Error Structured analysis report.
	 */
	public static function analyze( $url, $mode = 'page_url' ) {
		$mode      = in_array( $mode, array( 'page_url', 'css_url' ), true ) ? $mode : 'page_url';
		$validated = UrlGuard::validate_and_resolve( $url );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		$response = UrlGuard::safe_get(
			$validated['url'],
			array(
				'max_bytes' => UrlGuard::MAX_TEXT_BYTES,
				'timeout'   => 12,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( (int) $response['status'] < 200 || (int) $response['status'] >= 400 ) {
			return new WP_Error(
				'khattat_extractor_http_status',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'صفحه یا فایل هدف کد وضعیت HTTP %d برگرداند و قابل بررسی نیست.', 'khattat' ),
					(int) $response['status']
				)
			);
		}

		$final_url         = $response['final_url'];
		$css_sources       = array(); // list of ['css' => string, 'base_url' => string, 'label' => string]
		$visited_css_urls  = array();
		$skipped_resources = array();
		$limitations       = array();
		$dom               = null;
		$xpath             = null;

		if ( 'css_url' === $mode ) {
			self::collect_css_with_imports(
				$response['body'],
				$final_url,
				$final_url,
				0,
				$css_sources,
				$visited_css_urls,
				$skipped_resources
			);

			$limitations[] = __( 'در حالت CSS URL فقط فایل استایل بررسی می‌شود؛ به دلیل نبود DOM صفحه HTML، تمام فونت‌های @font-face در گروه Defined Fonts قرار می‌گیرند و ارجاعات سلکتورهای CSS به عنوان راهنما نمایش داده می‌شوند.', 'khattat' );
		} else {
			// Page URL Mode: Parse HTML DOM, extract external stylesheets, inline <style>, and @import chains.
			$dom = new DOMDocument();
			libxml_use_internal_errors( true );
			$html_payload = '<?xml encoding="UTF-8">' . $response['body'];
			@$dom->loadHTML( $html_payload, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			libxml_clear_errors();

			$xpath    = new DOMXPath( $dom );
			$doc_base = $final_url;

			// Respect <base href="..."> if present.
			$base_nodes = $xpath->query( '//head/base[@href]' );
			if ( $base_nodes && $base_nodes->length > 0 ) {
				$href_attr = trim( (string) $base_nodes->item( 0 )->getAttribute( 'href' ) );
				$resolved  = UrlGuard::resolve_relative_url( $href_attr, $final_url );
				if ( '' !== $resolved ) {
					$doc_base = $resolved;
				}
			}

			// 1. Collect external <link rel="stylesheet"> and <link as="style">.
			$link_nodes = $xpath->query( '//link[@href]' );
			if ( $link_nodes ) {
				foreach ( $link_nodes as $link_el ) {
					$rel  = strtolower( (string) $link_el->getAttribute( 'rel' ) );
					$as   = strtolower( (string) $link_el->getAttribute( 'as' ) );
					$href = trim( (string) $link_el->getAttribute( 'href' ) );

					$is_stylesheet = ( strpos( $rel, 'stylesheet' ) !== false ) || ( strpos( $rel, 'preload' ) !== false && 'style' === $as );
					if ( ! $is_stylesheet || '' === $href ) {
						continue;
					}

					$css_url = UrlGuard::resolve_relative_url( $href, $doc_base );
					if ( '' === $css_url ) {
						continue;
					}

					self::fetch_and_collect_stylesheet(
						$css_url,
						0,
						$css_sources,
						$visited_css_urls,
						$skipped_resources
					);
				}
			}

			// 2. Collect inline <style> tags.
			$style_nodes = $xpath->query( '//style' );
			if ( $style_nodes ) {
				$idx = 1;
				foreach ( $style_nodes as $style_el ) {
					$inline_css = trim( (string) $style_el->textContent );
					if ( '' !== $inline_css ) {
						self::collect_css_with_imports(
							$inline_css,
							$doc_base,
							$final_url . '#inline-style-' . $idx,
							0,
							$css_sources,
							$visited_css_urls,
							$skipped_resources
						);
						$idx++;
					}
				}
			}

			$limitations[] = __( 'تحلیل صفحه بر پایه DOM ایستای HTML و تطبیق سلکتورهای CSS انجام شده است؛ عناصری که صرفاً پس از اجرای JavaScript پویا یا درون Shadow DOM ساخته شوند ممکن است در بخش Used Fonts شواهد ایستایی نداشته باشند.', 'khattat' );
		}

		if ( ! empty( $skipped_resources ) ) {
			$limitations[] = sprintf(
				/* translators: %d: skipped resource count */
				__( '%d منبع استایل خارجی به دلیل محدودیت امنیتی، سقف تعداد درخواست یا عدم دسترسی سرور مقصد بررسی نشدند.', 'khattat' ),
				count( $skipped_resources )
			);
		}

		// Step A: Parse all @font-face definitions across collected CSS sources.
		$defined_items = array();
		$custom_props  = array(); // CSS variables --var-name => raw value.
		$style_rules   = array(); // ['selector' => string, 'declarations' => string, 'source' => string].

		foreach ( $css_sources as $src ) {
			$clean_css = self::strip_css_comments( $src['css'] );

			// Collect CSS custom properties (--font-*: ...).
			if ( preg_match_all( '/(--[a-zA-Z0-9\-_]+)\s*:\s*([^;\}]+)[;\}]/', $clean_css, $var_matches, PREG_SET_ORDER ) ) {
				foreach ( $var_matches as $vm ) {
					$custom_props[ trim( $vm[1] ) ] = trim( $vm[2] );
				}
			}

			// Extract @font-face declarations.
			$faces = self::parse_font_faces( $clean_css, $src['base_url'], $src['label'] );
			foreach ( $faces as $face ) {
				$dedupe_key                   = strtolower( $face['family_name'] . '|' . $face['font_weight'] . '|' . $face['font_style'] . '|' . $face['font_url'] );
				$defined_items[ $dedupe_key ] = $face;
			}

			// Extract regular CSS selector blocks containing font-family or font shorthand.
			$rules = self::extract_font_selector_rules( $clean_css, $src['label'] );
			foreach ( $rules as $r ) {
				$style_rules[] = $r;
			}
		}

		$defined_list = array_values( $defined_items );

		// Step B: Probe accessibility of discovered font file URLs (within probe cap).
		$probe_cache = array();
		$probed_cnt  = 0;
		foreach ( $defined_list as &$font_item ) {
			$f_url = $font_item['font_url'];
			if ( ! isset( $probe_cache[ $f_url ] ) ) {
				if ( $probed_cnt < self::MAX_FONT_PROBES ) {
					$probe_cache[ $f_url ] = self::probe_font_url_accessibility( $f_url );
					$probed_cnt++;
				} else {
					$probe_cache[ $f_url ] = array(
						'accessible'  => true,
						'status_code' => 0,
						'status_text' => __( 'بررسی نشده (سقف درخواست)', 'khattat' ),
					);
				}
			}
			$font_item['accessible']    = $probe_cache[ $f_url ]['accessible'];
			$font_item['http_status']   = $probe_cache[ $f_url ]['status_code'];
			$font_item['access_label']  = $probe_cache[ $f_url ]['status_text'];
		}
		unset( $font_item );

		// Step C: Determine Used Fonts via DOM + CSS Selector Matching (Page URL) or CSS Reference Tracking.
		$used_evidence_by_family = array(); // lowercase family => ['family' => string, 'selectors' => [], 'element_count' => int].

		if ( 'page_url' === $mode && $xpath instanceof DOMXPath ) {
			foreach ( $style_rules as $rule ) {
				$referenced_families = self::extract_families_from_declarations( $rule['declarations'], $custom_props );
				if ( empty( $referenced_families ) ) {
					continue;
				}

				$match_res = DomSelectorMatcher::match_selector_list( $xpath, $rule['selector'] );
				if ( ! $match_res['matched'] ) {
					continue;
				}

				foreach ( $referenced_families as $fam_name ) {
					$fkey = strtolower( $fam_name );
					if ( self::is_generic_css_family( $fkey ) ) {
						continue;
					}
					if ( ! isset( $used_evidence_by_family[ $fkey ] ) ) {
						$used_evidence_by_family[ $fkey ] = array(
							'family'        => $fam_name,
							'selectors'     => array(),
							'element_count' => 0,
						);
					}
					$used_evidence_by_family[ $fkey ]['element_count'] += $match_res['count'];
					foreach ( $match_res['matched_selectors'] as $ms ) {
						if ( count( $used_evidence_by_family[ $fkey ]['selectors'] ) < 8 && ! in_array( $ms, $used_evidence_by_family[ $fkey ]['selectors'], true ) ) {
							$used_evidence_by_family[ $fkey ]['selectors'][] = $ms;
						}
					}
				}
			}

			// Also inspect inline style="font-family:..." attributes on DOM nodes.
			$inline_dom_fonts = DomSelectorMatcher::extract_inline_dom_fonts( $xpath );
			foreach ( $inline_dom_fonts as $fkey => $info ) {
				if ( self::is_generic_css_family( $fkey ) ) {
					continue;
				}
				if ( ! isset( $used_evidence_by_family[ $fkey ] ) ) {
					$used_evidence_by_family[ $fkey ] = array(
						'family'        => $info['family'],
						'selectors'     => array(),
						'element_count' => 0,
					);
				}
				$used_evidence_by_family[ $fkey ]['element_count'] += $info['count'];
				foreach ( $info['sample_tags'] as $st ) {
					$used_evidence_by_family[ $fkey ]['selectors'][] = $st;
				}
			}
		}

		// Step D: Partition Defined Fonts vs Used Fonts accurately.
		$used_fonts           = array();
		$defined_unused_fonts = array();
		$all_defined_output   = array();

		foreach ( $defined_list as $item ) {
			$fkey        = strtolower( $item['family_name'] );
			$is_used     = isset( $used_evidence_by_family[ $fkey ] );
			$evidence    = $is_used ? $used_evidence_by_family[ $fkey ] : null;

			$item['is_used']          = $is_used;
			$item['usage_status']     = $is_used
				? __( 'استفاده‌شده در DOM صفحه (تأییدشده)', 'khattat' )
				: ( 'css_url' === $mode
					? __( 'تعریف‌شده در فایل CSS (بدون DOM برای تطبیق)', 'khattat' )
					: __( 'تعریف‌شده در CSS (عدم مشاهده شواهد استفاده در DOM ایستا)', 'khattat' ) );
			$item['matched_selectors'] = $evidence ? $evidence['selectors'] : array();
			$item['matched_elements']  = $evidence ? $evidence['element_count'] : 0;

			$all_defined_output[] = $item;
			if ( $is_used ) {
				$used_fonts[] = $item;
			} else {
				$defined_unused_fonts[] = $item;
			}
		}

		// Also surface System / External Used Families that were used in DOM+CSS without a local @font-face rule!
		$unmatched_used_families = array();
		$defined_family_keys     = array_unique( array_map( 'strtolower', wp_list_pluck( $defined_list, 'family_name' ) ) );
		foreach ( $used_evidence_by_family as $fkey => $ev ) {
			if ( ! in_array( $fkey, $defined_family_keys, true ) ) {
				$unmatched_used_families[] = array(
					'family_name'       => $ev['family'],
					'matched_selectors' => $ev['selectors'],
					'matched_elements'  => $ev['element_count'],
					'note'              => __( 'در استایل عناصر صفحه استفاده شده اما تعریف @font-face مستقیمی در CSSهای قابل دسترس نداشت (فونت سیستمی یا منبع مسدود/پویا).', 'khattat' ),
				);
			}
		}

		return array(
			'mode'                    => $mode,
			'target_url'              => $final_url,
			'inspected_stylesheets'   => count( $css_sources ),
			'defined_fonts'           => $all_defined_output,
			'defined_unused_fonts'    => $defined_unused_fonts,
			'used_fonts'              => $used_fonts,
			'system_or_external_used' => $unmatched_used_families,
			'skipped_resources'       => $skipped_resources,
			'limitations'             => $limitations,
			'summary'                 => array(
				'total_defined'       => count( $all_defined_output ),
				'total_used'          => count( $used_fonts ),
				'total_defined_only'  => count( $defined_unused_fonts ),
				'stylesheets_scanned' => count( $css_sources ),
			),
		);
	}

	/**
	 * Import user-selected extracted fonts into Central Font Library.
	 * Supports per-item or batch hosting choice:
	 * - 'local'  => Download & Host Locally (validates binary signature + saves in uploads/khattat/fonts/extracted/)
	 * - 'remote' => Use Original Source (validates URL + registers remote reference without storing file)
	 *
	 * @param array $items List of selected extracted font objects.
	 * @return array{imported:int, failed:int, errors:string[], families:array}
	 */
	public static function import_selected( array $items ) {
		$dirs = Activator::ensure_upload_directories();
		if ( ! is_array( $dirs ) ) {
			return array(
				'imported' => 0,
				'failed'   => count( $items ),
				'errors'   => array( __( 'پوشه آپلود خطاط قابل دسترسی نیست.', 'khattat' ) ),
				'families' => array(),
			);
		}

		$imported         = 0;
		$failed           = 0;
		$errors           = array();
		$touched_families = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$family_name  = FontLibrary::sanitize_family_name( $item['family_name'] ?? '' );
			$font_url     = isset( $item['font_url'] ) ? trim( (string) $item['font_url'] ) : '';
			$source_url   = isset( $item['source_url'] ) ? trim( (string) $item['source_url'] ) : '';
			$weight       = FontLibrary::sanitize_weight_value( $item['font_weight'] ?? '400' );
			$style        = in_array( $item['font_style'] ?? 'normal', array( 'normal', 'italic', 'oblique' ), true ) ? $item['font_style'] : 'normal';
			$hosting_mode = in_array( $item['hosting_mode'] ?? 'local', array( 'local', 'remote' ), true ) ? $item['hosting_mode'] : 'local';

			if ( '' === $family_name || '' === $font_url ) {
				$failed++;
				$errors[] = __( 'اطلاعات نام خانواده یا آدرس فایل فونت ناقص است.', 'khattat' );
				continue;
			}

			$url_check = UrlGuard::validate_and_resolve( $font_url );
			if ( is_wp_error( $url_check ) ) {
				$failed++;
				$errors[] = $family_name . ': ' . $url_check->get_error_message();
				continue;
			}

			$css_hints = array();
			if ( strpos( $weight, ' ' ) !== false ) {
				$css_hints['weight_range'] = $weight;
			}

			if ( 'remote' === $hosting_mode ) {
				// Use Original Source without saving external file on server.
				$format = strtolower( sanitize_key( $item['font_format'] ?? 'woff2' ) );
				if ( ! in_array( $format, array( 'woff2', 'woff', 'ttf' ), true ) ) {
					$failed++;
					$errors[] = sprintf(
						/* translators: %s: font family */
						__( '%s: فرمت فایل برای استفاده در خطاط پشتیبانی نمی‌شود (فقط WOFF2، WOFF و TTF).', 'khattat' ),
						$family_name
					);
					continue;
				}

				$var_info  = VariableFontInspector::apply_css_hints( ! empty( $item['is_variable'] ), array(), $css_hints );
				$family_id = FontLibrary::find_or_create_family(
					array(
						'family_name'  => $family_name,
						'source'       => 'extracted',
						'hosting_mode' => 'remote',
						'is_variable'  => $var_info['is_variable'],
						'axes'         => $var_info['axes'],
						'notes'        => $source_url,
					)
				);

				if ( is_wp_error( $family_id ) ) {
					$failed++;
					$errors[] = $family_name . ': ' . $family_id->get_error_message();
					continue;
				}

				$v_id = FontLibrary::upsert_variant(
					$family_id,
					array(
						'font_weight'  => $weight,
						'font_style'   => $style,
						'font_format'  => $format,
						'hosting_mode' => 'remote',
						'file_path'    => '',
						'file_url'     => $url_check['url'],
						'source_url'   => $source_url ?: $url_check['url'],
						'file_size'    => 0,
						'is_variable'  => $var_info['is_variable'],
						'axes'         => $var_info['axes'],
					)
				);

				if ( is_wp_error( $v_id ) ) {
					$failed++;
					$errors[] = $family_name . ': ' . $v_id->get_error_message();
					continue;
				}

				$imported++;
				$touched_families[ $family_id ] = true;
				continue;
			}

			// Mode: Download & Host Locally (with strict binary validation!).
			$dl = UrlGuard::safe_get(
				$url_check['url'],
				array(
					'max_bytes' => UrlGuard::MAX_FONT_BYTES,
					'timeout'   => 15,
				)
			);

			if ( is_wp_error( $dl ) || 200 !== (int) $dl['status'] ) {
				$failed++;
				$msg      = is_wp_error( $dl ) ? $dl->get_error_message() : 'HTTP ' . (int) $dl['status'];
				$errors[] = $family_name . ': ' . $msg;
				continue;
			}

			$bin_meta = FontValidator::validate_binary( $dl['body'], null, $css_hints );
			if ( is_wp_error( $bin_meta ) ) {
				$failed++;
				$errors[] = $family_name . ': ' . $bin_meta->get_error_message();
				continue;
			}

			$filename   = UrlGuard::sanitize_storage_filename(
				$family_name . '-' . str_replace( ' ', '-', $weight ) . '-' . $style,
				$bin_meta['format']
			);
			$local_path = $dirs['basedir'] . '/fonts/extracted/' . $filename;
			$local_url  = $dirs['baseurl'] . '/fonts/extracted/' . $filename;

			$written = @file_put_contents( $local_path, $dl['body'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === $written ) {
				$failed++;
				$errors[] = $family_name . ': ' . __( 'خطا در نوشتن فایل روی سرور.', 'khattat' );
				continue;
			}

			$family_id = FontLibrary::find_or_create_family(
				array(
					'family_name'  => $family_name,
					'source'       => 'extracted',
					'hosting_mode' => 'local',
					'is_variable'  => $bin_meta['is_variable'],
					'axes'         => $bin_meta['axes'],
					'notes'        => $source_url,
				)
			);

			if ( is_wp_error( $family_id ) ) {
				FontLibrary::safe_delete_owned_file( $local_path );
				$failed++;
				$errors[] = $family_name . ': ' . $family_id->get_error_message();
				continue;
			}

			$v_id = FontLibrary::upsert_variant(
				$family_id,
				array(
					'font_weight'  => $weight,
					'font_style'   => $style,
					'font_format'  => $bin_meta['format'],
					'hosting_mode' => 'local',
					'file_path'    => $local_path,
					'file_url'     => $local_url,
					'source_url'   => $url_check['url'],
					'file_size'    => $bin_meta['size'],
					'is_variable'  => $bin_meta['is_variable'],
					'axes'         => $bin_meta['axes'],
				)
			);

			if ( is_wp_error( $v_id ) ) {
				FontLibrary::safe_delete_owned_file( $local_path );
				$failed++;
				$errors[] = $family_name . ': ' . $v_id->get_error_message();
				continue;
			}

			$imported++;
			$touched_families[ $family_id ] = true;
		}

		$result_families = array();
		foreach ( array_keys( $touched_families ) as $fid ) {
			$fam = FontLibrary::get_family( (int) $fid );
			if ( $fam ) {
				$result_families[] = $fam;
			}
		}

		return array(
			'imported' => $imported,
			'failed'   => $failed,
			'errors'   => $errors,
			'families' => $result_families,
		);
	}

	/**
	 * Fetch an external stylesheet safely and follow nested @import rules within strict caps.
	 *
	 * @param string $css_url           Target stylesheet URL.
	 * @param int    $depth             Current @import recursion depth.
	 * @param array  $css_sources       Collected CSS blocks (by ref).
	 * @param array  $visited_css_urls  Visited URL map (by ref).
	 * @param array  $skipped_resources Skipped resource log (by ref).
	 * @return void
	 */
	private static function fetch_and_collect_stylesheet( $css_url, $depth, array &$css_sources, array &$visited_css_urls, array &$skipped_resources ) {
		if ( isset( $visited_css_urls[ $css_url ] ) ) {
			return;
		}

		if ( count( $visited_css_urls ) >= self::MAX_CSS_RESOURCES ) {
			$skipped_resources[] = array(
				'url'    => $css_url,
				'reason' => __( 'سقف تعداد فایل‌های CSS مجاز', 'khattat' ),
			);
			return;
		}

		$visited_css_urls[ $css_url ] = true;

		$res = UrlGuard::safe_get(
			$css_url,
			array(
				'max_bytes' => UrlGuard::MAX_TEXT_BYTES,
				'timeout'   => 8,
			)
		);

		if ( is_wp_error( $res ) || 200 !== (int) $res['status'] ) {
			$skipped_resources[] = array(
				'url'    => $css_url,
				'reason' => is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . (int) $res['status'],
			);
			return;
		}

		self::collect_css_with_imports(
			$res['body'],
			$res['final_url'],
			$res['final_url'],
			$depth,
			$css_sources,
			$visited_css_urls,
			$skipped_resources
		);
	}

	/**
	 * Store CSS block and recursively inspect `@import` stylesheets up to MAX_IMPORT_DEPTH.
	 *
	 * @param string $css_text          Raw CSS string.
	 * @param string $base_url          Base URL for relative asset resolution.
	 * @param string $label             Source URL/label.
	 * @param int    $depth             Import depth.
	 * @param array  $css_sources       Collected CSS sources (by ref).
	 * @param array  $visited_css_urls  Visited URLs (by ref).
	 * @param array  $skipped_resources Skipped URLs (by ref).
	 * @return void
	 */
	private static function collect_css_with_imports( $css_text, $base_url, $label, $depth, array &$css_sources, array &$visited_css_urls, array &$skipped_resources ) {
		$css_sources[] = array(
			'css'      => $css_text,
			'base_url' => $base_url,
			'label'    => $label,
		);

		if ( $depth >= self::MAX_IMPORT_DEPTH ) {
			return;
		}

		$stripped = self::strip_css_comments( $css_text );
		$regex    = '/@import\s+(?:url\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)|[\'"]([^\'"]+)[\'"])[^;]*;/i';

		if ( preg_match_all( $regex, $stripped, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$raw_import = ! empty( $m[1] ) ? $m[1] : ( $m[2] ?? '' );
				$resolved   = UrlGuard::resolve_relative_url( $raw_import, $base_url );
				if ( '' !== $resolved ) {
					self::fetch_and_collect_stylesheet(
						$resolved,
						$depth + 1,
						$css_sources,
						$visited_css_urls,
						$skipped_resources
					);
				}
			}
		}
	}

	/**
	 * Parse all `@font-face` blocks inside a CSS stylesheet.
	 * Picks the best modern supported candidate (WOFF2 > WOFF > TTF) per `@font-face` rule,
	 * or falls back to reporting unsupported legacy formats honestly if none of WOFF2/WOFF/TTF exist.
	 *
	 * @param string $css        Comment-stripped CSS.
	 * @param string $base_url   Base URL for relative font URLs.
	 * @param string $source_url Source stylesheet URL.
	 * @return array
	 */
	public static function parse_font_faces( $css, $base_url, $source_url ) {
		$results = array();
		if ( ! preg_match_all( '/@font-face\s*\{([^}]+)\}/i', $css, $matches ) ) {
			return $results;
		}

		$format_priority = array(
			'woff2' => 40,
			'woff'  => 30,
			'ttf'   => 20,
			'otf'   => 10,
			'eot'   => 5,
			'svg'   => 1,
		);

		foreach ( $matches[1] as $block ) {
			if ( ! preg_match( '/font-family\s*:\s*[\'"]?([^\'";\}]+)[\'"]?/i', $block, $fm ) ) {
				continue;
			}

			$family_name = trim( $fm[1], " \t\n\r\0\x0B\"'" );
			if ( '' === $family_name ) {
				continue;
			}

			$weight = '400';
			if ( preg_match( '/font-weight\s*:\s*([0-9]+\s*[0-9]*|normal|bold)/i', $block, $wm ) ) {
				$weight = FontLibrary::sanitize_weight_value( $wm[1] );
			}

			$style = 'normal';
			if ( preg_match( '/font-style\s*:\s*(normal|italic|oblique)/i', $block, $sm ) ) {
				$style = strtolower( trim( $sm[1] ) );
			}

			$is_variable = strpos( $weight, ' ' ) !== false || stripos( $block, '-variations' ) !== false;

			// Extract all url(...) + optional format(...) candidates across src declarations.
			$candidates = array();
			if ( preg_match_all( '/url\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)(?:\s*format\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\))?/i', $block, $um, PREG_SET_ORDER ) ) {
				foreach ( $um as $u ) {
					$raw_u = trim( $u[1] );
					if ( '' === $raw_u || stripos( $raw_u, 'data:' ) === 0 ) {
						continue;
					}
					$abs_url = UrlGuard::resolve_relative_url( $raw_u, $base_url );
					if ( '' === $abs_url ) {
						continue;
					}
					$fmt_hint = isset( $u[2] ) ? strtolower( trim( $u[2] ) ) : '';
					if ( strpos( $fmt_hint, 'variation' ) !== false ) {
						$is_variable = true;
					}
					$norm_fmt     = self::detect_font_format( $abs_url, $fmt_hint );
					$candidates[] = array(
						'url'    => $abs_url,
						'format' => $norm_fmt,
						'score'  => $format_priority[ $norm_fmt ] ?? 0,
					);
				}
			}

			if ( empty( $candidates ) ) {
				continue;
			}

			// Sort candidates so WOFF2 > WOFF > TTF is preferred for clean library import.
			usort(
				$candidates,
				static function ( $a, $b ) {
					return $b['score'] <=> $a['score'];
				}
			);

			$best         = $candidates[0];
			$all_formats  = array_values( array_unique( wp_list_pluck( $candidates, 'format' ) ) );
			$is_supported = in_array( $best['format'], array( 'woff2', 'woff', 'ttf' ), true );

			$results[] = array(
				'family_name'   => $family_name,
				'font_weight'   => $weight,
				'font_style'    => $style,
				'font_format'   => $best['format'],
				'all_formats'   => $all_formats,
				'font_url'      => $best['url'],
				'source_url'    => $source_url,
				'is_variable'   => $is_variable,
				'importable'    => $is_supported,
			);
		}

		return $results;
	}

	/**
	 * Normalize font format from CSS `format(...)` token or URL file extension.
	 *
	 * @param string $url      Font URL.
	 * @param string $fmt_hint CSS format() string.
	 * @return string
	 */
	public static function detect_font_format( $url, $fmt_hint = '' ) {
		$fmt_hint = strtolower( trim( $fmt_hint ) );
		if ( strpos( $fmt_hint, 'woff2' ) !== false ) {
			return 'woff2';
		}
		if ( strpos( $fmt_hint, 'woff' ) !== false ) {
			return 'woff';
		}
		if ( strpos( $fmt_hint, 'truetype' ) !== false || 'ttf' === $fmt_hint ) {
			return 'ttf';
		}
		if ( strpos( $fmt_hint, 'opentype' ) !== false || 'otf' === $fmt_hint ) {
			return 'otf';
		}
		if ( strpos( $fmt_hint, 'embedded-opentype' ) !== false || 'eot' === $fmt_hint ) {
			return 'eot';
		}
		if ( strpos( $fmt_hint, 'svg' ) !== false ) {
			return 'svg';
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'woff2', 'woff', 'ttf', 'otf', 'eot', 'svg' ), true ) ) {
			return $ext;
		}

		// Google gstatic URLs without explicit format token default to woff2 for modern UA.
		if ( strpos( $url, 'fonts.gstatic.com' ) !== false ) {
			return 'woff2';
		}

		return 'woff2';
	}

	/**
	 * Extract non-@font-face CSS selector rules that declare `font-family` or `font`.
	 * Unwraps `@media` / `@supports` wrapper blocks so inner selector rules are analyzed too!
	 *
	 * @param string $css        Comment-stripped CSS.
	 * @param string $source_url Stylesheet label.
	 * @return array<int, array{selector:string, declarations:string, source:string}>
	 */
	public static function extract_font_selector_rules( $css, $source_url ) {
		// Remove @font-face and @keyframes blocks first.
		$work = preg_replace( '/@font-face\s*\{[^}]*\}/i', '', $css );
		$work = preg_replace( '/@(?:-[a-z]+-)?keyframes\s+[^{]+\{(?:[^{}]*|\{[^{}]*\})*\}/i', '', (string) $work );

		// Unwrap up to 2 levels of @media / @supports / @layer blocks so inner rules become top-level.
		for ( $pass = 0; $pass < 2; $pass++ ) {
			$work = preg_replace_callback(
				'/@(?:media|supports|layer|container)[^{]*\{((?:[^{}]|\{[^{}]*\})*)\}/i',
				static function ( $m ) {
					return "\n" . $m[1] . "\n";
				},
				(string) $work
			);
		}

		$rules = array();
		if ( preg_match_all( '/([^{}@;]+)\{([^{}]*)\}/', (string) $work, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$decls = trim( $m[2] );
				if ( stripos( $decls, 'font' ) === false ) {
					continue;
				}
				$sel = trim( $m[1] );
				if ( '' === $sel ) {
					continue;
				}
				$rules[] = array(
					'selector'     => $sel,
					'declarations' => $decls,
					'source'       => $source_url,
				);
			}
		}

		return $rules;
	}

	/**
	 * Extract font family names referenced in `font-family:` or `font:` declarations,
	 * resolving `var(--custom-prop)` against discovered CSS variables!
	 *
	 * @param string $declarations CSS declaration body.
	 * @param array  $custom_props Discovered `--var => value` map.
	 * @return string[]
	 */
	public static function extract_families_from_declarations( $declarations, array $custom_props ) {
		$raw_values = array();

		if ( preg_match_all( '/(?:^|;|\s)font-family\s*:\s*([^;\}]+)/i', $declarations, $fm ) ) {
			foreach ( $fm[1] as $val ) {
				$raw_values[] = $val;
			}
		}

		// CSS shorthand `font: [style] [weight] size[/line-height] family-list;`
		if ( preg_match_all( '/(?:^|;|\s)font\s*:\s*([^;\}]+)/i', $declarations, $sm ) ) {
			foreach ( $sm[1] as $shorthand ) {
				$shorthand = trim( $shorthand );
				// Must contain a font-size token (digit + unit) before family list.
				if ( preg_match( '/\d+(?:\.\d+)?(?:px|rem|em|%|pt|vw)(?:\s*\/\s*[^\s]+)?\s+(.+)$/i', $shorthand, $tail ) ) {
					$raw_values[] = $tail[1];
				}
			}
		}

		$families = array();
		foreach ( $raw_values as $val ) {
			// Resolve CSS var(--token, fallback) up to 2 hops.
			for ( $hop = 0; $hop < 2; $hop++ ) {
				if ( stripos( $val, 'var(' ) === false ) {
					break;
				}
				$val = preg_replace_callback(
					'/var\(\s*(--[a-zA-Z0-9\-_]+)\s*(?:,\s*([^)]+))?\)/',
					static function ( $vm ) use ( $custom_props ) {
						$var_name = trim( $vm[1] );
						if ( isset( $custom_props[ $var_name ] ) ) {
							return $custom_props[ $var_name ];
						}
						return isset( $vm[2] ) ? $vm[2] : '';
					},
					$val
				);
			}

			$val   = preg_replace( '/!important/i', '', (string) $val );
			$parts = explode( ',', (string) $val );
			foreach ( $parts as $p ) {
				$p = trim( $p, " \t\n\r\0\x0B\"'" );
				if ( '' !== $p && ! self::is_generic_css_family( strtolower( $p ) ) && strpos( $p, '(' ) === false ) {
					$families[] = $p;
				}
			}
		}

		return array_values( array_unique( $families ) );
	}

	/**
	 * Check whether a font-family token is a CSS generic keyword rather than an actual named font.
	 *
	 * @param string $lower_name Lowercase family name.
	 * @return bool
	 */
	public static function is_generic_css_family( $lower_name ) {
		$generics = array(
			'serif',
			'sans-serif',
			'monospace',
			'cursive',
			'fantasy',
			'system-ui',
			'ui-serif',
			'ui-sans-serif',
			'ui-monospace',
			'ui-rounded',
			'emoji',
			'math',
			'fangsong',
			'-apple-system',
			'blinkmacsystemfont',
			'inherit',
			'initial',
			'unset',
			'revert',
		);
		return in_array( $lower_name, $generics, true );
	}

	/**
	 * Probe whether a remote font URL is accessible via safe HEAD (and 64-byte Range fallback).
	 *
	 * @param string $font_url Target font URL.
	 * @return array{accessible:bool, status_code:int, status_text:string}
	 */
	private static function probe_font_url_accessibility( $font_url ) {
		$res = UrlGuard::safe_get(
			$font_url,
			array(
				'method'    => 'HEAD',
				'timeout'   => 5,
				'max_bytes' => 4096,
			)
		);

		// Some CDNs disallow HEAD (403/405); verify with tiny Range GET.
		if ( ! is_wp_error( $res ) && in_array( (int) $res['status'], array( 403, 405 ), true ) ) {
			$res = UrlGuard::safe_get(
				$font_url,
				array(
					'method'    => 'GET',
					'timeout'   => 5,
					'max_bytes' => 1024,
					'headers'   => array( 'Range' => 'bytes=0-63' ),
				)
			);
		}

		if ( is_wp_error( $res ) ) {
			return array(
				'accessible'  => false,
				'status_code' => 0,
				'status_text' => __( 'غیرقابل دسترس / مسدود', 'khattat' ),
			);
		}

		$code = (int) $res['status'];
		if ( $code >= 200 && $code < 300 ) {
			return array(
				'accessible'  => true,
				'status_code' => $code,
				'status_text' => sprintf(
					/* translators: %d: HTTP status code */
					__( 'در دسترس (HTTP %d)', 'khattat' ),
					$code
				),
			);
		}

		return array(
			'accessible'  => false,
			'status_code' => $code,
			'status_text' => sprintf(
				/* translators: %d: HTTP status code */
				__( 'محدود یا خطا (HTTP %d)', 'khattat' ),
				$code
			),
		);
	}

	/**
	 * Strip `/* ... * /` comments cleanly from CSS text.
	 *
	 * @param string $css Raw CSS.
	 * @return string
	 */
	private static function strip_css_comments( $css ) {
		return (string) preg_replace( '#/\*.*?\*/#s', '', (string) $css );
	}
}
