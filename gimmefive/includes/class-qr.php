<?php
/**
 * Pure-PHP QR Code Model 2 generator (Byte mode, ECC Level M, Versions 1-14) outputting crisp SVG.
 * Zero external API calls or third-party dependencies.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_QR {

	/**
	 * Maximum Byte-mode UTF-8 payload supported by Version 14 at Error Correction Level M.
	 */
	public const MAX_BYTES = 362;

	/**
	 * Version 1-14 specs at Error Correction Level M:
	 * [size, cap, ec_per_block, g1_blocks, g1_data, g2_blocks, g2_data, remainder_bits, alignments]
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const SPECS = array(
		1  => array( 'size' => 21, 'cap' => 14,  'ec' => 10, 'b1' => 1, 'd1' => 16, 'b2' => 0, 'd2' => 0,  'rem' => 0, 'align' => array() ),
		2  => array( 'size' => 25, 'cap' => 26,  'ec' => 16, 'b1' => 1, 'd1' => 28, 'b2' => 0, 'd2' => 0,  'rem' => 7, 'align' => array( 6, 18 ) ),
		3  => array( 'size' => 29, 'cap' => 42,  'ec' => 26, 'b1' => 1, 'd1' => 44, 'b2' => 0, 'd2' => 0,  'rem' => 7, 'align' => array( 6, 22 ) ),
		4  => array( 'size' => 33, 'cap' => 62,  'ec' => 18, 'b1' => 2, 'd1' => 32, 'b2' => 0, 'd2' => 0,  'rem' => 7, 'align' => array( 6, 26 ) ),
		5  => array( 'size' => 37, 'cap' => 84,  'ec' => 24, 'b1' => 2, 'd1' => 43, 'b2' => 0, 'd2' => 0,  'rem' => 7, 'align' => array( 6, 30 ) ),
		6  => array( 'size' => 41, 'cap' => 106, 'ec' => 16, 'b1' => 4, 'd1' => 27, 'b2' => 0, 'd2' => 0,  'rem' => 7, 'align' => array( 6, 34 ) ),
		7  => array( 'size' => 45, 'cap' => 122, 'ec' => 18, 'b1' => 4, 'd1' => 31, 'b2' => 0, 'd2' => 0,  'rem' => 0, 'align' => array( 6, 22, 38 ) ),
		8  => array( 'size' => 49, 'cap' => 152, 'ec' => 22, 'b1' => 2, 'd1' => 38, 'b2' => 2, 'd2' => 39, 'rem' => 0, 'align' => array( 6, 24, 42 ) ),
		9  => array( 'size' => 53, 'cap' => 180, 'ec' => 22, 'b1' => 3, 'd1' => 36, 'b2' => 2, 'd2' => 37, 'rem' => 0, 'align' => array( 6, 26, 46 ) ),
		10 => array( 'size' => 57, 'cap' => 213, 'ec' => 26, 'b1' => 4, 'd1' => 43, 'b2' => 1, 'd2' => 44, 'rem' => 0, 'align' => array( 6, 28, 50 ) ),
		11 => array( 'size' => 61, 'cap' => 251, 'ec' => 30, 'b1' => 1, 'd1' => 50, 'b2' => 4, 'd2' => 51, 'rem' => 0, 'align' => array( 6, 30, 54 ) ),
		12 => array( 'size' => 65, 'cap' => 287, 'ec' => 22, 'b1' => 6, 'd1' => 36, 'b2' => 2, 'd2' => 37, 'rem' => 0, 'align' => array( 6, 32, 58 ) ),
		13 => array( 'size' => 69, 'cap' => 331, 'ec' => 22, 'b1' => 8, 'd1' => 37, 'b2' => 1, 'd2' => 38, 'rem' => 0, 'align' => array( 6, 34, 62 ) ),
		14 => array( 'size' => 73, 'cap' => 362, 'ec' => 24, 'b1' => 4, 'd1' => 40, 'b2' => 5, 'd2' => 41, 'rem' => 3, 'align' => array( 6, 26, 46, 66 ) ),
	);

	/** @var array<int, int> */
	private static array $gf_exp = array();

	/** @var array<int, int> */
	private static array $gf_log = array();

	/**
	 * Check whether a string fits within the supported Version 1-14 QR payload capacity.
	 */
	public static function fits_capacity( string $text ): bool {
		$len = strlen( $text );
		return $len > 0 && $len <= self::MAX_BYTES;
	}

	/**
	 * Generate a crisp standalone SVG QR code string, or empty string if payload exceeds max capacity.
	 */
	public static function generate_svg( string $text, int $pixel_size = 240, string $fg_color = '#111827', string $bg_color = '#ffffff' ): string {
		$matrix = self::encode_matrix( $text );
		if ( empty( $matrix ) ) {
			return '';
		}

		$count  = count( $matrix );
		$margin = 4;
		$total  = $count + ( $margin * 2 );
		$path   = '';

		for ( $y = 0; $y < $count; $y++ ) {
			for ( $x = 0; $x < $count; $x++ ) {
				if ( 1 === $matrix[ $y ][ $x ] ) {
					$px    = $x + $margin;
					$py    = $y + $margin;
					$path .= "M{$px},{$py}h1v1h-1z";
				}
			}
		}

		$fg = sanitize_hex_color( $fg_color ) ?: '#111827';
		$bg = sanitize_hex_color( $bg_color ) ?: '#ffffff';

		return sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" width="%2$d" height="%2$d" shape-rendering="crispEdges" role="img" aria-label="%3$s"><rect width="%1$d" height="%1$d" fill="%4$s"/><path d="%5$s" fill="%6$s"/></svg>',
			$total,
			max( 80, $pixel_size ),
			esc_attr__( 'QR Code for Google Review link', 'gimmefive' ),
			esc_attr( $bg ),
			esc_attr( $path ),
			esc_attr( $fg )
		);
	}

	/**
	 * Build the 2D binary QR module matrix for the input payload, returning empty array if over capacity.
	 *
	 * @return array<int, array<int, int>>
	 */
	public static function encode_matrix( string $text ): array {
		$bytes = array_values( unpack( 'C*', $text ) ?: array() );
		$len   = count( $bytes );
		if ( 0 === $len || $len > self::MAX_BYTES ) {
			return array();
		}

		$version = 0;
		foreach ( self::SPECS as $ver => $spec ) {
			if ( $len <= $spec['cap'] ) {
				$version = $ver;
				break;
			}
		}

		if ( 0 === $version ) {
			return array();
		}

		$spec       = self::SPECS[ $version ];
		$data_total = ( $spec['b1'] * $spec['d1'] ) + ( $spec['b2'] * $spec['d2'] );
		$codewords  = self::encode_data_codewords( $bytes, $version, $data_total );
		$stream     = self::interleave_blocks( $codewords, $spec );

		$size     = $spec['size'];
		$matrix   = array_fill( 0, $size, array_fill( 0, $size, -1 ) );
		$reserved = array_fill( 0, $size, array_fill( 0, $size, false ) );

		self::place_finder_patterns( $matrix, $reserved, $size );
		self::place_alignment_patterns( $matrix, $reserved, $spec['align'] );
		self::place_timing_patterns( $matrix, $reserved, $size );
		self::reserve_format_and_version_areas( $matrix, $reserved, $size, $version );
		self::place_data_bits( $matrix, $reserved, $size, $stream );

		// Select mask pattern (0..7) with the lowest ISO penalty score.
		$best_score  = PHP_INT_MAX;
		$best_matrix = $matrix;

		for ( $mask = 0; $mask < 8; $mask++ ) {
			$candidate = self::apply_mask( $matrix, $reserved, $size, $mask );
			self::write_format_info( $candidate, $size, $mask );
			if ( $version >= 7 ) {
				self::write_version_info( $candidate, $size, $version );
			}
			$score = self::evaluate_penalty( $candidate, $size );
			if ( $score < $best_score ) {
				$best_score  = $score;
				$best_matrix = $candidate;
			}
		}

		return $best_matrix;
	}

	/**
	 * Encode Byte-mode bit stream and pad to required data codeword length.
	 *
	 * @param array<int, int> $bytes Input UTF-8 byte values.
	 * @return array<int, int>
	 */
	private static function encode_data_codewords( array $bytes, int $version, int $data_total ): array {
		$bits = array();
		// Mode indicator: Byte mode = 0100.
		self::push_bits( $bits, 0b0100, 4 );
		// Character count indicator: 8 bits for V1-9, 16 bits for V10+.
		self::push_bits( $bits, count( $bytes ), $version >= 10 ? 16 : 8 );

		foreach ( $bytes as $b ) {
			self::push_bits( $bits, $b, 8 );
		}

		$max_bits = $data_total * 8;
		$term_len = min( 4, $max_bits - count( $bits ) );
		if ( $term_len > 0 ) {
			self::push_bits( $bits, 0, $term_len );
		}

		while ( 0 !== count( $bits ) % 8 ) {
			$bits[] = 0;
		}

		$codewords = array();
		for ( $i = 0, $c = count( $bits ); $i < $c; $i += 8 ) {
			$val = 0;
			for ( $j = 0; $j < 8; $j++ ) {
				$val = ( $val << 1 ) | $bits[ $i + $j ];
			}
			$codewords[] = $val;
		}

		$pad_bytes = array( 0xEC, 0x11 );
		$pad_idx   = 0;
		while ( count( $codewords ) < $data_total ) {
			$codewords[] = $pad_bytes[ $pad_idx % 2 ];
			++$pad_idx;
		}

		return $codewords;
	}

	/**
	 * Split data into RS blocks, compute ECC bytes, and interleave into final bit stream.
	 *
	 * @param array<int, int>      $codewords Data codewords.
	 * @param array<string, mixed> $spec      Version spec.
	 * @return array<int, int>
	 */
	private static function interleave_blocks( array $codewords, array $spec ): array {
		self::init_gf();
		$ec_len = (int) $spec['ec'];
		$gen    = self::rs_generator_poly( $ec_len );

		$data_blocks = array();
		$ec_blocks   = array();
		$offset      = 0;

		for ( $i = 0; $i < $spec['b1']; $i++ ) {
			$blk           = array_slice( $codewords, $offset, $spec['d1'] );
			$offset       += $spec['d1'];
			$data_blocks[] = $blk;
			$ec_blocks[]   = self::rs_compute_ec( $blk, $gen, $ec_len );
		}
		for ( $i = 0; $i < $spec['b2']; $i++ ) {
			$blk           = array_slice( $codewords, $offset, $spec['d2'] );
			$offset       += $spec['d2'];
			$data_blocks[] = $blk;
			$ec_blocks[]   = self::rs_compute_ec( $blk, $gen, $ec_len );
		}

		$final_bytes = array();
		$max_data    = max( $spec['d1'], $spec['d2'] );
		$num_blocks  = count( $data_blocks );

		for ( $col = 0; $col < $max_data; $col++ ) {
			for ( $blk = 0; $blk < $num_blocks; $blk++ ) {
				if ( isset( $data_blocks[ $blk ][ $col ] ) ) {
					$final_bytes[] = $data_blocks[ $blk ][ $col ];
				}
			}
		}

		for ( $col = 0; $col < $ec_len; $col++ ) {
			for ( $blk = 0; $blk < $num_blocks; $blk++ ) {
				$final_bytes[] = $ec_blocks[ $blk ][ $col ];
			}
		}

		$stream = array();
		foreach ( $final_bytes as $byte ) {
			self::push_bits( $stream, $byte, 8 );
		}
		for ( $r = 0; $r < $spec['rem']; $r++ ) {
			$stream[] = 0;
		}

		return $stream;
	}

	/**
	 * Initialize GF(256) exp/log lookup tables with primitive polynomial 0x11D.
	 */
	private static function init_gf(): void {
		if ( ! empty( self::$gf_exp ) ) {
			return;
		}
		$x = 1;
		for ( $i = 0; $i < 255; $i++ ) {
			self::$gf_exp[ $i ] = $x;
			self::$gf_log[ $x ] = $i;
			$x                 <<= 1;
			if ( $x >= 256 ) {
				$x ^= 0x11D;
			}
		}
		for ( $i = 255; $i < 512; $i++ ) {
			self::$gf_exp[ $i ] = self::$gf_exp[ $i - 255 ];
		}
	}

	/**
	 * Multiply two GF(256) elements.
	 */
	private static function gf_mul( int $a, int $b ): int {
		if ( 0 === $a || 0 === $b ) {
			return 0;
		}
		return self::$gf_exp[ self::$gf_log[ $a ] + self::$gf_log[ $b ] ];
	}

	/**
	 * Construct Reed-Solomon generator polynomial of degree $degree.
	 *
	 * @return array<int, int>
	 */
	private static function rs_generator_poly( int $degree ): array {
		$poly = array( 1 );
		for ( $i = 0; $i < $degree; $i++ ) {
			$next = array_fill( 0, count( $poly ) + 1, 0 );
			$root = self::$gf_exp[ $i ];
			foreach ( $poly as $idx => $coeff ) {
				$next[ $idx ]     ^= $coeff;
				$next[ $idx + 1 ] ^= self::gf_mul( $coeff, $root );
			}
			$poly = $next;
		}
		return $poly;
	}

	/**
	 * Compute Reed-Solomon error correction bytes for a single data block.
	 *
	 * @param array<int, int> $data Data block.
	 * @param array<int, int> $gen  Generator polynomial.
	 * @return array<int, int>
	 */
	private static function rs_compute_ec( array $data, array $gen, int $ec_len ): array {
		$msg = array_merge( $data, array_fill( 0, $ec_len, 0 ) );
		$n   = count( $data );

		for ( $i = 0; $i < $n; $i++ ) {
			$factor = $msg[ $i ];
			if ( 0 !== $factor ) {
				for ( $j = 0; $j <= $ec_len; $j++ ) {
					$msg[ $i + $j ] ^= self::gf_mul( $gen[ $j ], $factor );
				}
			}
		}

		return array_slice( $msg, $n );
	}

	/**
	 * Place the 3 corner finder patterns plus 1-module white separators.
	 */
	private static function place_finder_patterns( array &$m, array &$res, int $size ): void {
		$corners = array(
			array( 0, 0 ),
			array( $size - 7, 0 ),
			array( 0, $size - 7 ),
		);
		foreach ( $corners as $c ) {
			list( $ox, $oy ) = $c;
			for ( $dy = -1; $dy <= 7; $dy++ ) {
				for ( $dx = -1; $dx <= 7; $dx++ ) {
					$x = $ox + $dx;
					$y = $oy + $dy;
					if ( $x < 0 || $y < 0 || $x >= $size || $y >= $size ) {
						continue;
					}
					$in_outer = ( $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6 );
					$dark     = false;
					if ( $in_outer ) {
						$dark = ( 0 === $dx || 6 === $dx || 0 === $dy || 6 === $dy || ( $dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4 ) );
					}
					$m[ $y ][ $x ]   = $dark ? 1 : 0;
					$res[ $y ][ $x ] = true;
				}
			}
		}
	}

	/**
	 * Place 5x5 alignment patterns at intersection coordinates avoiding finder areas.
	 *
	 * @param array<int, int> $coords Alignment center coordinates.
	 */
	private static function place_alignment_patterns( array &$m, array &$res, array $coords ): void {
		$count = count( $coords );
		for ( $i = 0; $i < $count; $i++ ) {
			for ( $j = 0; $j < $count; $j++ ) {
				$cx = $coords[ $i ];
				$cy = $coords[ $j ];
				if ( $res[ $cy ][ $cx ] ) {
					continue;
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$dark                          = ( 2 === abs( $dx ) || 2 === abs( $dy ) || ( 0 === $dx && 0 === $dy ) );
						$m[ $cy + $dy ][ $cx + $dx ]   = $dark ? 1 : 0;
						$res[ $cy + $dy ][ $cx + $dx ] = true;
					}
				}
			}
		}
	}

	/**
	 * Place alternating timing patterns along row 6 and column 6.
	 */
	private static function place_timing_patterns( array &$m, array &$res, int $size ): void {
		for ( $i = 8; $i < $size - 8; $i++ ) {
			$bit = ( 0 === $i % 2 ) ? 1 : 0;
			if ( ! $res[6][ $i ] ) {
				$m[6][ $i ]   = $bit;
				$res[6][ $i ] = true;
			}
			if ( ! $res[ $i ][6] ) {
				$m[ $i ][6]   = $bit;
				$res[ $i ][6] = true;
			}
		}
	}

	/**
	 * Reserve format info strips, dark module, and version info blocks (V7+).
	 */
	private static function reserve_format_and_version_areas( array &$m, array &$res, int $size, int $version ): void {
		for ( $i = 0; $i < 9; $i++ ) {
			if ( ! $res[8][ $i ] ) {
				$res[8][ $i ] = true;
				$m[8][ $i ]   = 0;
			}
			if ( ! $res[ $i ][8] ) {
				$res[ $i ][8] = true;
				$m[ $i ][8]   = 0;
			}
		}
		for ( $i = $size - 8; $i < $size; $i++ ) {
			$res[8][ $i ] = true;
			$m[8][ $i ]   = 0;
			$res[ $i ][8] = true;
			$m[ $i ][8]   = 0;
		}
		// Mandatory dark module at (8, 4*version + 9).
		$m[ $size - 8 ][8]   = 1;
		$res[ $size - 8 ][8] = true;

		if ( $version >= 7 ) {
			for ( $i = 0; $i < 6; $i++ ) {
				for ( $j = 0; $j < 3; $j++ ) {
					$res[ $i ][ $size - 11 + $j ] = true;
					$res[ $size - 11 + $j ][ $i ] = true;
				}
			}
		}
	}

	/**
	 * Zigzag data bits upward and downward in 2-column strips, skipping vertical timing column 6.
	 *
	 * @param array<int, int> $stream Encoded bit stream.
	 */
	private static function place_data_bits( array &$m, array $res, int $size, array $stream ): void {
		$bit_idx = 0;
		$total   = count( $stream );
		$upward  = true;

		for ( $x = $size - 1; $x >= 1; $x -= 2 ) {
			if ( 6 === $x ) {
				$x = 5;
			}
			for ( $step = 0; $step < $size; $step++ ) {
				$y = $upward ? ( $size - 1 - $step ) : $step;
				for ( $col = 0; $col < 2; $col++ ) {
					$cx = $x - $col;
					if ( ! $res[ $y ][ $cx ] ) {
						$m[ $y ][ $cx ] = $bit_idx < $total ? $stream[ $bit_idx ] : 0;
						++$bit_idx;
					}
				}
			}
			$upward = ! $upward;
		}
	}

	/**
	 * Apply one of the 8 standard QR mask patterns to non-reserved modules.
	 *
	 * @return array<int, array<int, int>>
	 */
	private static function apply_mask( array $m, array $res, int $size, int $mask ): array {
		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				if ( $res[ $y ][ $x ] ) {
					continue;
				}
				$flip = match ( $mask ) {
					0       => 0 === ( ( $y + $x ) % 2 ),
					1       => 0 === ( $y % 2 ),
					2       => 0 === ( $x % 3 ),
					3       => 0 === ( ( $y + $x ) % 3 ),
					4       => 0 === ( ( intdiv( $y, 2 ) + intdiv( $x, 3 ) ) % 2 ),
					5       => 0 === ( ( ( $y * $x ) % 2 ) + ( ( $y * $x ) % 3 ) ),
					6       => 0 === ( ( ( ( $y * $x ) % 2 ) + ( ( $y * $x ) % 3 ) ) % 2 ),
					default => 0 === ( ( ( ( $y + $x ) % 2 ) + ( ( $y * $x ) % 3 ) ) % 2 ),
				};
				if ( $flip ) {
					$m[ $y ][ $x ] ^= 1;
				}
			}
		}
		return $m;
	}

	/**
	 * Compute and place 15-bit BCH format info for ECC Level M (00) + mask pattern.
	 */
	private static function write_format_info( array &$m, int $size, int $mask ): void {
		$data = ( 0b00 << 3 ) | ( $mask & 0x07 );
		$rem  = $data << 10;
		for ( $i = 14; $i >= 10; $i-- ) {
			if ( ( $rem >> $i ) & 1 ) {
				$rem ^= ( 0x537 << ( $i - 10 ) );
			}
		}
		$fmt = ( ( $data << 10 ) | $rem ) ^ 0x5412;

		for ( $i = 0; $i < 15; $i++ ) {
			$bit = ( $fmt >> $i ) & 1;

			if ( $i < 6 ) {
				$m[ $i ][8] = $bit;
			} elseif ( $i < 8 ) {
				$m[ $i + 1 ][8] = $bit;
			} else {
				$m[ $size - 15 + $i ][8] = $bit;
			}

			if ( $i < 8 ) {
				$m[8][ $size - 1 - $i ] = $bit;
			} elseif ( $i < 9 ) {
				$m[8][ 15 - $i ] = $bit;
			} else {
				$m[8][ 14 - $i ] = $bit;
			}
		}
	}

	/**
	 * Compute and place 18-bit BCH version info for Versions 7-14.
	 */
	private static function write_version_info( array &$m, int $size, int $version ): void {
		$rem = $version << 12;
		for ( $i = 17; $i >= 12; $i-- ) {
			if ( ( $rem >> $i ) & 1 ) {
				$rem ^= ( 0x1F25 << ( $i - 12 ) );
			}
		}
		$ver_bits = ( $version << 12 ) | $rem;

		for ( $i = 0; $i < 18; $i++ ) {
			$bit               = ( $ver_bits >> $i ) & 1;
			$row               = intdiv( $i, 3 );
			$col               = ( $size - 11 ) + ( $i % 3 );
			$m[ $row ][ $col ] = $bit;
			$m[ $col ][ $row ] = $bit;
		}
	}

	/**
	 * Score mask candidate using QR N1..N4 penalty rules.
	 */
	private static function evaluate_penalty( array $m, int $size ): int {
		$penalty = 0;
		$dark    = 0;

		for ( $y = 0; $y < $size; $y++ ) {
			$run_val = $m[ $y ][0];
			$run_len = 1;
			for ( $x = 0; $x < $size; $x++ ) {
				if ( 1 === $m[ $y ][ $x ] ) {
					++$dark;
				}
				if ( $x > 0 ) {
					if ( $m[ $y ][ $x ] === $run_val ) {
						++$run_len;
					} else {
						if ( $run_len >= 5 ) {
							$penalty += 3 + ( $run_len - 5 );
						}
						$run_val = $m[ $y ][ $x ];
						$run_len = 1;
					}
				}
			}
			if ( $run_len >= 5 ) {
				$penalty += 3 + ( $run_len - 5 );
			}
		}

		for ( $x = 0; $x < $size; $x++ ) {
			$run_val = $m[0][ $x ];
			$run_len = 1;
			for ( $y = 1; $y < $size; $y++ ) {
				if ( $m[ $y ][ $x ] === $run_val ) {
					++$run_len;
				} else {
					if ( $run_len >= 5 ) {
						$penalty += 3 + ( $run_len - 5 );
					}
					$run_val = $m[ $y ][ $x ];
					$run_len = 1;
				}
			}
			if ( $run_len >= 5 ) {
				$penalty += 3 + ( $run_len - 5 );
			}
		}

		for ( $y = 0; $y < $size - 1; $y++ ) {
			for ( $x = 0; $x < $size - 1; $x++ ) {
				$v = $m[ $y ][ $x ];
				if ( $v === $m[ $y ][ $x + 1 ] && $v === $m[ $y + 1 ][ $x ] && $v === $m[ $y + 1 ][ $x + 1 ] ) {
					$penalty += 3;
				}
			}
		}

		$percent  = ( $dark * 100 ) / ( $size * $size );
		$penalty += (int) ( abs( $percent - 50 ) / 5 ) * 10;

		return $penalty;
	}

	/**
	 * Append MSB-first integer bits onto a bit array.
	 *
	 * @param array<int, int> $bits Bit buffer.
	 */
	private static function push_bits( array &$bits, int $val, int $len ): void {
		for ( $i = $len - 1; $i >= 0; $i-- ) {
			$bits[] = ( $val >> $i ) & 1;
		}
	}
}
