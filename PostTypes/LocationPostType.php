<?php
/**
 * Stock location post type
 *
 * @package EXT_SIA\PostTypes
 */

namespace EXT_SIA\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LocationPostType
 *
 * Stock Audit's own storage locations (BUILD-PLAN 5.22). Private posts with
 * a title only; WordPress shows no screen for them: Stock Audit › Stock
 * Locations manages them. Post ids keep them apart from other plugins'
 * location ids in the ledger's `location_id`.
 *
 * @package EXT_SIA
 * @subpackage PostTypes
 * @since 1.0.0
 */
class LocationPostType {

	/**
	 * Post type.
	 *
	 * @var string
	 */
	private static $post_type = 'ext_sia_location';

	/**
	 * Post type slug.
	 *
	 * @return string
	 */
	public static function SLUG() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Same name as the reference plugin's post types.
		return self::$post_type;
	}

	/**
	 * Registers the post type on init.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'registerPostType' ) );
	}

	/**
	 * Registers the post type.
	 *
	 * @return void
	 */
	public static function registerPostType() {
		$labels = array(
			'name'          => _x( 'Stock locations', 'post type general name', 'stock-audit-for-woocommerce' ),
			'singular_name' => _x( 'Stock location', 'post type singular name', 'stock-audit-for-woocommerce' ),
		);

		$args = array(
			'labels'          => $labels,
			'public'          => false,
			'show_ui'         => false,
			'show_in_menu'    => false,
			'show_in_rest'    => false,
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
			'hierarchical'    => false,
			'rewrite'         => false,
			'query_var'       => false,
		);

		register_post_type( self::$post_type, $args );
	}
}
