<?php
/**
 * Price history chart geometry
 *
 * @package EXT_SIA\Services\Cost
 */

namespace EXT_SIA\Services\Cost;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PriceChart
 *
 * Turns a product's regular and sale price history into step-line geometry
 * for the small SVG chart on the product screen (SPEC 7.7). One y-axis
 * (price), two series in fixed categorical order (regular = slot 1 blue,
 * sale = slot 2 orange; palette checked with the dataviz validator, the
 * orange needs the legend + table relief, which the panel provides).
 *
 * @package EXT_SIA
 * @subpackage Services\Cost
 * @since 1.0.0
 */
class PriceChart {

	/**
	 * Drawing area (viewBox units).
	 */
	const WIDTH  = 600;
	const HEIGHT = 180;
	const LEFT   = 56;
	const RIGHT  = 16;
	const TOP    = 12;
	const BOTTOM = 28;

	/**
	 * Series colors (categorical slots 1 and 2).
	 */
	const COLORS = array(
		'regular' => '#257de0',
		'sale'    => '#f47230',
	);

	/**
	 * Chart data for a product, or null when there is nothing to draw (no
	 * price changes recorded).
	 *
	 * @param \WC_Product $product Product (simple or variation; a variable parent has no own prices).
	 * @param object[]    $rows    Price history rows of the product, any order.
	 * @param int|null    $now     Unix time of the right edge (tests).
	 * @return array<string, mixed>|null
	 */
	public static function build( $product, array $rows, $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$rows = array_values(
			array_filter(
				$rows,
				function ( $row ) {
					return in_array( $row->field, array( 'regular', 'sale' ), true );
				}
			)
		);
		if ( ! $rows ) {
			return null;
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return strcmp( $a->created_at . sprintf( '%020d', $a->id ), $b->created_at . sprintf( '%020d', $b->id ) );
			}
		);

		$start = strtotime( $rows[0]->created_at . ' UTC' );
		$start = min( $start, $now - DAY_IN_SECONDS );

		$series = array();
		$values = array();
		foreach ( array( 'regular', 'sale' ) as $field ) {
			$changes = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $field ) {
						return $row->field === $field;
					}
				)
			);
			// Value before the first recorded change, then each new value.
			$current = $changes ? self::num( $changes[0]->old_value ) : self::num( $product->{"get_{$field}_price"}( 'edit' ) );
			$steps   = array( array( $start, $current ) );
			foreach ( $changes as $row ) {
				$steps[] = array( strtotime( $row->created_at . ' UTC' ), self::num( $row->new_value ) );
			}
			$series[ $field ] = $steps;
			foreach ( $steps as $step ) {
				if ( null !== $step[1] ) {
					$values[] = $step[1];
				}
			}
		}
		if ( ! $values ) {
			return null;
		}

		list( $min, $max ) = self::niceRange( min( $values ), max( $values ) );
		$x                 = function ( $t ) use ( $start, $now ) {
			$span = max( 1, $now - $start );
			return round( self::LEFT + ( $t - $start ) / $span * ( self::WIDTH - self::LEFT - self::RIGHT ), 1 );
		};
		$y                 = function ( $v ) use ( $min, $max ) {
			$span = max( 0.000001, $max - $min );
			return round( self::HEIGHT - self::BOTTOM - ( $v - $min ) / $span * ( self::HEIGHT - self::TOP - self::BOTTOM ), 1 );
		};

		$out = array(
			'width'  => self::WIDTH,
			'height' => self::HEIGHT,
			'plot'   => array(
				'left'   => self::LEFT,
				'right'  => self::WIDTH - self::RIGHT,
				'top'    => self::TOP,
				'bottom' => self::HEIGHT - self::BOTTOM,
			),
			'yTicks' => array(),
			'xTicks' => array(
				array(
					'x'     => self::LEFT,
					'label' => wp_date( get_option( 'date_format' ), $start ),
				),
				array(
					'x'     => self::WIDTH - self::RIGHT,
					'label' => __( 'Today', 'stock-audit-for-woocommerce' ),
				),
			),
			'series' => array(),
		);
		foreach ( array( $min, ( $min + $max ) / 2, $max ) as $tick ) {
			$out['yTicks'][] = array(
				'y'     => $y( $tick ),
				'label' => html_entity_decode( wp_strip_all_tags( wc_price( $tick ) ), ENT_QUOTES, 'UTF-8' ),
			);
		}

		foreach ( $series as $field => $steps ) {
			$paths  = array();
			$points = array();
			$count  = count( $steps );
			for ( $i = 0; $i < $count; $i++ ) {
				list( $t, $v ) = $steps[ $i ];
				$t_end         = $i + 1 < $count ? $steps[ $i + 1 ][0] : $now;
				if ( null === $v ) {
					continue; // No sale price in this period: a gap.
				}
				$paths[] = sprintf( 'M%s %s H%s', $x( $t ), $y( $v ), $x( $t_end ) );
				if ( $i > 0 ) {
					$points[] = array(
						'x'     => $x( $t ),
						'y'     => $y( $v ),
						'title' => wp_date( get_option( 'date_format' ), $t ) . ': ' . html_entity_decode( wp_strip_all_tags( wc_price( $v ) ), ENT_QUOTES, 'UTF-8' ),
					);
				}
			}
			if ( ! $paths ) {
				continue;
			}
			// Vertical risers between consecutive non-empty steps.
			for ( $i = 1; $i < $count; $i++ ) {
				if ( null !== $steps[ $i - 1 ][1] && null !== $steps[ $i ][1] ) {
					$paths[] = sprintf( 'M%s %s V%s', $x( $steps[ $i ][0] ), $y( $steps[ $i - 1 ][1] ), $y( $steps[ $i ][1] ) );
				}
			}
			$out['series'][] = array(
				'key'    => $field,
				'label'  => 'regular' === $field ? __( 'Regular price', 'stock-audit-for-woocommerce' ) : __( 'Sale price', 'stock-audit-for-woocommerce' ),
				'color'  => self::COLORS[ $field ],
				'path'   => implode( ' ', $paths ),
				'points' => $points,
			);
		}
		return $out;
	}

	/**
	 * Number or null.
	 *
	 * @param mixed $value Value.
	 * @return float|null
	 */
	private static function num( $value ) {
		return is_numeric( $value ) ? (float) $value : null;
	}

	/**
	 * Padded y range (a flat price still gets some height).
	 *
	 * @param float $min Smallest value.
	 * @param float $max Largest value.
	 * @return float[]
	 */
	private static function niceRange( $min, $max ) {
		if ( $max - $min < 0.000001 ) {
			$pad = max( 1.0, abs( $max ) * 0.1 );
			return array( max( 0.0, $min - $pad ), $max + $pad );
		}
		$pad = ( $max - $min ) * 0.15;
		return array( max( 0.0, $min - $pad ), $max + $pad );
	}
}
