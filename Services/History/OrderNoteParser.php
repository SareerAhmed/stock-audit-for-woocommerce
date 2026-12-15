<?php
/**
 * Stock movements from order notes
 *
 * @package EXT_SIA\Services\History
 */

namespace EXT_SIA\Services\History;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OrderNoteParser
 *
 * Reads the stock changes WooCommerce wrote into an order's notes
 * (VERIFY-NOTES M12) without relying on the translated words: an item is
 * "{name} ({from}→{to})" or "{name} – {from}→{to}", a refund restock is
 * "… #{product id} … {old} … {new} …". The direction comes from the
 * numbers. When a note cannot be read for an item, the caller falls back
 * to the order items.
 *
 * @package EXT_SIA
 * @subpackage Services\History
 * @since 1.0.0
 */
class OrderNoteParser {

	/**
	 * Arrow forms WooCommerce stores (entity or character).
	 */
	const ARROWS = '(?:&rarr;|→|->)';

	/**
	 * A number as WooCommerce prints stock.
	 */
	const NUMBER = '(-?\d+(?:[.,]\d+)?)';

	/**
	 * Changes in one note for the given names.
	 *
	 * @param string   $text  Note content.
	 * @param string[] $names Names to look for (product and item names).
	 * @return array<int, array<string, mixed>> each: from, to (floats), at (offset in text).
	 */
	public static function itemChanges( $text, array $names ) {
		$text = wp_specialchars_decode( (string) $text, ENT_QUOTES );
		$text = str_replace( array( '&ndash;', '–' ), '-', $text );
		$out  = array();
		foreach ( array_unique( array_filter( array_map( 'strval', $names ) ) ) as $name ) {
			$name    = str_replace( array( '&ndash;', '–' ), '-', wp_specialchars_decode( $name, ENT_QUOTES ) );
			$pattern = '/(?:^|[:,]\s*)' . preg_quote( $name, '/' ) . '\s*(?:\(\s*' . self::NUMBER . '\s*' . self::ARROWS . '\s*' . self::NUMBER . '\s*\)|-\s*' . self::NUMBER . '\s*' . self::ARROWS . '\s*' . self::NUMBER . ')/u';
			if ( preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches as $m ) {
					$from            = '' !== $m[1][0] ? $m[1][0] : $m[3][0];
					$to              = '' !== $m[1][0] ? $m[2][0] : $m[4][0];
					$out[ $m[0][1] ] = array(
						'from' => self::number( $from ),
						'to'   => self::number( $to ),
						'at'   => $m[0][1],
					);
				}
			}
			if ( $out ) {
				break; // The first name that matches wins; others would match the same text.
			}
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * A refund restock note for a product: "Item #{id} stock increased from
	 * {old} to {new}." in any language.
	 *
	 * @param string $text       Note content.
	 * @param int    $product_id Product id.
	 * @return array<string, mixed>|null from, to.
	 */
	public static function refundChange( $text, $product_id ) {
		$text = wp_specialchars_decode( (string) $text, ENT_QUOTES );
		if ( ! preg_match( '/#' . (int) $product_id . '(?!\d)(.*)$/su', $text, $m ) ) {
			return null;
		}
		if ( strpos( $m[1], '#' ) !== false || ! preg_match_all( '/' . self::NUMBER . '/', $m[1], $numbers ) || count( $numbers[1] ) < 2 ) {
			return null;
		}
		$from = self::number( $numbers[1][ count( $numbers[1] ) - 2 ] );
		$to   = self::number( $numbers[1][ count( $numbers[1] ) - 1 ] );
		return $to > $from ? array(
			'from' => $from,
			'to'   => $to,
		) : null;
	}

	/**
	 * A printed number as float (decimal comma accepted).
	 *
	 * @param string $value Number.
	 * @return float
	 */
	private static function number( $value ) {
		return (float) str_replace( ',', '.', (string) $value );
	}
}
