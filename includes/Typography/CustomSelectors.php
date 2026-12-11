<?php
/**
 * Structured Custom CSS Selectors Manager (Normal, Hover, Focus states + Responsive Typography & Colors).
 *
 * Strictly prevents free-form CSS code injection while letting users style any custom selector
 * through Khattat's structured fields.
 *
 * @package AandsDev\Khattat\Typography
 */

namespace AandsDev\Khattat\Typography;

use AandsDev\Khattat\Colors\ColorManager;
use AandsDev\Khattat\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CustomSelectors {

	const MAX_SELECTORS = 100;

	/**
	 * Sanitize list of user-defined Custom Selector items.
	 *
	 * @param array $raw_list Raw array of custom selector objects.
	 * @return array
	 */
	public static function sanitize_list( array $raw_list ) {
		$clean = array();
		$count = 0;

		foreach ( $raw_list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( $count >= self::MAX_SELECTORS ) {
				break;
			}

			$selector = self::sanitize_selector_expression( $item['selector'] ?? '' );
			if ( '' === $selector ) {
				continue;
			}

			$id = ! empty( $item['id'] ) ? preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $item['id'] ) : '';
			if ( '' === $id ) {
				$id = 'cs_' . substr( md5( $selector . wp_rand() ), 0, 10 );
			}

			$label        = isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '';
			$enabled      = isset( $item['enabled'] ) ? (bool) $item['enabled'] : true;
			$preview_text = isset( $item['preview_text'] ) ? sanitize_text_field( $item['preview_text'] ) : '';

			$typography = isset( $item['typography'] ) && is_array( $item['typography'] )
				? Settings::sanitize_responsive_typography_map( $item['typography'] )
				: array();

			$normal_colors = self::sanitize_state_props( $item['colors'] ?? array() );
			$hover_props   = self::sanitize_state_props( $item['hover'] ?? array(), true );
			$focus_props   = self::sanitize_state_props( $item['focus'] ?? array(), true );

			$clean[] = array(
				'id'           => $id,
				'label'        => $label,
				'selector'     => $selector,
				'enabled'      => $enabled,
				'preview_text' => $preview_text,
				'typography'   => $typography,
				'colors'       => $normal_colors,
				'hover'        => $hover_props,
				'focus'        => $focus_props,
			);
			$count++;
		}

		return $clean;
	}

	/**
	 * Validate a CSS selector expression against CSS rule/HTML injection.
	 * Disallows `{`, `}`, `;`, `@`, `<`, `>`, `\`, comments, and url() expressions.
	 *
	 * @param string $selector Raw CSS selector.
	 * @return string Safe CSS selector or empty string.
	 */
	public static function sanitize_selector_expression( $selector ) {
		$selector = wp_strip_all_tags( (string) $selector );
		$selector = preg_replace( '#/\*.*?\*/#s', '', $selector );
		$selector = trim( (string) $selector );

		if ( '' === $selector || strlen( $selector ) > 280 ) {
			return '';
		}

		// Block CSS declaration delimiters, @-rules, backslashes, HTML angle brackets (note '>' child combinator is allowed when surrounded by valid tokens, so block '</' or '<').
		if ( preg_match( '/[\{\};@\\\\<]/', $selector ) || stripos( $selector, 'url(' ) !== false || stripos( $selector, 'expression(' ) !== false ) {
			return '';
		}

		// Ensure balanced brackets and parentheses.
		if ( substr_count( $selector, '[' ) !== substr_count( $selector, ']' ) ) {
			return '';
		}
		if ( substr_count( $selector, '(' ) !== substr_count( $selector, ')' ) ) {
			return '';
		}

		// Never allow targeting wp-admin or #wpadminbar so WordPress Admin UI remains untouched!
		if ( preg_match( '/(#wpadminbar|\.wp-admin|wp-toolbar)/i', $selector ) ) {
			return '';
		}

		return preg_replace( '/\s+/', ' ', $selector );
	}

	/**
	 * Sanitize Color & interactive state properties (color, background_color, border_color, text_decoration).
	 *
	 * @param mixed $raw              Raw state properties.
	 * @param bool  $allow_decoration Allow text_decoration override on hover/focus.
	 * @return array
	 */
	private static function sanitize_state_props( $raw, $allow_decoration = false ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out = array();
		foreach ( array( 'color', 'background_color', 'border_color' ) as $ckey ) {
			if ( ! empty( $raw[ $ckey ] ) ) {
				$c = ColorManager::sanitize_color( (string) $raw[ $ckey ] );
				if ( '' !== $c ) {
					$out[ $ckey ] = $c;
				}
			}
		}

		if ( $allow_decoration && ! empty( $raw['text_decoration'] ) ) {
			$dec = strtolower( trim( (string) $raw['text_decoration'] ) );
			if ( in_array( $dec, array( 'none', 'underline', 'overline', 'line-through' ), true ) ) {
				$out['text_decoration'] = $dec;
			}
		}

		return $out;
	}
}
