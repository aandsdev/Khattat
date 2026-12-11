<?php
/**
 * Optimized CSS Compiler with Smart Used-Font Filtering, Variable Font Axis Support,
 * 4-Tier Responsive Media Queries, and Standard Specificity Hierarchy (Zero !important Abuse).
 *
 * @package AandsDev\Khattat\Cache
 */

namespace AandsDev\Khattat\Cache;

use AandsDev\Khattat\Fonts\FontLibrary;
use AandsDev\Khattat\Responsive\Breakpoints;
use AandsDev\Khattat\Typography\ElementsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CssGenerator {

	/**
	 * Compile complete frontend CSS bundle, remote Google CSS2 links, and preload metadata.
	 *
	 * @param array      $settings Active or Draft settings tree.
	 * @param array|null $families Optional pre-fetched FontLibrary::get_families() list.
	 * @return array{css:string, remote_google_urls:string[], preload_links:array, used_families:string[]}
	 */
	public static function compile( array $settings, $families = null ) {
		if ( null === $families ) {
			$families = FontLibrary::get_families();
		}

		// Index library families by lowercase name.
		$library_by_name = array();
		foreach ( $families as $fam ) {
			$library_by_name[ strtolower( trim( $fam['family_name'] ) ) ] = $fam;
		}

		$used_names      = self::collect_used_family_names( $settings );
		$load_only_used  = ! isset( $settings['performance']['load_only_used'] ) || ! empty( $settings['performance']['load_only_used'] );
		$font_display    = $settings['performance']['font_display'] ?? 'swap';
		$minify          = ! isset( $settings['performance']['minify_css'] ) || ! empty( $settings['performance']['minify_css'] );

		$font_face_blocks   = array();
		$remote_google_urls = array();
		$preload_links      = array();

		foreach ( $library_by_name as $lower_name => $fam ) {
			if ( $load_only_used && ! in_array( $lower_name, $used_names, true ) ) {
				continue;
			}

			if ( 'google' === $fam['source'] && 'remote' === $fam['hosting_mode'] && ! empty( $fam['remote_css_url'] ) ) {
				$remote_google_urls[] = $fam['remote_css_url'];
				continue;
			}

			foreach ( $fam['variants'] as $variant ) {
				if ( 'css2' === $variant['font_format'] || empty( $variant['file_url'] ) ) {
					continue;
				}

				$css_fmt = self::format_to_css_token( $variant['font_format'], ! empty( $variant['is_variable'] ) );
				$lines   = array(
					'@font-face {',
					"\tfont-family: '" . self::esc_css_string( $fam['family_name'] ) . "';",
					"\tfont-style: " . $variant['font_style'] . ';',
					"\tfont-weight: " . $variant['font_weight'] . ';',
					"\tfont-display: " . $font_display . ';',
					"\tsrc: url('" . esc_url_raw( $variant['file_url'] ) . "') format('" . $css_fmt . "');",
				);

				if ( ! empty( $variant['unicode_range'] ) ) {
					$lines[] = "\tunicode-range: " . $variant['unicode_range'] . ';';
				}

				$lines[]            = '}';
				$font_face_blocks[] = implode( "\n", $lines );

				if ( ! empty( $variant['preload'] ) ) {
					$preload_key                   = $variant['file_url'];
					$preload_links[ $preload_key ] = array(
						'href' => $variant['file_url'],
						'type' => self::format_to_mime( $variant['font_format'] ),
					);
				}
			}
		}

		// Accumulators per responsive tier ('default', 'desktop', 'tablet', 'mobile')
		// split into Priority 3 (General), Priority 2 (Components), Priority 1 (Custom Selectors).
		$tiers = array(
			'default' => array( 'p3' => array(), 'p2' => array(), 'p1' => array() ),
			'desktop' => array( 'p3' => array(), 'p2' => array(), 'p1' => array() ),
			'tablet'  => array( 'p3' => array(), 'p2' => array(), 'p1' => array() ),
			'mobile'  => array( 'p3' => array(), 'p2' => array(), 'p1' => array() ),
		);

		$registry = ElementsRegistry::get_all_groups();

		// 1. Priority 3: General Typography & General Color System (`body.khattat-active ...`).
		self::compile_color_rules( $settings['colors'] ?? array(), $tiers['default']['p3'] );
		self::compile_typography_group(
			$settings['typography']['general'] ?? array(),
			$registry['general']['elements'] ?? array(),
			'body.khattat-active',
			$library_by_name,
			$tiers,
			'p3'
		);

		// 2. Priority 2: Component-specific Typography (WooCommerce, Gutenberg, Elementor, Widgets) (`html body.khattat-active ...`).
		self::compile_typography_group(
			$settings['typography']['woocommerce'] ?? array(),
			$registry['woocommerce']['elements'] ?? array(),
			'html body.khattat-active',
			$library_by_name,
			$tiers,
			'p2'
		);
		self::compile_typography_group(
			$settings['typography']['builders'] ?? array(),
			$registry['builders']['elements'] ?? array(),
			'html body.khattat-active',
			$library_by_name,
			$tiers,
			'p2'
		);

		// 3. Priority 1: Custom CSS Selectors (`:root body.khattat-active ...`) — Highest Priority.
		self::compile_custom_selectors(
			$settings['custom_selectors'] ?? array(),
			$library_by_name,
			$tiers
		);

		// Assemble final stylesheet in strict cascade & media-query order.
		$output_chunks = array();

		if ( ! empty( $font_face_blocks ) ) {
			$output_chunks[] = implode( "\n", $font_face_blocks );
		}

		// Default (all screens) in Priority 3 -> Priority 2 -> Priority 1 order.
		foreach ( array( 'p3', 'p2', 'p1' ) as $prio ) {
			if ( ! empty( $tiers['default'][ $prio ] ) ) {
				$output_chunks[] = implode( "\n", $tiers['default'][ $prio ] );
			}
		}

		// Responsive device overrides (Desktop, Tablet, Mobile).
		$media_queries = Breakpoints::get_media_queries( $settings['responsive'] ?? array() );
		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $device ) {
			$device_rules = array_merge(
				$tiers[ $device ]['p3'],
				$tiers[ $device ]['p2'],
				$tiers[ $device ]['p1']
			);
			if ( ! empty( $device_rules ) ) {
				$output_chunks[] = $media_queries[ $device ] . " {\n" . implode( "\n", $device_rules ) . "\n}";
			}
		}

		$raw_css = implode( "\n\n", $output_chunks );
		$final   = $minify ? self::minify_css( $raw_css ) : $raw_css;

		return array(
			'css'                => $final,
			'remote_google_urls' => array_values( array_unique( $remote_google_urls ) ),
			'preload_links'      => array_values( $preload_links ),
			'used_families'      => $used_names,
		);
	}

	/**
	 * Collect all lowercase font_family names actively referenced across settings.
	 *
	 * @param array $settings Settings tree.
	 * @return string[]
	 */
	public static function collect_used_family_names( array $settings ) {
		$used = array();

		foreach ( array( 'general', 'woocommerce', 'builders' ) as $group ) {
			$rules = $settings['typography'][ $group ] ?? array();
			if ( ! is_array( $rules ) ) {
				continue;
			}
			foreach ( $rules as $devices ) {
				if ( ! is_array( $devices ) ) {
					continue;
				}
				foreach ( $devices as $props ) {
					if ( ! empty( $props['font_family'] ) ) {
						$used[] = strtolower( trim( $props['font_family'] ) );
					}
				}
			}
		}

		if ( ! empty( $settings['custom_selectors'] ) && is_array( $settings['custom_selectors'] ) ) {
			foreach ( $settings['custom_selectors'] as $item ) {
				if ( empty( $item['enabled'] ) || empty( $item['typography'] ) || ! is_array( $item['typography'] ) ) {
					continue;
				}
				foreach ( $item['typography'] as $props ) {
					if ( ! empty( $props['font_family'] ) ) {
						$used[] = strtolower( trim( $props['font_family'] ) );
					}
				}
			}
		}

		return array_values( array_unique( $used ) );
	}

	/**
	 * Compile rules for a typography element group into responsive tier buckets.
	 *
	 * @param array  $group_settings  Saved rules for group.
	 * @param array  $elements_schema Registry elements for group.
	 * @param string $scope_prefix    Specificity scope prefix.
	 * @param array  $library_by_name Font library map.
	 * @param array  $tiers           Output tier buckets (by ref).
	 * @param string $priority_slot   'p3' or 'p2'.
	 * @return void
	 */
	private static function compile_typography_group( array $group_settings, array $elements_schema, $scope_prefix, array $library_by_name, array &$tiers, $priority_slot ) {
		foreach ( $group_settings as $el_key => $device_map ) {
			if ( ! isset( $elements_schema[ $el_key ] ) || ! is_array( $device_map ) ) {
				continue;
			}

			$raw_selectors    = $elements_schema[ $el_key ]['selectors'];
			$scoped_selectors = array();

			foreach ( $raw_selectors as $sel ) {
				if ( '' === $sel ) {
					$scoped_selectors[] = $scope_prefix;
				} elseif ( 'a' === $sel ) {
					// Protect logged-in frontend WP Admin Bar links from general link overrides.
					$scoped_selectors[] = $scope_prefix . ' a:not(.ab-item)';
				} else {
					$scoped_selectors[] = $scope_prefix . ' ' . $sel;
				}
			}

			$selector_str = implode( ', ', $scoped_selectors );

			foreach ( array( 'default', 'desktop', 'tablet', 'mobile' ) as $tier ) {
				if ( empty( $device_map[ $tier ] ) || ! is_array( $device_map[ $tier ] ) ) {
					continue;
				}
				$decls = self::build_typography_declarations( $device_map[ $tier ], $library_by_name );
				if ( ! empty( $decls ) ) {
					$tiers[ $tier ][ $priority_slot ][] = $selector_str . ' { ' . implode( ' ', $decls ) . ' }';
				}
			}
		}
	}

	/**
	 * Compile General Color System rules into Priority 3 base bucket.
	 *
	 * @param array $colors Color settings map.
	 * @param array $bucket Output CSS rules array (by ref).
	 * @return void
	 */
	private static function compile_color_rules( array $colors, array &$bucket ) {
		$body_decls = array();
		if ( ! empty( $colors['text'] ) ) {
			$body_decls[] = 'color: ' . $colors['text'] . ';';
		}
		if ( ! empty( $colors['background'] ) ) {
			$body_decls[] = 'background-color: ' . $colors['background'] . ';';
		}
		if ( ! empty( $body_decls ) ) {
			$bucket[] = 'body.khattat-active { ' . implode( ' ', $body_decls ) . ' }';
		}

		if ( ! empty( $colors['paragraphs'] ) ) {
			$bucket[] = 'body.khattat-active p { color: ' . $colors['paragraphs'] . '; }';
		}

		if ( ! empty( $colors['headings'] ) ) {
			$bucket[] = 'body.khattat-active h1, body.khattat-active h2, body.khattat-active h3, body.khattat-active h4, body.khattat-active h5, body.khattat-active h6 { color: ' . $colors['headings'] . '; }';
		}

		foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $htag ) {
			if ( ! empty( $colors[ $htag ] ) ) {
				$bucket[] = 'body.khattat-active ' . $htag . ' { color: ' . $colors[ $htag ] . '; }';
			}
		}

		if ( ! empty( $colors['links'] ) ) {
			$bucket[] = 'body.khattat-active a:not(.ab-item) { color: ' . $colors['links'] . '; }';
		}
		if ( ! empty( $colors['links_hover'] ) ) {
			$bucket[] = 'body.khattat-active a:not(.ab-item):hover { color: ' . $colors['links_hover'] . '; }';
		}

		$btn_sel = array(
			'body.khattat-active button',
			'body.khattat-active input[type="button"]',
			'body.khattat-active input[type="submit"]',
			'body.khattat-active .wp-element-button',
			'body.khattat-active .button',
		);

		$btn_normal = array();
		if ( ! empty( $colors['buttons_text'] ) ) {
			$btn_normal[] = 'color: ' . $colors['buttons_text'] . ';';
		}
		if ( ! empty( $colors['buttons_bg'] ) ) {
			$btn_normal[] = 'background-color: ' . $colors['buttons_bg'] . ';';
		}
		if ( ! empty( $colors['buttons_border'] ) ) {
			$btn_normal[] = 'border-color: ' . $colors['buttons_border'] . ';';
		}
		if ( ! empty( $btn_normal ) ) {
			$bucket[] = implode( ', ', $btn_sel ) . ' { ' . implode( ' ', $btn_normal ) . ' }';
		}

		$btn_hover = array();
		if ( ! empty( $colors['buttons_hover_text'] ) ) {
			$btn_hover[] = 'color: ' . $colors['buttons_hover_text'] . ';';
		}
		if ( ! empty( $colors['buttons_hover_bg'] ) ) {
			$btn_hover[] = 'background-color: ' . $colors['buttons_hover_bg'] . ';';
		}
		if ( ! empty( $colors['buttons_hover_border'] ) ) {
			$btn_hover[] = 'border-color: ' . $colors['buttons_hover_border'] . ';';
		}
		if ( ! empty( $btn_hover ) ) {
			$hover_sel = array_map(
				static function ( $s ) {
					return $s . ':hover';
				},
				$btn_sel
			);
			$bucket[]  = implode( ', ', $hover_sel ) . ' { ' . implode( ' ', $btn_hover ) . ' }';
		}

		$btn_focus = array();
		if ( ! empty( $colors['buttons_focus_text'] ) ) {
			$btn_focus[] = 'color: ' . $colors['buttons_focus_text'] . ';';
		}
		if ( ! empty( $colors['buttons_focus_bg'] ) ) {
			$btn_focus[] = 'background-color: ' . $colors['buttons_focus_bg'] . ';';
		}
		if ( ! empty( $colors['buttons_focus_border'] ) ) {
			$btn_focus[] = 'border-color: ' . $colors['buttons_focus_border'] . ';';
		}
		if ( ! empty( $btn_focus ) ) {
			$focus_sel = array_map(
				static function ( $s ) {
					return $s . ':focus, ' . $s . ':focus-visible';
				},
				$btn_sel
			);
			$bucket[]  = implode( ', ', $focus_sel ) . ' { ' . implode( ' ', $btn_focus ) . ' }';
		}

		if ( ! empty( $colors['border'] ) ) {
			$bucket[] = 'body.khattat-active table, body.khattat-active th, body.khattat-active td, body.khattat-active input, body.khattat-active textarea, body.khattat-active select, body.khattat-active hr, body.khattat-active blockquote { border-color: ' . $colors['border'] . '; }';
		}
	}

	/**
	 * Compile Priority 1 Custom CSS Selectors (Normal, Hover, Focus + Responsive tiers).
	 *
	 * @param array $selectors_list  Custom selectors array.
	 * @param array $library_by_name Font library map.
	 * @param array $tiers           Output tier buckets (by ref).
	 * @return void
	 */
	private static function compile_custom_selectors( array $selectors_list, array $library_by_name, array &$tiers ) {
		foreach ( $selectors_list as $rule ) {
			if ( empty( $rule['enabled'] ) || empty( $rule['selector'] ) ) {
				continue;
			}

			$scoped_normal = self::scope_custom_selector( $rule['selector'], '' );
			if ( '' === $scoped_normal ) {
				continue;
			}

			$typo_map    = is_array( $rule['typography'] ?? null ) ? $rule['typography'] : array();
			$base_colors = self::build_state_color_declarations( $rule['colors'] ?? array() );

			// Default tier combines typography.default + base colors.
			$default_typo  = isset( $typo_map['default'] ) && is_array( $typo_map['default'] )
				? self::build_typography_declarations( $typo_map['default'], $library_by_name )
				: array();
			$default_decls = array_merge( $default_typo, $base_colors );

			if ( ! empty( $default_decls ) ) {
				$tiers['default']['p1'][] = $scoped_normal . ' { ' . implode( ' ', $default_decls ) . ' }';
			}

			// Hover & Focus states.
			$hover_decls = self::build_state_color_declarations( $rule['hover'] ?? array() );
			if ( ! empty( $hover_decls ) ) {
				$scoped_hover             = self::scope_custom_selector( $rule['selector'], ':hover' );
				$tiers['default']['p1'][] = $scoped_hover . ' { ' . implode( ' ', $hover_decls ) . ' }';
			}

			$focus_decls = self::build_state_color_declarations( $rule['focus'] ?? array() );
			if ( ! empty( $focus_decls ) ) {
				$scoped_focus             = self::scope_custom_selector( $rule['selector'], ':focus' );
				$tiers['default']['p1'][] = $scoped_focus . ' { ' . implode( ' ', $focus_decls ) . ' }';
			}

			// Responsive overrides (Desktop, Tablet, Mobile).
			foreach ( array( 'desktop', 'tablet', 'mobile' ) as $device ) {
				if ( empty( $typo_map[ $device ] ) || ! is_array( $typo_map[ $device ] ) ) {
					continue;
				}
				$dev_decls = self::build_typography_declarations( $typo_map[ $device ], $library_by_name );
				if ( ! empty( $dev_decls ) ) {
					$tiers[ $device ]['p1'][] = $scoped_normal . ' { ' . implode( ' ', $dev_decls ) . ' }';
				}
			}
		}
	}

	/**
	 * Scope a comma-separated user Custom Selector under `:root body.khattat-active`
	 * so it naturally achieves Priority 1 specificity over Component & General rules.
	 *
	 * @param string $selector_group Raw validated selector group.
	 * @param string $pseudo_suffix  Optional ':hover' or ':focus'.
	 * @return string
	 */
	private static function scope_custom_selector( $selector_group, $pseudo_suffix = '' ) {
		$parts  = explode( ',', $selector_group );
		$scoped = array();

		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			if ( preg_match( '/^body\b/i', $part ) ) {
				$s = ':root ' . preg_replace( '/^body\b/i', 'body.khattat-active', $part );
			} elseif ( preg_match( '/^(html|:root)\b/i', $part ) ) {
				$s = $part;
			} else {
				$s = ':root body.khattat-active ' . $part;
			}
			$scoped[] = $s . $pseudo_suffix;
		}

		return implode( ', ', $scoped );
	}

	/**
	 * Convert a sanitized typography property array into CSS declarations,
	 * including fallback stacks and Variable Font `font-variation-settings`.
	 *
	 * @param array $props           Sanitized typography properties.
	 * @param array $library_by_name Font library map.
	 * @return string[]
	 */
	public static function build_typography_declarations( array $props, array $library_by_name ) {
		$decls = array();

		if ( ! empty( $props['font_family'] ) ) {
			$fam_name = $props['font_family'];
			$lower    = strtolower( $fam_name );
			$fallback = isset( $library_by_name[ $lower ]['fallback_stack'] )
				? $library_by_name[ $lower ]['fallback_stack']
				: 'sans-serif';

			if ( strpos( $fam_name, ',' ) !== false ) {
				$decls[] = 'font-family: ' . $fam_name . ';';
			} else {
				$decls[] = "font-family: '" . self::esc_css_string( $fam_name ) . "', " . $fallback . ';';
			}
		}

		if ( ! empty( $props['font_size'] ) ) {
			$decls[] = 'font-size: ' . $props['font_size'] . ';';
		}
		if ( ! empty( $props['font_weight'] ) ) {
			$decls[] = 'font-weight: ' . $props['font_weight'] . ';';
		}
		if ( ! empty( $props['font_style'] ) ) {
			$decls[] = 'font-style: ' . $props['font_style'] . ';';
		}
		if ( ! empty( $props['line_height'] ) ) {
			$decls[] = 'line-height: ' . $props['line_height'] . ';';
		}
		if ( isset( $props['letter_spacing'] ) && '' !== $props['letter_spacing'] ) {
			$decls[] = 'letter-spacing: ' . $props['letter_spacing'] . ';';
		}
		if ( ! empty( $props['text_decoration'] ) ) {
			$decls[] = 'text-decoration: ' . $props['text_decoration'] . ';';
		}
		if ( ! empty( $props['text_transform'] ) ) {
			$decls[] = 'text-transform: ' . $props['text_transform'] . ';';
		}

		// Variable font standard axes (wght, wdth, opsz).
		if ( ! empty( $props['variable_axes'] ) && is_array( $props['variable_axes'] ) ) {
			$var_pairs = array();
			foreach ( array( 'wght', 'wdth', 'opsz' ) as $axis ) {
				if ( isset( $props['variable_axes'][ $axis ] ) && is_numeric( $props['variable_axes'][ $axis ] ) ) {
					$val         = (float) $props['variable_axes'][ $axis ];
					$var_pairs[] = "'" . $axis . "' " . $val;
				}
			}
			if ( ! empty( $var_pairs ) ) {
				// Also emit standard CSS properties alongside font-variation-settings for maximum browser compatibility.
				if ( empty( $props['font_weight'] ) && isset( $props['variable_axes']['wght'] ) ) {
					$decls[] = 'font-weight: ' . (int) round( (float) $props['variable_axes']['wght'] ) . ';';
				}
				if ( isset( $props['variable_axes']['wdth'] ) ) {
					$decls[] = 'font-stretch: ' . round( (float) $props['variable_axes']['wdth'], 1 ) . '%;';
				}
				$decls[] = 'font-variation-settings: ' . implode( ', ', $var_pairs ) . ';';
			}
		}

		return $decls;
	}

	/**
	 * Build state color & decoration declarations for Custom Selectors.
	 *
	 * @param array $state_props Sanitized state props.
	 * @return string[]
	 */
	private static function build_state_color_declarations( array $state_props ) {
		$decls = array();
		if ( ! empty( $state_props['color'] ) ) {
			$decls[] = 'color: ' . $state_props['color'] . ';';
		}
		if ( ! empty( $state_props['background_color'] ) ) {
			$decls[] = 'background-color: ' . $state_props['background_color'] . ';';
		}
		if ( ! empty( $state_props['border_color'] ) ) {
			$decls[] = 'border-color: ' . $state_props['border_color'] . ';';
		}
		if ( ! empty( $state_props['text_decoration'] ) ) {
			$decls[] = 'text-decoration: ' . $state_props['text_decoration'] . ';';
		}
		return $decls;
	}

	/**
	 * Escape single quotes and backslashes inside CSS quoted string.
	 *
	 * @param string $str Raw string.
	 * @return string
	 */
	private static function esc_css_string( $str ) {
		return str_replace( array( '\\', "'" ), array( '', '' ), (string) $str );
	}

	/**
	 * Map stored format key to `@font-face` CSS `format(...)` token.
	 *
	 * @param string $format      'woff2', 'woff', 'ttf'.
	 * @param bool   $is_variable Variable flag.
	 * @return string
	 */
	private static function format_to_css_token( $format, $is_variable = false ) {
		if ( 'woff2' === $format ) {
			return 'woff2';
		}
		if ( 'woff' === $format ) {
			return 'woff';
		}
		if ( 'ttf' === $format ) {
			return 'truetype';
		}
		return 'woff2';
	}

	/**
	 * Map stored format key to preload MIME type.
	 *
	 * @param string $format Format key.
	 * @return string
	 */
	private static function format_to_mime( $format ) {
		if ( 'woff' === $format ) {
			return 'font/woff';
		}
		if ( 'ttf' === $format ) {
			return 'font/ttf';
		}
		return 'font/woff2';
	}

	/**
	 * Lightweight safe CSS minifier.
	 *
	 * @param string $css Raw CSS.
	 * @return string
	 */
	public static function minify_css( $css ) {
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );
		$css = preg_replace( '/\s+/', ' ', (string) $css );
		$css = str_replace( array( ' {', '{ ', ' }', '; ', ': ', ', ' ), array( '{', '{', '}', ';', ':', ',' ), (string) $css );
		return trim( $css );
	}
}
