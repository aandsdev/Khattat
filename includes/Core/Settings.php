<?php
/**
 * Central Settings Repository, Sanitization, Import/Export, and Preview Draft Manager.
 *
 * @package AandsDev\Khattat\Core
 */

namespace AandsDev\Khattat\Core;

use AandsDev\Khattat\Colors\ColorManager;
use AandsDev\Khattat\Responsive\Breakpoints;
use AandsDev\Khattat\Typography\CustomSelectors;
use AandsDev\Khattat\Typography\ElementsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	const OPTION_KEY = 'khattat_settings';

	/**
	 * Register option with WordPress Settings API.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			'khattat_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Return full default settings tree.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'version'          => KHATTAT_VERSION,
			'general'          => array(
				'language'                 => 'fa_IR',
				'delete_data_on_uninstall' => false,
				'enable_frontend'          => true,
				'preview_sample_fa'        => 'خطاط؛ هنر مدیریت تایپوگرافی و زیبایی نوشتار در وب فارسی (۱۲۳۴۵۶۷۸۹۰)',
				'preview_sample_en'        => 'Khattat crafts clean, responsive typography across your WordPress site (0123456789).',
			),
			'performance'      => array(
				'cache_css_file'  => true,
				'minify_css'      => true,
				'font_display'    => 'swap',
				'load_only_used'  => true,
			),
			'responsive'       => Breakpoints::get_defaults(),
			'typography'       => array(
				'general'     => array(),
				'woocommerce' => array(),
				'builders'    => array(),
			),
			'colors'           => ColorManager::get_defaults(),
			'custom_selectors' => array(),
		);
	}

	/**
	 * Retrieve merged active settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved    = get_option( self::OPTION_KEY, array() );
		$defaults = self::get_defaults();

		if ( ! is_array( $saved ) ) {
			return $defaults;
		}

		return array(
			'version'          => KHATTAT_VERSION,
			'general'          => wp_parse_args( $saved['general'] ?? array(), $defaults['general'] ),
			'performance'      => wp_parse_args( $saved['performance'] ?? array(), $defaults['performance'] ),
			'responsive'       => wp_parse_args( $saved['responsive'] ?? array(), $defaults['responsive'] ),
			'typography'       => array(
				'general'     => is_array( $saved['typography']['general'] ?? null ) ? $saved['typography']['general'] : array(),
				'woocommerce' => is_array( $saved['typography']['woocommerce'] ?? null ) ? $saved['typography']['woocommerce'] : array(),
				'builders'    => is_array( $saved['typography']['builders'] ?? null ) ? $saved['typography']['builders'] : array(),
			),
			'colors'           => wp_parse_args( $saved['colors'] ?? array(), $defaults['colors'] ),
			'custom_selectors' => is_array( $saved['custom_selectors'] ?? null ) ? array_values( $saved['custom_selectors'] ) : array(),
		);
	}

	/**
	 * Update and persist sanitized settings.
	 *
	 * @param array $raw_input Raw settings payload.
	 * @return array Sanitized settings stored.
	 */
	public static function update( array $raw_input ) {
		$sanitized = self::sanitize_settings( $raw_input );
		update_option( self::OPTION_KEY, $sanitized, false );
		return $sanitized;
	}

	/**
	 * Reset settings back to clean defaults without deleting Font Library files.
	 *
	 * @param bool $keep_language Keep current UI language choice.
	 * @return array
	 */
	public static function reset( $keep_language = true ) {
		$current  = self::get_all();
		$defaults = self::get_defaults();

		if ( $keep_language && ! empty( $current['general']['language'] ) ) {
			$defaults['general']['language'] = $current['general']['language'];
		}

		update_option( self::OPTION_KEY, $defaults, false );
		return $defaults;
	}

	/**
	 * Sanitize entire settings tree strictly.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$defaults = self::get_defaults();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$clean = $defaults;

		// 1. General.
		if ( isset( $input['general'] ) && is_array( $input['general'] ) ) {
			$lang = sanitize_text_field( $input['general']['language'] ?? 'fa_IR' );
			$clean['general']['language']                 = in_array( $lang, array( 'fa_IR', 'en_US' ), true ) ? $lang : 'fa_IR';
			$clean['general']['delete_data_on_uninstall'] = ! empty( $input['general']['delete_data_on_uninstall'] );
			$clean['general']['enable_frontend']          = isset( $input['general']['enable_frontend'] ) ? (bool) $input['general']['enable_frontend'] : true;
			if ( isset( $input['general']['preview_sample_fa'] ) ) {
				$clean['general']['preview_sample_fa'] = sanitize_text_field( $input['general']['preview_sample_fa'] );
			}
			if ( isset( $input['general']['preview_sample_en'] ) ) {
				$clean['general']['preview_sample_en'] = sanitize_text_field( $input['general']['preview_sample_en'] );
			}
		}

		// 2. Performance.
		if ( isset( $input['performance'] ) && is_array( $input['performance'] ) ) {
			$clean['performance']['cache_css_file'] = isset( $input['performance']['cache_css_file'] ) ? (bool) $input['performance']['cache_css_file'] : true;
			$clean['performance']['minify_css']     = isset( $input['performance']['minify_css'] ) ? (bool) $input['performance']['minify_css'] : true;
			$clean['performance']['load_only_used'] = isset( $input['performance']['load_only_used'] ) ? (bool) $input['performance']['load_only_used'] : true;
			$display                                = sanitize_key( $input['performance']['font_display'] ?? 'swap' );
			$clean['performance']['font_display']   = in_array( $display, array( 'swap', 'auto', 'block', 'fallback', 'optional' ), true ) ? $display : 'swap';
		}

		// 3. Responsive Breakpoints.
		if ( isset( $input['responsive'] ) && is_array( $input['responsive'] ) ) {
			$clean['responsive'] = Breakpoints::sanitize( $input['responsive'] );
		}

		// 4. Typography Groups.
		if ( isset( $input['typography'] ) && is_array( $input['typography'] ) ) {
			foreach ( array( 'general', 'woocommerce', 'builders' ) as $group_key ) {
				if ( empty( $input['typography'][ $group_key ] ) || ! is_array( $input['typography'][ $group_key ] ) ) {
					$clean['typography'][ $group_key ] = array();
					continue;
				}
				$allowed_elements = ElementsRegistry::get_group_keys( $group_key );
				$clean_group      = array();
				foreach ( $input['typography'][ $group_key ] as $element_key => $device_rules ) {
					$element_key = sanitize_key( $element_key );
					if ( ! in_array( $element_key, $allowed_elements, true ) || ! is_array( $device_rules ) ) {
						continue;
					}
					$sanitized_devices = self::sanitize_responsive_typography_map( $device_rules );
					if ( ! empty( $sanitized_devices ) ) {
						$clean_group[ $element_key ] = $sanitized_devices;
					}
				}
				$clean['typography'][ $group_key ] = $clean_group;
			}
		}

		// 5. Colors.
		if ( isset( $input['colors'] ) && is_array( $input['colors'] ) ) {
			$clean['colors'] = ColorManager::sanitize_map( $input['colors'] );
		}

		// 6. Custom Selectors.
		if ( isset( $input['custom_selectors'] ) && is_array( $input['custom_selectors'] ) ) {
			$clean['custom_selectors'] = CustomSelectors::sanitize_list( $input['custom_selectors'] );
		}

		return $clean;
	}

	/**
	 * Sanitize responsive map (default, desktop, tablet, mobile) for an element.
	 *
	 * @param array $device_rules Raw device rules.
	 * @return array
	 */
	public static function sanitize_responsive_typography_map( array $device_rules ) {
		$tiers = array( 'default', 'desktop', 'tablet', 'mobile' );
		$out   = array();

		foreach ( $tiers as $tier ) {
			if ( empty( $device_rules[ $tier ] ) || ! is_array( $device_rules[ $tier ] ) ) {
				continue;
			}
			$clean_rule = self::sanitize_typography_props( $device_rules[ $tier ] );
			if ( ! empty( $clean_rule ) ) {
				$out[ $tier ] = $clean_rule;
			}
		}

		return $out;
	}

	/**
	 * Sanitize individual CSS typography properties against injection.
	 *
	 * @param array $props Raw properties.
	 * @return array
	 */
	public static function sanitize_typography_props( array $props ) {
		$clean = array();

		// Font family name (references Font Library family_name or system stack).
		if ( isset( $props['font_family'] ) && '' !== trim( (string) $props['font_family'] ) ) {
			$family = preg_replace( '/[^a-zA-Z0-9\p{Arabic}\s\-_,\']/u', '', (string) $props['font_family'] );
			$family = trim( (string) $family );
			if ( '' !== $family ) {
				$clean['font_family'] = substr( $family, 0, 140 );
			}
		}

		// Dimensional CSS values: font_size, line_height, letter_spacing.
		foreach ( array( 'font_size', 'line_height', 'letter_spacing' ) as $dim_key ) {
			if ( isset( $props[ $dim_key ] ) && '' !== trim( (string) $props[ $dim_key ] ) ) {
				$val = self::sanitize_css_dimension( (string) $props[ $dim_key ], 'line_height' === $dim_key );
				if ( '' !== $val ) {
					$clean[ $dim_key ] = $val;
				}
			}
		}

		// Font weight (100-900, normal, bold, or variable integer 1..1000).
		if ( isset( $props['font_weight'] ) && '' !== trim( (string) $props['font_weight'] ) ) {
			$weight = strtolower( trim( (string) $props['font_weight'] ) );
			if ( in_array( $weight, array( 'normal', 'bold', 'lighter', 'bolder' ), true ) ) {
				$clean['font_weight'] = $weight;
			} elseif ( preg_match( '/^\d{1,4}$/', $weight ) ) {
				$num = max( 1, min( 1000, (int) $weight ) );
				$clean['font_weight'] = (string) $num;
			}
		}

		// Font style.
		if ( isset( $props['font_style'] ) && '' !== trim( (string) $props['font_style'] ) ) {
			$style = strtolower( trim( (string) $props['font_style'] ) );
			if ( in_array( $style, array( 'normal', 'italic', 'oblique' ), true ) ) {
				$clean['font_style'] = $style;
			}
		}

		// Text decoration.
		if ( isset( $props['text_decoration'] ) && '' !== trim( (string) $props['text_decoration'] ) ) {
			$dec = strtolower( trim( (string) $props['text_decoration'] ) );
			if ( in_array( $dec, array( 'none', 'underline', 'overline', 'line-through' ), true ) ) {
				$clean['text_decoration'] = $dec;
			}
		}

		// Text transform.
		if ( isset( $props['text_transform'] ) && '' !== trim( (string) $props['text_transform'] ) ) {
			$tr = strtolower( trim( (string) $props['text_transform'] ) );
			if ( in_array( $tr, array( 'none', 'uppercase', 'lowercase', 'capitalize' ), true ) ) {
				$clean['text_transform'] = $tr;
			}
		}

		// Variable font axes: wght, wdth, opsz.
		if ( ! empty( $props['variable_axes'] ) && is_array( $props['variable_axes'] ) ) {
			$allowed_axes = array( 'wght', 'wdth', 'opsz' );
			$clean_axes   = array();
			foreach ( $allowed_axes as $axis_tag ) {
				if ( isset( $props['variable_axes'][ $axis_tag ] ) && '' !== (string) $props['variable_axes'][ $axis_tag ] && is_numeric( $props['variable_axes'][ $axis_tag ] ) ) {
					$val = (float) $props['variable_axes'][ $axis_tag ];
					$val = max( 1.0, min( 2000.0, $val ) );
					$clean_axes[ $axis_tag ] = round( $val, 2 );
				}
			}
			if ( ! empty( $clean_axes ) ) {
				$clean['variable_axes'] = $clean_axes;
			}
		}

		return $clean;
	}

	/**
	 * Validate CSS numeric dimension (px, rem, em, %, vw, pt, or unitless for line-height/normal).
	 *
	 * @param string $raw             Raw input value.
	 * @param bool   $allow_unitless  Whether unitless numbers are valid.
	 * @return string
	 */
	public static function sanitize_css_dimension( $raw, $allow_unitless = false ) {
		$raw = strtolower( trim( $raw ) );
		if ( 'normal' === $raw ) {
			return 'normal';
		}
		if ( '0' === $raw ) {
			return '0';
		}
		if ( preg_match( '/^(-?\d+(?:\.\d+)?)(px|rem|em|%|vw|vh|pt|ch)$/', $raw, $m ) ) {
			return $m[1] . $m[2];
		}
		if ( $allow_unitless && preg_match( '/^(\d+(?:\.\d+)?)$/', $raw, $m ) ) {
			return $m[1];
		}
		// If user entered a bare positive number for font-size/letter-spacing, default unit to px.
		if ( ! $allow_unitless && preg_match( '/^(-?\d+(?:\.\d+)?)$/', $raw, $m ) ) {
			return $m[1] . 'px';
		}
		return '';
	}

	/**
	 * Store isolated Preview Draft state for Separate Frontend Live Preview.
	 * Does not modify live production options.
	 *
	 * @param int   $user_id Current admin user ID.
	 * @param array $draft   Draft settings payload.
	 * @return string Preview token.
	 */
	public static function save_preview_draft( $user_id, array $draft ) {
		$sanitized = self::sanitize_settings( $draft );
		$key       = 'khattat_preview_' . (int) $user_id;
		set_transient( $key, $sanitized, 2 * HOUR_IN_SECONDS );
		return wp_create_nonce( 'khattat_frontend_preview_' . (int) $user_id );
	}

	/**
	 * Retrieve isolated Preview Draft state for current admin user.
	 *
	 * @param int $user_id Current admin user ID.
	 * @return array|null
	 */
	public static function get_preview_draft( $user_id ) {
		$draft = get_transient( 'khattat_preview_' . (int) $user_id );
		return is_array( $draft ) ? $draft : null;
	}

	/**
	 * Export complete settings + remote/metadata snapshot as portable array.
	 *
	 * @param array $families Optional font library export metadata (remote fonts).
	 * @return array
	 */
	public static function build_export_package( array $families = array() ) {
		return array(
			'plugin'       => 'khattat',
			'publisher'    => 'A&S Software Development Team',
			'version'      => KHATTAT_VERSION,
			'exported_at'  => gmdate( 'c' ),
			'settings'     => self::get_all(),
			'remote_fonts' => $families,
		);
	}
}
