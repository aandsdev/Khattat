<?php
/**
 * Responsive Typography Breakpoints Manager (Default, Desktop, Tablet, Mobile).
 *
 * @package AandsDev\Khattat\Responsive
 */

namespace AandsDev\Khattat\Responsive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Breakpoints {

	/**
	 * Default logical breakpoints:
	 * - Mobile: up to 767px
	 * - Tablet: 768px to 1024px
	 * - Desktop: 1025px and up
	 *
	 * @return array{desktop_min:int, tablet_min:int, tablet_max:int, mobile_max:int}
	 */
	public static function get_defaults() {
		return array(
			'desktop_min' => 1025,
			'tablet_min'  => 768,
			'tablet_max'  => 1024,
			'mobile_max'  => 767,
		);
	}

	/**
	 * Validate and normalize user-configured responsive breakpoints so ranges never invert.
	 *
	 * @param array $input Raw breakpoint fields.
	 * @return array{desktop_min:int, tablet_min:int, tablet_max:int, mobile_max:int}
	 */
	public static function sanitize( array $input ) {
		$defaults   = self::get_defaults();
		$mobile_max = isset( $input['mobile_max'] ) ? max( 320, min( 959, (int) $input['mobile_max'] ) ) : $defaults['mobile_max'];
		$tablet_max = isset( $input['tablet_max'] ) ? max( $mobile_max + 2, min( 1600, (int) $input['tablet_max'] ) ) : max( $mobile_max + 2, $defaults['tablet_max'] );

		$tablet_min  = $mobile_max + 1;
		$desktop_min = $tablet_max + 1;

		return array(
			'desktop_min' => $desktop_min,
			'tablet_min'  => $tablet_min,
			'tablet_max'  => $tablet_max,
			'mobile_max'  => $mobile_max,
		);
	}

	/**
	 * Build `@media` query expressions for desktop, tablet, and mobile tiers.
	 * `default` applies globally without a `@media` wrapper so any missing device property
	 * naturally inherits the Default base value via standard CSS cascade.
	 *
	 * @param array $bp Sanitized breakpoint numbers.
	 * @return array{desktop:string, tablet:string, mobile:string}
	 */
	public static function get_media_queries( array $bp ) {
		$bp = self::sanitize( $bp );
		return array(
			'desktop' => sprintf( '@media (min-width: %dpx)', $bp['desktop_min'] ),
			'tablet'  => sprintf( '@media (min-width: %dpx) and (max-width: %dpx)', $bp['tablet_min'], $bp['tablet_max'] ),
			'mobile'  => sprintf( '@media (max-width: %dpx)', $bp['mobile_max'] ),
		);
	}
}
