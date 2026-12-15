<?php
/**
 * Code128
 *
 * @package EXT_SIA\Services\Labels
 */

namespace EXT_SIA\Services\Labels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Code 128 barcode encoder (ISO/IEC 15417) for stock labels.
 *
 * Code set B covers printable ASCII (space to "~"). A code made only of
 * digits uses code set C (two digits per symbol), so GTINs stay short; an
 * odd digit count ends with one digit in set B. The result is a list of
 * bar and space widths in modules, starting with a bar, from the start
 * symbol to the stop symbol (quiet zones not included).
 *
 * @since 1.0.0
 */
class Code128 {

	/**
	 * Bar and space widths of every symbol value 0–106 (106 = stop).
	 *
	 * Kept ten to a line, as in the ISO/IEC 15417 table, so it can be checked
	 * against the standard by eye.
	 */
	// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine
	const PATTERNS = array(
		'212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
		'221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
		'221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
		'212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
		'231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
		'231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
		'314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
		'112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
		'111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
		'214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
		'114131', '311141', '411131', '211412', '211214', '211232', '2331112',
	);
	// phpcs:enable WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine

	const START_B = 104;
	const START_C = 105;
	const CODE_B  = 100;
	const STOP    = 106;

	/**
	 * Whether a text can be encoded (printable ASCII only, not empty).
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function canEncode( $text ) {
		return is_string( $text ) && '' !== $text && 1 === preg_match( '/^[\x20-\x7E]+$/', $text );
	}

	/**
	 * Symbol values of a text: start symbol, data, check symbol, stop.
	 *
	 * @param string $text Printable ASCII text.
	 * @return int[] Empty when the text cannot be encoded.
	 */
	public static function values( $text ) {
		if ( ! self::canEncode( $text ) ) {
			return array();
		}
		$values = array();
		$len    = strlen( $text );
		if ( $len >= 4 && ctype_digit( $text ) ) {
			$values[] = self::START_C;
			$pairs    = $len - ( $len % 2 );
			for ( $i = 0; $i < $pairs; $i += 2 ) {
				$values[] = (int) substr( $text, $i, 2 );
			}
			if ( $len % 2 ) {
				$values[] = self::CODE_B;
				$values[] = ord( $text[ $len - 1 ] ) - 32;
			}
		} else {
			$values[] = self::START_B;
			for ( $i = 0; $i < $len; $i++ ) {
				$values[] = ord( $text[ $i ] ) - 32;
			}
		}
		$sum = $values[0];
		$n   = count( $values );
		for ( $i = 1; $i < $n; $i++ ) {
			$sum += $values[ $i ] * $i;
		}
		$values[] = $sum % 103;
		$values[] = self::STOP;
		return $values;
	}

	/**
	 * Bar and space widths in modules, starting with a bar.
	 *
	 * @param string $text Printable ASCII text.
	 * @return int[] Empty when the text cannot be encoded.
	 */
	public static function widths( $text ) {
		$widths = array();
		foreach ( self::values( $text ) as $value ) {
			foreach ( str_split( self::PATTERNS[ $value ] ) as $width ) {
				$widths[] = (int) $width;
			}
		}
		return $widths;
	}

	/**
	 * The barcode as SVG, one unit per module, with quiet zones of 10 modules.
	 *
	 * @param string $text   Printable ASCII text.
	 * @param int    $height Bar height in modules.
	 * @return string Empty when the text cannot be encoded.
	 */
	public static function svg( $text, $height = 50 ) {
		$widths = self::widths( $text );
		if ( ! $widths ) {
			return '';
		}
		$x     = 10;
		$rects = '';
		foreach ( $widths as $i => $width ) {
			if ( 0 === $i % 2 ) {
				$rects .= '<rect x="' . $x . '" y="0" width="' . $width . '" height="' . (int) $height . '"/>';
			}
			$x += $width;
		}
		$total = $x + 10;
		return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $total . '" height="' . (int) $height . '" viewBox="0 0 ' . $total . ' ' . (int) $height . '" shape-rendering="crispEdges"><rect x="0" y="0" width="' . $total . '" height="' . (int) $height . '" fill="#fff"/><g fill="#000">' . $rects . '</g></svg>';
	}

	/**
	 * Width in modules including both quiet zones.
	 *
	 * @param string $text Printable ASCII text.
	 * @return int 0 when the text cannot be encoded.
	 */
	public static function modules( $text ) {
		$widths = self::widths( $text );
		return $widths ? array_sum( $widths ) + 20 : 0;
	}
}
