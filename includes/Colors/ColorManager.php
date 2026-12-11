<?php
/**
 * Dedicated Color Management System & CSS Color Value Validator.
 *
 * Supports HEX (#rgb, #rgba, #rrggbb, #rrggbbaa), rgb(), rgba(), hsl(), hsla(),
 * and safe standard CSS color keywords while preventing CSS injection.
 *
 * @package AandsDev\Khattat\Colors
 */

namespace AandsDev\Khattat\Colors;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ColorManager {

	/**
	 * Default color configuration keys (empty string means keep theme color).
	 *
	 * @return array<string, string>
	 */
	public static function get_defaults() {
		return array(
			'text'                 => '',
			'headings'             => '',
			'h1'                   => '',
			'h2'                   => '',
			'h3'                   => '',
			'h4'                   => '',
			'h5'                   => '',
			'h6'                   => '',
			'paragraphs'           => '',
			'links'                => '',
			'links_hover'          => '',
			'buttons_text'         => '',
			'buttons_bg'           => '',
			'buttons_border'       => '',
			'buttons_hover_text'   => '',
			'buttons_hover_bg'     => '',
			'buttons_hover_border' => '',
			'buttons_focus_text'   => '',
			'buttons_focus_bg'     => '',
			'buttons_focus_border' => '',
			'background'           => '',
			'border'               => '',
		);
	}

	/**
	 * Human-readable metadata for Color UI panels.
	 *
	 * @return array
	 */
	public static function get_fields_schema() {
		return array(
			'content' => array(
				'title'  => __( 'رنگ متون و تیترها', 'khattat' ),
				'fields' => array(
					'text'       => __( 'رنگ متن عمومی (Body)', 'khattat' ),
					'paragraphs' => __( 'رنگ پاراگراف‌ها (Paragraphs)', 'khattat' ),
					'headings'   => __( 'رنگ کلی همه تیترها (H1-H6)', 'khattat' ),
					'h1'         => __( 'رنگ اختصاصی H1', 'khattat' ),
					'h2'         => __( 'رنگ اختصاصی H2', 'khattat' ),
					'h3'         => __( 'رنگ اختصاصی H3', 'khattat' ),
					'h4'         => __( 'رنگ اختصاصی H4', 'khattat' ),
					'h5'         => __( 'رنگ اختصاصی H5', 'khattat' ),
					'h6'         => __( 'رنگ اختصاصی H6', 'khattat' ),
				),
			),
			'links'   => array(
				'title'  => __( 'رنگ لینک‌ها', 'khattat' ),
				'fields' => array(
					'links'       => __( 'رنگ عادی لینک‌ها', 'khattat' ),
					'links_hover' => __( 'رنگ Hover لینک‌ها', 'khattat' ),
				),
			),
			'buttons' => array(
				'title'  => __( 'رنگ دکمه‌ها (Normal / Hover / Focus)', 'khattat' ),
				'fields' => array(
					'buttons_text'         => __( 'رنگ متن دکمه‌ها', 'khattat' ),
					'buttons_bg'           => __( 'رنگ پس‌زمینه دکمه‌ها', 'khattat' ),
					'buttons_border'       => __( 'رنگ کادر (Border) دکمه‌ها', 'khattat' ),
					'buttons_hover_text'   => __( 'رنگ متن دکمه‌ها (Hover)', 'khattat' ),
					'buttons_hover_bg'     => __( 'رنگ پس‌زمینه دکمه‌ها (Hover)', 'khattat' ),
					'buttons_hover_border' => __( 'رنگ کادر دکمه‌ها (Hover)', 'khattat' ),
					'buttons_focus_text'   => __( 'رنگ متن دکمه‌ها (Focus)', 'khattat' ),
					'buttons_focus_bg'     => __( 'رنگ پس‌زمینه دکمه‌ها (Focus)', 'khattat' ),
					'buttons_focus_border' => __( 'رنگ کادر دکمه‌ها (Focus)', 'khattat' ),
				),
			),
			'surface' => array(
				'title'  => __( 'پس‌زمینه و کادر عمومی', 'khattat' ),
				'fields' => array(
					'background' => __( 'رنگ پس‌زمینه صفحه (Body Background)', 'khattat' ),
					'border'     => __( 'رنگ کادر عناصر و جداول (Border)', 'khattat' ),
				),
			),
		);
	}

	/**
	 * Sanitize entire color map against get_defaults() keys.
	 *
	 * @param array $raw Raw color input map.
	 * @return array<string, string>
	 */
	public static function sanitize_map( array $raw ) {
		$defaults = self::get_defaults();
		$clean    = $defaults;

		foreach ( array_keys( $defaults ) as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$clean[ $key ] = self::sanitize_color( (string) $raw[ $key ] );
			}
		}

		return $clean;
	}

	/**
	 * Validate a single CSS color expression (HEX, RGB, RGBA, HSL, HSLA, safe keywords).
	 *
	 * @param string $value Raw color string.
	 * @return string Validated CSS color or empty string.
	 */
	public static function sanitize_color( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}

		// 1. HEX (#RGB, #RGBA, #RRGGBB, #RRGGBBAA).
		if ( preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $value ) ) {
			return strtolower( $value );
		}

		// 2. rgb() / rgba() (both comma and modern space/slash syntax).
		if ( preg_match( '/^rgba?\(\s*(\d{1,3}%?)\s*(?:,|\s)\s*(\d{1,3}%?)\s*(?:,|\s)\s*(\d{1,3}%?)(?:\s*(?:,|\/)\s*(0|1|0?\.\d+|\d{1,3}%))?\s*\)$/i', $value ) ) {
			return strtolower( preg_replace( '/\s+/', ' ', $value ) );
		}

		// 3. hsl() / hsla().
		if ( preg_match( '/^hsla?\(\s*(\d{1,3}(?:\.\d+)?(?:deg|rad|turn)?)\s*(?:,|\s)\s*(\d{1,3}(?:\.\d+)?%)\s*(?:,|\s)\s*(\d{1,3}(?:\.\d+)?%)(?:\s*(?:,|\/)\s*(0|1|0?\.\d+|\d{1,3}%))?\s*\)$/i', $value ) ) {
			return strtolower( preg_replace( '/\s+/', ' ', $value ) );
		}

		// 4. Safe standard CSS color keywords.
		$keywords = array(
			'transparent',
			'currentcolor',
			'inherit',
			'black',
			'white',
			'gray',
			'grey',
			'silver',
			'red',
			'blue',
			'green',
			'yellow',
			'orange',
			'purple',
			'navy',
			'teal',
			'maroon',
			'olive',
			'aqua',
			'fuchsia',
		);

		$lower = strtolower( $value );
		if ( in_array( $lower, $keywords, true ) ) {
			return 'currentcolor' === $lower ? 'currentColor' : $lower;
		}

		return '';
	}
}
