<?php
/**
 * Safe CSS Selector to DOMXPath Matcher for Used vs Defined Font Evidence Analysis.
 *
 * Evaluates whether CSS rules referencing a `font-family` actually match elements
 * present in the static HTML DOMDocument.
 *
 * @package AandsDev\Khattat\Extractor
 */

namespace AandsDev\Khattat\Extractor;

use DOMDocument;
use DOMXPath;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DomSelectorMatcher {

	/**
	 * Evaluate a comma-separated CSS selector list against a DOMXPath instance.
	 *
	 * @param DOMXPath $xpath         Loaded page DOMXPath.
	 * @param string   $selector_list Raw CSS selector group (e.g. "h1, .hero-title, #main > p").
	 * @return array{matched:bool, count:int, matched_selectors:string[]}
	 */
	public static function match_selector_list( DOMXPath $xpath, $selector_list ) {
		$selectors         = self::split_comma_selectors( $selector_list );
		$total_count       = 0;
		$matched_selectors = array();

		foreach ( $selectors as $raw_sel ) {
			$raw_sel = trim( $raw_sel );
			if ( '' === $raw_sel || strpos( $raw_sel, '@' ) === 0 ) {
				continue;
			}

			$xpath_expr = self::css_to_xpath( $raw_sel );
			if ( '' === $xpath_expr ) {
				continue;
			}

			$nodes = @$xpath->query( $xpath_expr ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false !== $nodes && $nodes->length > 0 ) {
				$total_count        += $nodes->length;
				$matched_selectors[] = $raw_sel;
			}
		}

		return array(
			'matched'           => $total_count > 0,
			'count'             => $total_count,
			'matched_selectors' => array_slice( array_values( array_unique( $matched_selectors ) ), 0, 6 ),
		);
	}

	/**
	 * Split comma-separated selectors while ignoring commas inside parentheses or brackets.
	 *
	 * @param string $selector_list Raw selector group.
	 * @return string[]
	 */
	private static function split_comma_selectors( $selector_list ) {
		$parts = array();
		$buf   = '';
		$depth = 0;
		$len   = strlen( $selector_list );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $selector_list[ $i ];
			if ( '(' === $ch || '[' === $ch ) {
				$depth++;
			} elseif ( ')' === $ch || ']' === $ch ) {
				$depth = max( 0, $depth - 1 );
			} elseif ( ',' === $ch && 0 === $depth ) {
				$parts[] = trim( $buf );
				$buf     = '';
				continue;
			}
			$buf .= $ch;
		}

		if ( '' !== trim( $buf ) ) {
			$parts[] = trim( $buf );
		}

		return array_slice( $parts, 0, 25 );
	}

	/**
	 * Convert a standard CSS selector into a safe DOMXPath query for static DOM presence verification.
	 * Strips stateful pseudo-classes/pseudo-elements (:hover, :focus, ::before, ::after) so rules
	 * targeting interactive or pseudo states of existing DOM elements are accurately linked to their host element.
	 *
	 * @param string $selector Single CSS selector.
	 * @return string XPath query or empty string if unsupported.
	 */
	public static function css_to_xpath( $selector ) {
		$selector = trim( $selector );
		if ( '' === $selector || strlen( $selector ) > 240 ) {
			return '';
		}

		// Unwrap :where(x) / :is(x) when simple single argument.
		$selector = preg_replace( '/:(?:where|is)\(([^(),]+)\)/i', '$1', $selector );

		// Strip :not(...) predicates and pseudo-elements/pseudo-classes to test host element presence.
		$selector = preg_replace( '/:not\([^)]*\)/i', '', (string) $selector );
		$selector = preg_replace( '/::?[a-zA-Z\-]+(?:\([^)]*\))?/', '', (string) $selector );
		$selector = trim( preg_replace( '/\s+/', ' ', (string) $selector ) );

		if ( '' === $selector ) {
			return '';
		}

		// Normalize combinators '>', '+', '~'.
		$selector = preg_replace( '/\s*([>+~])\s*/', ' $1 ', $selector );
		$tokens   = explode( ' ', trim( (string) $selector ) );

		$xpath         = '//';
		$next_relation = '';

		foreach ( $tokens as $token ) {
			$token = trim( $token );
			if ( '' === $token ) {
				continue;
			}

			if ( '>' === $token ) {
				$next_relation = '/';
				continue;
			}
			if ( '+' === $token ) {
				$next_relation = '/following-sibling::*[1]/self::';
				continue;
			}
			if ( '~' === $token ) {
				$next_relation = '/following-sibling::';
				continue;
			}

			$compound = self::compile_compound_token( $token );
			if ( '' === $compound ) {
				return '';
			}

			if ( '//' === $xpath ) {
				$xpath .= $compound;
			} elseif ( '' !== $next_relation ) {
				$xpath        .= $next_relation . $compound;
				$next_relation = '';
			} else {
				$xpath .= '//' . $compound;
			}
		}

		// Reject trailing dangling combinator.
		if ( '' !== $next_relation || '//' === $xpath ) {
			return '';
		}

		return $xpath;
	}

	/**
	 * Compile a single compound selector token (e.g. `div#main.content.rtl[dir="rtl"]`) into XPath node test.
	 *
	 * @param string $token Compound token.
	 * @return string
	 */
	private static function compile_compound_token( $token ) {
		$tag        = '*';
		$predicates = array();

		// Extract attribute selectors [attr] or [attr="val"].
		if ( strpos( $token, '[' ) !== false ) {
			$token = preg_replace_callback(
				'/\[([a-zA-Z0-9_\-:]+)(?:([~|^$*]?=)\s*[\'"]?([^\'"\]]*)[\'"]?)?\]/',
				static function ( $m ) use ( &$predicates ) {
					$attr = $m[1];
					if ( ! preg_match( '/^[a-zA-Z_][a-zA-Z0-9_\-:.]*$/', $attr ) ) {
						return '';
					}
					if ( empty( $m[2] ) ) {
						$predicates[] = '@' . $attr;
					} else {
						$val = str_replace( "'", '', $m[3] ?? '' );
						$op  = $m[2];
						if ( '=' === $op ) {
							$predicates[] = "@{$attr}='{$val}'";
						} elseif ( '*=' === $op ) {
							$predicates[] = "contains(@{$attr}, '{$val}')";
						} elseif ( '^=' === $op ) {
							$predicates[] = "starts-with(@{$attr}, '{$val}')";
						} else {
							$predicates[] = "contains(concat(' ', normalize-space(@{$attr}), ' '), ' {$val} ')";
						}
					}
					return '';
				},
				$token
			);
		}

		$token = trim( (string) $token );
		if ( '' === $token && ! empty( $predicates ) ) {
			return '*[' . implode( ' and ', $predicates ) . ']';
		}

		// Match optional tag name at start.
		if ( preg_match( '/^([a-zA-Z][a-zA-Z0-9\-]*|\*)/', $token, $tm ) ) {
			$tag   = strtolower( $tm[1] );
			$token = substr( $token, strlen( $tm[1] ) );
		}

		// Match #id and .class qualifiers.
		if ( '' !== $token ) {
			if ( ! preg_match_all( '/([#.])([a-zA-Z0-9_\-\x80-\xFF]+)/', $token, $qm, PREG_SET_ORDER ) ) {
				return '';
			}
			foreach ( $qm as $q ) {
				$ident = $q[2];
				if ( '#' === $q[1] ) {
					$predicates[] = "@id='{$ident}'";
				} elseif ( '.' === $q[1] ) {
					$predicates[] = "contains(concat(' ', normalize-space(@class), ' '), ' {$ident} ')";
				}
			}
		}

		if ( empty( $predicates ) ) {
			return $tag;
		}

		return $tag . '[' . implode( ' and ', $predicates ) . ']';
	}

	/**
	 * Extract inline style="...font-family:..." references directly from DOM elements.
	 *
	 * @param DOMXPath $xpath DOMXPath instance.
	 * @return array<string, array{count:int, sample_tags:string[]}> Map of lowercase family => evidence.
	 */
	public static function extract_inline_dom_fonts( DOMXPath $xpath ) {
		$found = array();
		$nodes = @$xpath->query( '//*[@style]' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $nodes ) {
			return $found;
		}

		foreach ( $nodes as $node ) {
			$style_attr = (string) $node->getAttribute( 'style' );
			if ( stripos( $style_attr, 'font' ) === false ) {
				continue;
			}
			$families = FontExtractor::extract_families_from_declarations( $style_attr, array() );
			foreach ( $families as $fam ) {
				$key = strtolower( $fam );
				if ( ! isset( $found[ $key ] ) ) {
					$found[ $key ] = array(
						'family'      => $fam,
						'count'       => 0,
						'sample_tags' => array(),
					);
				}
				$found[ $key ]['count']++;
				$tag_desc = '<' . strtolower( $node->nodeName ) . ' style="...">';
				if ( count( $found[ $key ]['sample_tags'] ) < 4 && ! in_array( $tag_desc, $found[ $key ]['sample_tags'], true ) ) {
					$found[ $key ]['sample_tags'][] = $tag_desc;
				}
			}
		}

		return $found;
	}
}
