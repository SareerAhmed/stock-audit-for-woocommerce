<?php
/**
 * Stock by location on the product screen
 *
 * @package EXT_SIA\Controllers
 */

namespace EXT_SIA\Controllers;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;
use EXT_SIA\Services\Locations\OwnLocations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ProductLocationsController
 *
 * The product and variation inventory sections show the stock at each own
 * location (BUILD-PLAN 5.22). Editing a location there moves stock between
 * it and the default location: the product's total does not change and the
 * ledger gets a transfer (source "product_screen" / "variation_screen").
 * The stock quantity field stays the product's total.
 *
 * @package EXT_SIA
 * @subpackage Controllers
 * @since 1.0.0
 */
class ProductLocationsController {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'woocommerce_product_options_stock_fields', array( __CLASS__, 'renderProductFields' ), 20 );
		add_action( 'woocommerce_variation_options_inventory', array( __CLASS__, 'renderVariationFields' ), 20, 3 );
		// After WooCommerce saved the product (its own save runs at 10), so the
		// default location is worked out from the new total.
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'saveProduct' ), 50 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'saveVariation' ), 50, 2 );
	}

	/**
	 * Fields on the product inventory tab.
	 *
	 * @return void
	 */
	public static function renderProductFields() {
		global $post;
		if ( ! $post ) {
			return;
		}
		$data = self::fieldData( (int) $post->ID, 'ext_sia_location_stock' );
		if ( $data ) {
			View::adminEcho( 'product.location-fields', $data );
		}
	}

	/**
	 * Fields in a variation's inventory section.
	 *
	 * @param int                  $loop           Variation index.
	 * @param array<string, mixed> $variation_data Variation data (unused).
	 * @param \WP_Post             $variation      Variation post.
	 * @return void
	 */
	public static function renderVariationFields( $loop, $variation_data, $variation ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInMiddle -- Hook signature.
		if ( ! $variation instanceof \WP_Post ) {
			return;
		}
		$data = self::fieldData( (int) $variation->ID, 'ext_sia_variation_location_stock[' . absint( $loop ) . ']' );
		if ( $data ) {
			View::adminEcho( 'product.location-fields', $data );
		}
	}

	/**
	 * What the fields show; empty when the product keeps no own locations.
	 *
	 * @param int    $product_id Product or variation.
	 * @param string $name       Field name prefix.
	 * @return array<string, mixed>
	 */
	public static function fieldData( $product_id, $name ) {
		if ( ! OwnLocations::active() || ! current_user_can( Capabilities::ADJUST_STOCK ) ) {
			return array();
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->managing_stock() || (int) $product->get_stock_managed_by_id() !== (int) $product_id || OwnLocations::managedElsewhere( $product_id ) ) {
			return array();
		}
		$slices = OwnLocations::slices( $product_id );
		$rows   = array();
		foreach ( OwnLocations::all() as $location ) {
			$id     = (int) $location['id'];
			$rows[] = array(
				'id'   => $id,
				'name' => (string) $location['name'],
				'qty'  => isset( $slices[ $id ] ) ? $slices[ $id ] : 0.0,
			);
		}
		return array(
			'name'        => $name,
			'id'          => 'ext-sia-loc-' . (int) $product_id,
			'default'     => OwnLocations::defaultName(),
			'default_qty' => OwnLocations::defaultStock( $product_id ),
			'rows'        => $rows,
			'locations'   => \EXT_SIA\Controllers\Admin\LocationsPage::link(),
		);
	}

	/**
	 * Saves the product's location fields.
	 *
	 * @param int $post_id Product id.
	 * @return void
	 */
	public static function saveProduct( $post_id ) {
		$post = self::verifiedPost( 'update-post_' . (int) $post_id );
		if ( null === $post || ! isset( $post['ext_sia_location_stock'] ) || ! is_array( $post['ext_sia_location_stock'] ) ) {
			return;
		}
		self::apply( (int) $post_id, $post['ext_sia_location_stock'], 'product_screen' );
	}

	/**
	 * Saves one variation's location fields.
	 *
	 * @param int $variation_id Variation id.
	 * @param int $i            Index in the posted arrays.
	 * @return void
	 */
	public static function saveVariation( $variation_id, $i ) {
		$post = self::verifiedPost( 'save-variations', 'security' );
		if ( null === $post || ! isset( $post['ext_sia_variation_location_stock'][ $i ] ) || ! is_array( $post['ext_sia_variation_location_stock'][ $i ] ) ) {
			return;
		}
		self::apply( (int) $variation_id, $post['ext_sia_variation_location_stock'][ $i ], 'variation_screen' );
	}

	/**
	 * Moves stock so each location holds what was entered. Lowered locations
	 * go first, so their stock is back at the default before raised ones
	 * take from it.
	 *
	 * @param int                  $product_id Product.
	 * @param array<string, mixed> $posted     Location id => { qty, was }.
	 * @param string               $source     Ledger source.
	 * @return void
	 */
	public static function apply( $product_id, array $posted, $source ) {
		if ( ! current_user_can( Capabilities::ADJUST_STOCK ) || ! OwnLocations::handles( $product_id ) ) {
			return;
		}
		$moves = array();
		foreach ( $posted as $location => $values ) {
			$location = absint( $location );
			if ( ! is_array( $values ) || ! isset( $values['qty'], $values['was'] ) || ! OwnLocations::isOwn( $location ) ) {
				continue;
			}
			if ( '' === trim( (string) $values['qty'] ) || ! is_numeric( $values['qty'] ) ) {
				continue;
			}
			$wanted = (float) wc_stock_amount( $values['qty'] );
			// Only fields the user changed: what is there now may have moved since the page loaded.
			if ( abs( $wanted - (float) wc_stock_amount( $values['was'] ) ) < 0.00001 ) {
				continue;
			}
			if ( $wanted < 0 ) {
				/* translators: %s: location name */
				self::error( sprintf( __( 'Stock at %s cannot be below 0.', 'stock-audit-for-woocommerce' ), get_the_title( $location ) ) );
				continue;
			}
			$moves[ $location ] = $wanted - OwnLocations::stockOf( $product_id, $location );
		}
		asort( $moves );
		foreach ( $moves as $location => $change ) {
			if ( abs( $change ) < 0.00001 ) {
				continue;
			}
			$result = $change > 0
				? OwnLocations::transfer( $product_id, 0, $location, $change, '', get_current_user_id(), $source )
				: OwnLocations::transfer( $product_id, $location, 0, -$change, '', get_current_user_id(), $source );
			if ( is_wp_error( $result ) ) {
				/* translators: 1: location name, 2: why */
				self::error( sprintf( __( 'Stock at %1$s was not changed: %2$s', 'stock-audit-for-woocommerce' ), get_the_title( $location ), $result->get_error_message() ) );
			}
		}
	}

	/**
	 * $_POST, unslashed, when its nonce is valid; else null.
	 *
	 * @param string $action Nonce action.
	 * @param string $field  Nonce field.
	 * @return array<string, mixed>|null
	 */
	private static function verifiedPost( $action, $field = '_wpnonce' ) {
		if ( ! isset( $_POST[ $field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ), $action ) ) {
			return null;
		}
		return wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitised where it is used (absint, wc_stock_amount).
	}

	/**
	 * Shows a message on the product screen (or in the variations response).
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private static function error( $message ) {
		if ( class_exists( '\WC_Admin_Meta_Boxes' ) ) {
			\WC_Admin_Meta_Boxes::add_error( esc_html( $message ) );
		}
	}
}
