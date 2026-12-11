<?php
/**
 * Pure-PHP Variable Font Binary & CSS Metadata Inspector.
 *
 * Inspects OpenType/TrueType (SFNT), WOFF 1.0, and WOFF 2.0 binary headers
 * to detect Variable Font capabilities (`fvar` table) and standard axes
 * (`wght`, `wdth`, `opsz`).
 *
 * @package AandsDev\Khattat\Fonts
 */

namespace AandsDev\Khattat\Fonts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariableFontInspector {

	/**
	 * Standard CSS Variable Font axis fallback specifications.
	 *
	 * @return array<string, array{min:float, max:float, default:float, step:float, label:string}>
	 */
	public static function get_standard_axes_defaults() {
		return array(
			'wght' => array(
				'min'     => 100,
				'max'     => 900,
				'default' => 400,
				'step'    => 1,
				'label'   => 'Weight (wght)',
			),
			'wdth' => array(
				'min'     => 75,
				'max'     => 125,
				'default' => 100,
				'step'    => 1,
				'label'   => 'Width (wdth)',
			),
			'opsz' => array(
				'min'     => 8,
				'max'     => 144,
				'default' => 14,
				'step'    => 1,
				'label'   => 'Optical Size (opsz)',
			),
		);
	}

	/**
	 * Inspect binary font contents to determine whether it is a Variable Font
	 * and extract its variation axes (`wght`, `wdth`, `opsz`) whenever readable.
	 *
	 * @param string $binary      Raw font file contents.
	 * @param string $format      Detected format ('woff2', 'woff', 'ttf').
	 * @param array  $css_hints   Optional hints from @font-face (e.g. weight_range => '100 900').
	 * @return array{is_variable:bool, axes:array}
	 */
	public static function inspect_binary( $binary, $format, array $css_hints = array() ) {
		$len = strlen( $binary );
		if ( $len < 44 ) {
			return self::apply_css_hints( false, array(), $css_hints );
		}

		$is_variable = false;
		$axes        = array();

		if ( 'ttf' === $format ) {
			$parsed      = self::inspect_sfnt( $binary );
			$is_variable = $parsed['is_variable'];
			$axes        = $parsed['axes'];
		} elseif ( 'woff' === $format ) {
			$parsed      = self::inspect_woff1( $binary );
			$is_variable = $parsed['is_variable'];
			$axes        = $parsed['axes'];
		} elseif ( 'woff2' === $format ) {
			$parsed      = self::inspect_woff2_directory( $binary );
			$is_variable = $parsed['is_variable'];
			$axes        = $parsed['axes'];
		}

		return self::apply_css_hints( $is_variable, $axes, $css_hints );
	}

	/**
	 * Parse uncompressed SFNT (TTF/OTF) directory and `fvar` table.
	 *
	 * @param string $binary Binary data.
	 * @return array{is_variable:bool, axes:array}
	 */
	private static function inspect_sfnt( $binary ) {
		$len = strlen( $binary );
		if ( $len < 12 ) {
			return array( 'is_variable' => false, 'axes' => array() );
		}

		$header     = unpack( 'Nsfnt/nnumTables', substr( $binary, 0, 6 ) );
		$num_tables = isset( $header['numTables'] ) ? (int) $header['numTables'] : 0;

		if ( $num_tables <= 0 || $num_tables > 128 || $len < 12 + ( $num_tables * 16 ) ) {
			return array( 'is_variable' => false, 'axes' => array() );
		}

		for ( $i = 0; $i < $num_tables; $i++ ) {
			$rec_offset = 12 + ( $i * 16 );
			$tag        = substr( $binary, $rec_offset, 4 );
			if ( 'fvar' === $tag ) {
				$entry  = unpack( 'Ncheck/Noffset/Nlength', substr( $binary, $rec_offset + 4, 12 ) );
				$offset = (int) $entry['offset'];
				$t_len  = (int) $entry['length'];
				if ( $offset > 0 && $t_len >= 16 && ( $offset + $t_len ) <= $len ) {
					$fvar_data = substr( $binary, $offset, $t_len );
					return array(
						'is_variable' => true,
						'axes'        => self::parse_fvar_table( $fvar_data ),
					);
				}
				return array( 'is_variable' => true, 'axes' => array() );
			}
		}

		return array( 'is_variable' => false, 'axes' => array() );
	}

	/**
	 * Parse WOFF 1.0 directory and zlib-decompress `fvar` table if present.
	 *
	 * @param string $binary Binary data.
	 * @return array{is_variable:bool, axes:array}
	 */
	private static function inspect_woff1( $binary ) {
		$len = strlen( $binary );
		if ( $len < 44 ) {
			return array( 'is_variable' => false, 'axes' => array() );
		}

		$header     = unpack( 'Nsig/Nflavor/Nlength/nnumTables', substr( $binary, 0, 14 ) );
		$num_tables = isset( $header['numTables'] ) ? (int) $header['numTables'] : 0;

		if ( $num_tables <= 0 || $num_tables > 128 || $len < 44 + ( $num_tables * 20 ) ) {
			return array( 'is_variable' => false, 'axes' => array() );
		}

		for ( $i = 0; $i < $num_tables; $i++ ) {
			$rec_offset = 44 + ( $i * 20 );
			$tag        = substr( $binary, $rec_offset, 4 );
			if ( 'fvar' === $tag ) {
				$entry    = unpack( 'Noffset/NcompLength/NorigLength', substr( $binary, $rec_offset + 4, 12 ) );
				$offset   = (int) $entry['offset'];
				$comp_len = (int) $entry['compLength'];
				$orig_len = (int) $entry['origLength'];

				if ( $offset > 0 && $comp_len > 0 && ( $offset + $comp_len ) <= $len && $orig_len <= 1048576 ) {
					$raw = substr( $binary, $offset, $comp_len );
					if ( $comp_len < $orig_len && function_exists( 'gzuncompress' ) ) {
						$raw = @gzuncompress( $raw ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}
					if ( is_string( $raw ) && strlen( $raw ) >= 16 ) {
						return array(
							'is_variable' => true,
							'axes'        => self::parse_fvar_table( $raw ),
						);
					}
				}
				return array( 'is_variable' => true, 'axes' => array() );
			}
		}

		return array( 'is_variable' => false, 'axes' => array() );
	}

	/**
	 * Parse WOFF 2.0 table directory (RFC / W3C WOFF2 spec) to detect `fvar` table presence!
	 * In WOFF2 known table tags list, index 49 (0x31) is 'fvar', or index 63 indicates a 4-byte custom tag.
	 *
	 * @param string $binary WOFF2 binary.
	 * @return array{is_variable:bool, axes:array}
	 */
	private static function inspect_woff2_directory( $binary ) {
		$len = strlen( $binary );
		if ( $len < 48 ) {
			return array( 'is_variable' => false, 'axes' => array() );
		}

		$header     = unpack( 'Nsig/Nflavor/Nlength/nnumTables', substr( $binary, 0, 14 ) );
		$num_tables = isset( $header['numTables'] ) ? (int) $header['numTables'] : 0;
		if ( $num_tables <= 0 || $num_tables > 128 ) {
			return array( 'is_variable' => false, 'axes' => array() );
		}

		// W3C WOFF2 §5.1 Known Table Tags: index 39 = 'avar', 43 = 'cvar', 47 = 'fvar', 48 = 'gvar', or 63 = custom 4-byte tag.
		$variation_indices = array( 39, 43, 47, 48 );
		$pos               = 48;

		for ( $i = 0; $i < $num_tables && $pos < $len; $i++ ) {
			$flags     = ord( $binary[ $pos ] );
			$pos++;
			$tag_index = $flags & 0x3F;
			$xform_ver = ( $flags >> 6 ) & 0x03;

			$custom_tag = '';
			if ( 63 === $tag_index ) {
				if ( $pos + 4 > $len ) {
					break;
				}
				$custom_tag = substr( $binary, $pos, 4 );
				$pos       += 4;
			}

			if ( in_array( $tag_index, $variation_indices, true ) || in_array( $custom_tag, array( 'fvar', 'gvar', 'HVAR', 'STAT' ), true ) ) {
				if ( 47 === $tag_index || 48 === $tag_index || in_array( $custom_tag, array( 'fvar', 'gvar', 'STAT' ), true ) ) {
					return array( 'is_variable' => true, 'axes' => array() );
				}
			}

			// Advance past origLength UIntBase128.
			if ( ! self::skip_uint_base128( $binary, $pos, $len ) ) {
				break;
			}

			// glyf (index 10) and loca (index 11) have transformLength when xform_ver == 0; others when xform_ver != 0.
			$is_glyf_or_loca = ( 10 === $tag_index || 11 === $tag_index || 'glyf' === $custom_tag || 'loca' === $custom_tag );
			$has_xform_len   = $is_glyf_or_loca ? ( 0 === $xform_ver ) : ( 0 !== $xform_ver );

			if ( $has_xform_len && ! self::skip_uint_base128( $binary, $pos, $len ) ) {
				break;
			}
		}

		return array( 'is_variable' => false, 'axes' => array() );
	}

	/**
	 * Advance cursor past WOFF2 UIntBase128 encoded integer.
	 *
	 * @param string $binary Binary buffer.
	 * @param int    $pos    Current cursor (by reference).
	 * @param int    $len    Total buffer length.
	 * @return bool
	 */
	private static function skip_uint_base128( $binary, &$pos, $len ) {
		for ( $k = 0; $k < 5; $k++ ) {
			if ( $pos >= $len ) {
				return false;
			}
			$byte = ord( $binary[ $pos ] );
			$pos++;
			if ( ( $byte & 0x80 ) === 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Parse OpenType `fvar` table payload to extract exact variation axis bounds.
	 *
	 * @param string $fvar_data Uncompressed fvar table bytes.
	 * @return array
	 */
	private static function parse_fvar_table( $fvar_data ) {
		$len = strlen( $fvar_data );
		if ( $len < 16 ) {
			return array();
		}

		$hdr = unpack( 'nmajor/nminor/noffsetToAxes/nreserved/naxisCount/naxisSize', substr( $fvar_data, 0, 12 ) );
		if ( 1 !== (int) $hdr['major'] ) {
			return array();
		}

		$axes_offset = (int) $hdr['offsetToAxes'];
		$axis_count  = (int) $hdr['axisCount'];
		$axis_size   = (int) $hdr['axisSize'];

		if ( $axis_count <= 0 || $axis_count > 32 || $axis_size < 20 ) {
			return array();
		}

		$supported = array( 'wght', 'wdth', 'opsz' );
		$defaults  = self::get_standard_axes_defaults();
		$axes      = array();

		for ( $i = 0; $i < $axis_count; $i++ ) {
			$pos = $axes_offset + ( $i * $axis_size );
			if ( $pos + 20 > $len ) {
				break;
			}
			$tag = substr( $fvar_data, $pos, 4 );
			if ( ! in_array( $tag, $supported, true ) ) {
				continue;
			}
			$vals = unpack( 'Nmin/Ndefault/Nmax', substr( $fvar_data, $pos + 4, 12 ) );

			$min_val = self::fixed_16_16_to_float( $vals['min'] );
			$def_val = self::fixed_16_16_to_float( $vals['default'] );
			$max_val = self::fixed_16_16_to_float( $vals['max'] );

			if ( $max_val > $min_val ) {
				$axes[ $tag ] = array(
					'min'     => round( $min_val, 2 ),
					'max'     => round( $max_val, 2 ),
					'default' => round( $def_val, 2 ),
					'step'    => 1,
					'label'   => $defaults[ $tag ]['label'],
				);
			}
		}

		return $axes;
	}

	/**
	 * Convert signed OpenType Fixed 16.16 big-endian unsigned int into float.
	 *
	 * @param int $uint32 Raw 32-bit unsigned integer.
	 * @return float
	 */
	private static function fixed_16_16_to_float( $uint32 ) {
		if ( $uint32 >= 0x80000000 ) {
			$uint32 -= 0x100000000;
		}
		return $uint32 / 65536.0;
	}

	/**
	 * Merge CSS `@font-face` range hints and ensure variable fonts always expose valid standard CSS axis fallbacks.
	 *
	 * @param bool  $is_variable Binary variable flag.
	 * @param array $axes        Parsed axes.
	 * @param array $css_hints   Hints such as weight_range ("100 900") or stretch_range ("75% 125%").
	 * @return array{is_variable:bool, axes:array}
	 */
	public static function apply_css_hints( $is_variable, array $axes, array $css_hints = array() ) {
		$defaults = self::get_standard_axes_defaults();

		if ( ! empty( $css_hints['weight_range'] ) && preg_match( '/^(\d{2,4})\s+(\d{2,4})$/', trim( (string) $css_hints['weight_range'] ), $m ) ) {
			$min = (int) $m[1];
			$max = (int) $m[2];
			if ( $max > $min ) {
				$is_variable = true;
				if ( empty( $axes['wght'] ) ) {
					$axes['wght'] = array(
						'min'     => $min,
						'max'     => $max,
						'default' => max( $min, min( $max, 400 ) ),
						'step'    => 1,
						'label'   => $defaults['wght']['label'],
					);
				}
			}
		}

		if ( ! empty( $css_hints['stretch_range'] ) && preg_match( '/^(\d+(?:\.\d+)?)%?\s+(\d+(?:\.\d+)?)%?$/', trim( (string) $css_hints['stretch_range'] ), $m ) ) {
			$min = (float) $m[1];
			$max = (float) $m[2];
			if ( $max > $min ) {
				$is_variable = true;
				if ( empty( $axes['wdth'] ) ) {
					$axes['wdth'] = array(
						'min'     => $min,
						'max'     => $max,
						'default' => max( $min, min( $max, 100 ) ),
						'step'    => 1,
						'label'   => $defaults['wdth']['label'],
					);
				}
			}
		}

		if ( ! empty( $css_hints['axes'] ) && is_array( $css_hints['axes'] ) ) {
			foreach ( $css_hints['axes'] as $tag => $spec ) {
				if ( isset( $defaults[ $tag ] ) && is_array( $spec ) && isset( $spec['min'], $spec['max'] ) && $spec['max'] > $spec['min'] ) {
					$is_variable  = true;
					$axes[ $tag ] = array(
						'min'     => (float) $spec['min'],
						'max'     => (float) $spec['max'],
						'default' => isset( $spec['default'] ) ? (float) $spec['default'] : $defaults[ $tag ]['default'],
						'step'    => 1,
						'label'   => $defaults[ $tag ]['label'],
					);
				}
			}
		}

		// If binary WOFF2 detected fvar table but Brotli payload wasn't unpacked, populate valid CSS wght fallback.
		if ( $is_variable && empty( $axes ) ) {
			$axes['wght'] = $defaults['wght'];
		}

		return array(
			'is_variable' => (bool) $is_variable,
			'axes'        => $axes,
		);
	}
}
