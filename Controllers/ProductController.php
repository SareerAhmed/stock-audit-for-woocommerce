<?php
/**
 * Product controller
 *
 * @package EXT_SIA\Controllers
 */

namespace EXT_SIA\Controllers;

use EXT_SIA\Core\View;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Cost\CostResolver;
use EXT_SIA\Services\Cost\PriceChart;
use EXT_SIA\Services\Cost\PriceHistoryRepository;
use EXT_SIA\Services\Ledger\Labels;
use EXT_SIA\Services\Ledger\LedgerQuery;
use EXT_SIA\Services\Ledger\RequestContext;
use EXT_SIA\Services\Reasons\ReasonPolicy;
use EXT_SIA\Services\Reasons\ReasonRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reason and note on every manual stock change (SPEC 7.2): product screen,
 * variations, quick edit, bulk edit, REST and WP-CLI (through the REST fields).
 *
 * Each screen has two layers:
 * - JavaScript (product-reason.js) shows the fields when stock changes and
 *   stops the form with an inline message;
 * - a server check that runs before anything is saved, for requests without
 *   JavaScript or from other tools.
 * The clean reason is then passed to the ledger through RequestContext.
 *
 * Hook findings: docs/VERIFY-NOTES.md "M3".
 *
 * @package EXT_SIA\Controllers
 * @since 1.0.0
 */
class ProductController {

	/**
	 * Transient prefix for the bulk edit error notice.
	 */
	const BULK_NOTICE = 'ext_sia_bulk_reason_error_';

	/**
	 * Frame token for the REST item being saved.
	 *
	 * @var int
	 */
	private static $restToken = 0;

	/**
	 * Whether the quick/bulk edit frame is pushed.
	 *
	 * @var bool
	 */
	private static $quickBulkDone = false;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		// Fields.
		add_action( 'woocommerce_product_options_stock_fields', array( __CLASS__, 'renderProductFields' ) );
		add_action( 'woocommerce_variation_options_inventory', array( __CLASS__, 'renderVariationFields' ), 10, 3 );
		add_action( 'woocommerce_product_quick_edit_end', array( __CLASS__, 'renderQuickEditFields' ) );
		add_action( 'woocommerce_product_bulk_edit_end', array( __CLASS__, 'renderBulkEditFields' ) );

		// Product screen.
		add_action( 'pre_post_update', array( __CLASS__, 'guardProductForm' ), 10, 2 );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'applyProductReason' ), 5 );

		// Variations.
		add_action( 'woocommerce_admin_process_variation_object', array( __CLASS__, 'applyVariationReason' ), 5, 2 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'afterVariationSave' ) );

		// Quick and bulk edit.
		add_action( 'wp_ajax_inline-save', array( __CLASS__, 'guardQuickEdit' ), 0 );
		add_action( 'load-edit.php', array( __CLASS__, 'guardBulkEdit' ) );
		add_action( 'woocommerce_product_bulk_and_quick_edit', array( __CLASS__, 'applyQuickBulkReason' ), 2 );
		add_action( 'admin_notices', array( __CLASS__, 'bulkNotice' ) );

		// REST and WP-CLI (wp wc product update).
		add_action( 'rest_api_init', array( __CLASS__, 'registerRestFields' ) );
		add_filter( 'woocommerce_rest_pre_insert_product_object', array( __CLASS__, 'applyRestReason' ), 10, 3 );
		add_filter( 'woocommerce_rest_pre_insert_product_variation_object', array( __CLASS__, 'applyRestReason' ), 10, 3 );
		add_action( 'woocommerce_rest_insert_product_object', array( __CLASS__, 'endRestItem' ) );
		add_action( 'woocommerce_rest_insert_product_variation_object', array( __CLASS__, 'endRestItem' ) );

		// Fallback cost field, only when WooCommerce Cost of Goods is off (SPEC 11.4).
		add_action( 'woocommerce_product_options_pricing', array( __CLASS__, 'renderCostField' ) );
		add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'renderVariationCostField' ), 10, 3 );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'saveCostField' ) );
		add_action( 'woocommerce_admin_process_variation_object', array( __CLASS__, 'saveVariationCostField' ), 10, 2 );
		add_filter( 'woocommerce_rest_pre_insert_product_object', array( __CLASS__, 'applyRestCost' ), 10, 2 );
		add_filter( 'woocommerce_rest_pre_insert_product_variation_object', array( __CLASS__, 'applyRestCost' ), 10, 2 );

		// History panel (SPEC 7.1, 7.7).
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'addHistoryBox' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( __CLASS__, 'renderVariationHistory' ), 20, 3 );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Fields.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Reason fields under the stock quantity on the inventory tab.
	 *
	 * @return void
	 */
	public static function renderProductFields() {
		View::adminEcho(
			'product.reason-fields',
			self::fieldData(
				'product_screen',
				array(
					'reason' => 'ext_sia_reason',
					'note'   => 'ext_sia_reason_note',
					'photo'  => 'ext_sia_reason_photo',
				),
				true
			)
		);
	}

	/**
	 * Reason fields in a variation's inventory section.
	 *
	 * @param int                  $loop           Variation index.
	 * @param array<string, mixed> $variation_data Variation data (unused).
	 * @param \WP_Post             $variation      Variation post (unused).
	 * @return void
	 */
	public static function renderVariationFields( $loop, $variation_data = array(), $variation = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Hook signature.
		$loop = absint( $loop );
		View::adminEcho(
			'product.reason-fields',
			self::fieldData(
				'variation_screen',
				array(
					'reason' => 'ext_sia_variation_reason[' . $loop . ']',
					'note'   => 'ext_sia_variation_note[' . $loop . ']',
					'photo'  => 'ext_sia_variation_photo[' . $loop . ']',
				),
				true,
				$loop
			)
		);
	}

	/**
	 * Reason fields in quick edit (no photo there).
	 *
	 * @return void
	 */
	public static function renderQuickEditFields() {
		View::adminEcho(
			'product.reason-fields-inline',
			self::fieldData(
				'quick_edit',
				array(
					'reason' => 'ext_sia_reason',
					'note'   => 'ext_sia_reason_note',
				),
				false
			)
		);
	}

	/**
	 * Reason fields in bulk edit (no photo there).
	 *
	 * @return void
	 */
	public static function renderBulkEditFields() {
		View::adminEcho(
			'product.reason-fields-inline',
			self::fieldData(
				'bulk_edit',
				array(
					'reason' => 'ext_sia_reason',
					'note'   => 'ext_sia_reason_note',
				),
				false
			)
		);
	}

	/**
	 * Data for the field templates.
	 *
	 * @param string   $context     Policy context.
	 * @param string[] $names       Field names.
	 * @param bool     $allow_photo Whether this screen can take a photo.
	 * @param int|null $loop        Variation index.
	 * @return array<string, mixed>
	 */
	private static function fieldData( $context, array $names, $allow_photo, $loop = null ) {
		$reasons = array();
		foreach ( ReasonRepository::all( 'active' ) as $row ) {
			if ( ! $allow_photo && $row->photo_required ) {
				continue;
			}
			$reasons[] = ReasonRepository::toArray( $row );
		}
		return array(
			'context'     => $context,
			'names'       => $names,
			'reasons'     => $reasons,
			'required'    => ReasonPolicy::isRequired( get_current_user_id(), $context ),
			'allow_photo' => $allow_photo,
			'loop'        => $loop,
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * Product screen.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Runs before the post is updated. When the stock changed and the reason
	 * is missing or wrong, nothing is saved: the user is sent back to the
	 * edit screen with the message.
	 *
	 * @param int                  $post_id Post id.
	 * @param array<string, mixed> $data    Post data about to be saved (unused).
	 * @return void
	 */
	public static function guardProductForm( $post_id, $data = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Hook signature.
		if ( ! is_admin() || 'product' !== get_post_type( $post_id ) ) {
			return;
		}
		$post = self::verifiedPost( 'update-post_' . (int) $post_id );
		if ( null === $post || ! isset( $post['action'] ) || 'editpost' !== $post['action'] ) {
			return;
		}
		$result = self::checkProductForm( $post_id, $post );
		if ( is_wp_error( $result ) ) {
			/* translators: %s: why the save was refused, e.g. "Choose a reason for this stock change." */
			self::addMetaBoxError( sprintf( __( 'The product was not saved. %s', 'stock-audit-for-woocommerce' ), $result->get_error_message() ) );
			self::redirect( get_edit_post_link( $post_id, 'url' ) );
		}
	}

	/**
	 * Checks a posted product form.
	 *
	 * @param int                  $post_id Product id.
	 * @param array<string, mixed> $post    Posted fields (unslashed).
	 * @return array<string, mixed>|\WP_Error Clean reason values.
	 */
	public static function checkProductForm( $post_id, array $post ) {
		$change = self::formStockChange( $post_id, $post );
		return ReasonPolicy::validate(
			array(
				'reason'        => isset( $post['ext_sia_reason'] ) ? $post['ext_sia_reason'] : '',
				'note'          => isset( $post['ext_sia_reason_note'] ) ? $post['ext_sia_reason_note'] : '',
				'attachment_id' => isset( $post['ext_sia_reason_photo'] ) ? $post['ext_sia_reason_photo'] : 0,
				'change'        => $change,
				'context'       => 'product_screen',
			)
		);
	}

	/**
	 * Stock change asked for by a product form: posted _stock minus _original_stock.
	 * A new product (auto-draft) getting its first stock is not a change.
	 *
	 * @param int                  $post_id Product id.
	 * @param array<string, mixed> $post    Posted fields.
	 * @return float
	 */
	private static function formStockChange( $post_id, array $post ) {
		if ( 'auto-draft' === get_post_status( $post_id ) ) {
			return 0.0;
		}
		if ( empty( $post['_manage_stock'] ) || ! isset( $post['_stock'], $post['_original_stock'] ) ) {
			return 0.0;
		}
		return (float) wc_stock_amount( $post['_stock'] ) - (float) wc_stock_amount( $post['_original_stock'] );
	}

	/**
	 * Passes the product screen reason to the ledger.
	 *
	 * @param \WC_Product $product Product about to be saved.
	 * @return void
	 */
	public static function applyProductReason( $product ) {
		$post = self::verifiedPost( 'update-post_' . (int) $product->get_id() );
		if ( null === $post ) {
			return;
		}
		$clean = self::checkProductForm( $product->get_id(), $post );
		if ( is_wp_error( $clean ) ) {
			// Only reachable when the pre_post_update check was skipped: keep the stock as it was.
			$product->set_stock_quantity( $product->get_data()['stock_quantity'] );
			self::addMetaBoxError( $clean->get_error_message() );
			return;
		}
		self::pushReason( $clean );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Variations.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Checks one variation's reason. When it fails, the stock change of that
	 * variation is not saved and the message is shown in the variations panel.
	 *
	 * @param \WC_Product_Variation $variation Variation about to be saved.
	 * @param int                   $i         Index in the posted arrays.
	 * @return void
	 */
	public static function applyVariationReason( $variation, $i ) {
		$post = self::verifiedPost( 'save-variations', 'security' );
		if ( null === $post ) {
			$post = self::verifiedPost( 'update-post_' . (int) $variation->get_parent_id() );
		}
		if ( null === $post ) {
			return;
		}
		$clean = self::checkVariation( $variation, (int) $i, $post );
		if ( is_wp_error( $clean ) ) {
			$variation->set_stock_quantity( $variation->get_data()['stock_quantity'] );
			/* translators: 1: variation id, 2: error message */
			self::addMetaBoxError( sprintf( __( 'Stock of variation #%1$d was not changed: %2$s', 'stock-audit-for-woocommerce' ), $variation->get_id(), $clean->get_error_message() ) );
			return;
		}
		if ( $clean['reason_id'] || '' !== $clean['note'] ) {
			RequestContext::arm( $variation->get_stock_managed_by_id(), self::reasonContext( $clean ) );
		}
	}

	/**
	 * Checks one posted variation.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param int                   $i         Index.
	 * @param array<string, mixed>  $post      Posted fields.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function checkVariation( $variation, $i, array $post ) {
		$change = 0.0;
		if ( ! empty( $post['variable_manage_stock'][ $i ] ) && isset( $post['variable_stock'][ $i ], $post['variable_original_stock'][ $i ] ) ) {
			$change = (float) wc_stock_amount( $post['variable_stock'][ $i ] ) - (float) wc_stock_amount( $post['variable_original_stock'][ $i ] );
		}
		return ReasonPolicy::validate(
			array(
				'reason'        => isset( $post['ext_sia_variation_reason'][ $i ] ) ? $post['ext_sia_variation_reason'][ $i ] : '',
				'note'          => isset( $post['ext_sia_variation_note'][ $i ] ) ? $post['ext_sia_variation_note'][ $i ] : '',
				'attachment_id' => isset( $post['ext_sia_variation_photo'][ $i ] ) ? $post['ext_sia_variation_photo'][ $i ] : 0,
				'change'        => $change,
				'context'       => 'variation_screen',
			)
		);
	}

	/**
	 * Drops an armed reason the variation save did not use (stock unchanged).
	 *
	 * @param int $variation_id Variation id.
	 * @return void
	 */
	public static function afterVariationSave( $variation_id ) {
		$variation = wc_get_product( $variation_id );
		if ( $variation ) {
			RequestContext::disarm( $variation->get_stock_managed_by_id() );
		}
	}

	/*
	 * ---------------------------------------------------------------------
	 * Quick and bulk edit.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Runs before WordPress saves a quick edit. Ends the request with the
	 * message (shown in the quick edit row) when the reason is missing.
	 *
	 * @return void
	 */
	public static function guardQuickEdit() {
		$post = self::verifiedPost( 'inlineeditnonce', '_inline_edit' );
		if ( null === $post || empty( $post['post_ID'] ) || 'product' !== get_post_type( absint( $post['post_ID'] ) ) ) {
			return;
		}
		$result = self::checkQuickEdit( absint( $post['post_ID'] ), $post );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
	}

	/**
	 * Checks a quick edit request.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $post       Posted fields.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function checkQuickEdit( $product_id, array $post ) {
		$product = wc_get_product( $product_id );
		$change  = 0.0;
		if ( $product && ! $product->is_type( 'variable' ) && isset( $post['_stock'] ) && '' !== $post['_stock'] && ! empty( $post['_manage_stock'] ) ) {
			$current = $product->managing_stock() ? (float) $product->get_stock_quantity( 'edit' ) : 0.0;
			$change  = (float) wc_stock_amount( $post['_stock'] ) - $current;
		}
		return ReasonPolicy::validate(
			array(
				'reason'      => isset( $post['ext_sia_reason'] ) ? $post['ext_sia_reason'] : '',
				'note'        => isset( $post['ext_sia_reason_note'] ) ? $post['ext_sia_reason_note'] : '',
				'change'      => $change,
				'context'     => 'quick_edit',
				'allow_photo' => false,
			)
		);
	}

	/**
	 * Runs before WordPress handles a bulk edit of products. Sends the user
	 * back with a notice when the reason is missing; nothing is saved.
	 *
	 * @return void
	 */
	public static function guardBulkEdit() {
		$get = self::verifiedRequest( 'bulk-posts' );
		if ( null === $get || empty( $get['bulk_edit'] ) || ! isset( $get['post_type'] ) || 'product' !== $get['post_type'] ) {
			return;
		}
		$result = self::checkBulkEdit( $get );
		if ( is_wp_error( $result ) ) {
			set_transient( self::BULK_NOTICE . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
			self::redirect( admin_url( 'edit.php?post_type=product' ) );
		}
	}

	/**
	 * Checks a bulk edit request.
	 *
	 * @param array<string, mixed> $request Request fields.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function checkBulkEdit( array $request ) {
		$mode   = isset( $request['change_stock'] ) ? (string) $request['change_stock'] : '';
		$amount = isset( $request['_stock'] ) ? (float) wc_stock_amount( $request['_stock'] ) : 0.0;
		$change = 0.0;
		if ( '1' === $mode ) {
			$change = null; // "Set to": the direction differs per product.
		} elseif ( '2' === $mode ) {
			$change = $amount;
		} elseif ( '3' === $mode ) {
			$change = -1 * $amount;
		}
		return ReasonPolicy::validate(
			array(
				'reason'      => isset( $request['ext_sia_reason'] ) ? $request['ext_sia_reason'] : '',
				'note'        => isset( $request['ext_sia_reason_note'] ) ? $request['ext_sia_reason_note'] : '',
				'change'      => $change,
				'context'     => 'bulk_edit',
				'allow_photo' => false,
			)
		);
	}

	/**
	 * Passes the quick or bulk edit reason to the ledger (once per request).
	 *
	 * @return void
	 */
	public static function applyQuickBulkReason() {
		if ( self::$quickBulkDone ) {
			return;
		}
		$request = self::verifiedPost( 'inlineeditnonce', '_inline_edit' );
		if ( null === $request ) {
			$request = self::verifiedRequest( 'bulk-posts' );
		}
		if ( null === $request ) {
			return;
		}
		self::$quickBulkDone = true;
		$clean               = ReasonPolicy::validate(
			array(
				'reason'      => isset( $request['ext_sia_reason'] ) ? $request['ext_sia_reason'] : '',
				'note'        => isset( $request['ext_sia_reason_note'] ) ? $request['ext_sia_reason_note'] : '',
				'change'      => null,
				'context'     => ! empty( $request['woocommerce_quick_edit'] ) ? 'quick_edit' : 'bulk_edit',
				'allow_photo' => false,
			)
		);
		if ( ! is_wp_error( $clean ) ) {
			self::pushReason( $clean );
		}
	}

	/**
	 * Bulk edit error notice.
	 *
	 * @return void
	 */
	public static function bulkNotice() {
		$key     = self::BULK_NOTICE . get_current_user_id();
		$message = get_transient( $key );
		if ( ! $message ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-error is-dismissible"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__( 'Bulk edit was not saved.', 'stock-audit-for-woocommerce' ),
			esc_html( $message )
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * REST and WP-CLI.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Adds ext_sia_reason, ext_sia_note and ext_sia_attachment_id to the product and
	 * variation schemas (write-only). WooCommerce CLI builds its arguments
	 * from this schema, so `wp wc product update --ext_sia_reason=…` works too.
	 *
	 * @return void
	 */
	public static function registerRestFields() {
		$fields = array(
			'ext_sia_reason'        => array(
				'description' => __( 'Stock Audit: reason id or slug for this stock change.', 'stock-audit-for-woocommerce' ),
				'type'        => array( 'integer', 'string' ),
				'context'     => array( 'edit' ),
			),
			'ext_sia_note'          => array(
				'description' => __( 'Stock Audit: note for this stock change.', 'stock-audit-for-woocommerce' ),
				'type'        => 'string',
				'context'     => array( 'edit' ),
			),
			'ext_sia_attachment_id' => array(
				'description' => __( 'Stock Audit: media library image id as evidence for this stock change.', 'stock-audit-for-woocommerce' ),
				'type'        => 'integer',
				'context'     => array( 'edit' ),
			),
		);
		foreach ( array( 'product', 'product_variation' ) as $object_type ) {
			register_rest_field(
				$object_type,
				'ext_sia_cost',
				array(
					'get_callback'    => array( __CLASS__, 'restCostValue' ),
					'update_callback' => null,
					'schema'          => array(
						'description' => __( 'Stock Audit: unit cost (used only when WooCommerce Cost of Goods is off). Empty string clears it.', 'stock-audit-for-woocommerce' ),
						'type'        => array( 'string', 'number', 'null' ),
						'context'     => array( 'view', 'edit' ),
					),
				)
			);
			foreach ( $fields as $name => $schema ) {
				register_rest_field(
					$object_type,
					$name,
					array(
						'get_callback'    => null,
						'update_callback' => null,
						'schema'          => $schema,
					)
				);
			}
		}
	}

	/*
	 * ---------------------------------------------------------------------
	 * History panel.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Adds the "Stock history" box for users who may view the ledger.
	 *
	 * @param \WP_Post $post Product post.
	 * @return void
	 */
	public static function addHistoryBox( $post ) {
		if ( ! current_user_can( Capabilities::VIEW_LEDGER ) || ! $post || 'auto-draft' === $post->post_status ) {
			return;
		}
		add_meta_box( 'ext-sia-stock-history', __( 'Stock history', 'stock-audit-for-woocommerce' ), array( __CLASS__, 'renderHistoryBox' ), 'product', 'normal', 'low' );
	}

	/**
	 * Renders the "Stock history" box.
	 *
	 * @param \WP_Post $post Product post.
	 * @return void
	 */
	public static function renderHistoryBox( $post ) {
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return;
		}
		View::adminEcho( 'product.history-panel', self::historyData( $product ) );
	}

	/**
	 * Data for the history panel.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, mixed>
	 */
	public static function historyData( $product ) {
		$id          = $product->get_id();
		$is_variable = $product->is_type( 'variable' );
		$page        = LedgerQuery::page( array( 'product' => array( $id ) ), 10 );

		$ids        = $is_variable ? array_merge( array( $id ), $product->get_children() ) : array( $id );
		$price_rows = PriceHistoryRepository::forProducts( $ids, array( 'limit' => 10 ) );

		$chart = null;
		if ( ! $is_variable ) {
			$chart = PriceChart::build(
				$product,
				PriceHistoryRepository::forProducts(
					array( $id ),
					array(
						'field' => array( 'regular', 'sale' ),
						'limit' => 500,
					)
				)
			);
		}

		return array(
			'lines'       => LedgerQuery::present( $page['lines'] ),
			'has_more'    => null !== $page['next_cursor'],
			'ledger_url'  => Labels::ledgerUrl( array( 'product' => array( $id ) ) ),
			'is_variable' => $is_variable,
			'chart'       => $chart,
			'price_rows'  => self::presentPriceRows( $price_rows ),
		);
	}

	/**
	 * Latest stock changes inside each variation panel.
	 *
	 * @param int                  $loop           Index.
	 * @param array<string, mixed> $variation_data Variation data.
	 * @param \WP_Post             $variation      Variation post.
	 * @return void
	 */
	public static function renderVariationHistory( $loop, $variation_data, $variation ) {
		if ( ! current_user_can( Capabilities::VIEW_LEDGER ) ) {
			return;
		}
		$page = LedgerQuery::page( array( 'product' => array( (int) $variation->ID ) ), 5 );
		View::adminEcho(
			'product.variation-history',
			array(
				'lines'      => LedgerQuery::present( $page['lines'] ),
				'ledger_url' => Labels::ledgerUrl( array( 'product' => array( (int) $variation->ID ) ) ),
			)
		);
	}

	/**
	 * Price history rows for display.
	 *
	 * @param object[] $rows Rows.
	 * @return array<int, array<string, mixed>>
	 */
	private static function presentPriceRows( array $rows ) {
		$names = array();
		$out   = array();
		foreach ( $rows as $row ) {
			$product_id = (int) $row->product_id;
			if ( ! isset( $names[ $product_id ] ) ) {
				$product              = wc_get_product( $product_id );
				$names[ $product_id ] = $product ? wp_strip_all_tags( $product->get_formatted_name() ) : '#' . $product_id;
			}
			$user  = $row->user_id ? get_userdata( (int) $row->user_id ) : null;
			$out[] = array(
				'date'    => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row->created_at . ' UTC' ) ),
				'product' => $names[ $product_id ],
				'field'   => (string) $row->field,
				'old'     => Labels::priceValue( $row->field, $row->old_value ),
				'new'     => Labels::priceValue( $row->field, $row->new_value ),
				'source'  => Labels::source( (string) $row->source ),
				'user'    => $user ? $user->display_name : ( $row->user_id ? '#' . $row->user_id : __( 'System', 'stock-audit-for-woocommerce' ) ),
			);
		}
		return $out;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Fallback cost field (`_ext_sia_cost`).
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Cost field in the product General tab.
	 *
	 * @return void
	 */
	public static function renderCostField() {
		global $post;
		if ( CostResolver::cogsEnabled() || ! $post ) {
			return;
		}
		woocommerce_wp_text_input(
			array(
				'id'          => CostResolver::META,
				'value'       => CostResolver::fallbackValue( $post->ID ),
				'label'       => __( 'Cost', 'stock-audit-for-woocommerce' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'data_type'   => 'price',
				'desc_tip'    => true,
				'description' => __( 'Unit cost used by Stock Audit for stock value. Kept with each stock change so past reports do not change.', 'stock-audit-for-woocommerce' ),
			)
		);
	}

	/**
	 * Cost field in each variation.
	 *
	 * @param int                  $loop           Index.
	 * @param array<string, mixed> $variation_data Variation data.
	 * @param \WP_Post             $variation      Variation post.
	 * @return void
	 */
	public static function renderVariationCostField( $loop, $variation_data, $variation ) {
		if ( CostResolver::cogsEnabled() ) {
			return;
		}
		woocommerce_wp_text_input(
			array(
				'id'            => 'ext_sia_variation_cost' . (int) $loop,
				'name'          => 'ext_sia_variation_cost[' . (int) $loop . ']',
				'value'         => CostResolver::fallbackValue( $variation->ID ),
				'label'         => __( 'Cost', 'stock-audit-for-woocommerce' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'data_type'     => 'price',
				'placeholder'   => __( 'Same as parent', 'stock-audit-for-woocommerce' ),
				'wrapper_class' => 'form-row form-row-full',
			)
		);
	}

	/**
	 * Saves the product cost field.
	 *
	 * @param \WC_Product $product Product about to be saved.
	 * @return void
	 */
	public static function saveCostField( $product ) {
		$post = self::verifiedPost( 'update-post_' . (int) $product->get_id() );
		if ( null === $post || ! array_key_exists( CostResolver::META, $post ) ) {
			return;
		}
		CostResolver::setFallback( $product, $post[ CostResolver::META ] );
	}

	/**
	 * Saves one variation's cost field.
	 *
	 * @param \WC_Product_Variation $variation Variation about to be saved.
	 * @param int                   $i         Index in the posted arrays.
	 * @return void
	 */
	public static function saveVariationCostField( $variation, $i ) {
		$post = self::verifiedPost( 'save-variations', 'security' );
		if ( null === $post ) {
			$post = self::verifiedPost( 'update-post_' . (int) $variation->get_parent_id() );
		}
		if ( null === $post || ! isset( $post['ext_sia_variation_cost'] ) || ! is_array( $post['ext_sia_variation_cost'] ) || ! array_key_exists( (int) $i, $post['ext_sia_variation_cost'] ) ) {
			return;
		}
		CostResolver::setFallback( $variation, $post['ext_sia_variation_cost'][ (int) $i ] );
	}

	/**
	 * REST value of `ext_sia_cost`.
	 *
	 * @param array<string, mixed> $data Response data (has id).
	 * @return string|null
	 */
	public static function restCostValue( $data ) {
		$value = CostResolver::fallbackValue( isset( $data['id'] ) ? (int) $data['id'] : 0 );
		return '' === $value ? null : $value;
	}

	/**
	 * Applies `ext_sia_cost` from a REST save. WooCommerce has checked the
	 * caller may edit the product.
	 *
	 * @param \WC_Product|\WP_Error $product Product about to be saved.
	 * @param \WP_REST_Request      $request Request.
	 * @return \WC_Product|\WP_Error
	 */
	public static function applyRestCost( $product, $request ) {
		if ( $product instanceof \WC_Product && $request instanceof \WP_REST_Request && $request->has_param( 'ext_sia_cost' ) ) {
			$raw = $request->get_param( 'ext_sia_cost' );
			CostResolver::setFallback( $product, null === $raw ? '' : $raw );
		}
		return $product;
	}

	/**
	 * Checks the reason sent with a REST product or variation save.
	 *
	 * @param \WC_Product|\WP_Error $product  Product about to be saved.
	 * @param \WP_REST_Request      $request  Request.
	 * @param bool                  $creating Whether it is a new product.
	 * @return \WC_Product|\WP_Error
	 */
	public static function applyRestReason( $product, $request, $creating = false ) {
		self::endRestItem();
		if ( is_wp_error( $product ) || ! $product instanceof \WC_Product || ! $request instanceof \WP_REST_Request ) {
			return $product;
		}

		$changes = $product->get_changes();
		$change  = 0.0;
		if ( ! $creating && array_key_exists( 'stock_quantity', $changes ) && $product->managing_stock() ) {
			$data   = $product->get_data();
			$change = (float) $changes['stock_quantity'] - (float) $data['stock_quantity'];
		}

		$clean = ReasonPolicy::validate(
			array(
				'reason'        => null !== $request['ext_sia_reason'] ? $request['ext_sia_reason'] : '',
				'note'          => null !== $request['ext_sia_note'] ? $request['ext_sia_note'] : '',
				'attachment_id' => null !== $request['ext_sia_attachment_id'] ? $request['ext_sia_attachment_id'] : 0,
				'change'        => $change,
				'context'       => ( defined( 'WP_CLI' ) && WP_CLI ) ? 'cli' : 'rest',
			)
		);
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		if ( $clean['reason_id'] || '' !== $clean['note'] || $clean['attachment_id'] ) {
			self::$restToken = RequestContext::push( self::reasonContext( $clean ) );
		}
		return $product;
	}

	/**
	 * Removes the REST item's reason after it is saved.
	 *
	 * @return void
	 */
	public static function endRestItem() {
		if ( self::$restToken ) {
			RequestContext::pop( self::$restToken );
			self::$restToken = 0;
		}
	}

	/*
	 * ---------------------------------------------------------------------
	 * Helpers.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Pushes a reason frame for the rest of the request.
	 *
	 * @param array<string, mixed> $clean Clean reason values.
	 * @return void
	 */
	private static function pushReason( array $clean ) {
		if ( $clean['reason_id'] || '' !== $clean['note'] || $clean['attachment_id'] ) {
			RequestContext::push( self::reasonContext( $clean ) );
		}
	}

	/**
	 * Ledger context keys from clean reason values.
	 *
	 * @param array<string, mixed> $clean Clean values.
	 * @return array<string, mixed>
	 */
	private static function reasonContext( array $clean ) {
		return array(
			'reason_id'     => $clean['reason_id'],
			'note'          => '' !== $clean['note'] ? $clean['note'] : null,
			'attachment_id' => $clean['attachment_id'],
		);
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
		return wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitised where it is used (ReasonPolicy::validate, wc_stock_amount).
	}

	/**
	 * $_REQUEST, unslashed, when its _wpnonce is valid; else null. Bulk edit
	 * is sent by GET.
	 *
	 * @param string $action Nonce action.
	 * @return array<string, mixed>|null
	 */
	private static function verifiedRequest( $action ) {
		if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), $action ) ) {
			return null;
		}
		return wp_unslash( $_REQUEST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitised where it is used.
	}

	/**
	 * Adds a WooCommerce product meta box error (shown on the next screen or
	 * in the variations AJAX response).
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private static function addMetaBoxError( $message ) {
		if ( class_exists( '\WC_Admin_Meta_Boxes' ) ) {
			\WC_Admin_Meta_Boxes::add_error( esc_html( $message ) );
		}
	}

	/**
	 * Redirects and ends the request.
	 *
	 * @param string $url Admin URL.
	 * @return void
	 */
	private static function redirect( $url ) {
		/**
		 * Filters whether a blocked save redirects and exits.
		 *
		 * @since 1.0.0
		 * @param bool   $redirect Whether to redirect.
		 * @param string $url      Target URL.
		 */
		if ( ! apply_filters( 'ext_sia_block_redirect', true, $url ) ) {
			return;
		}
		// WooCommerce stores meta box errors on shutdown, which still runs after exit.
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Clears request state (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$restToken     = 0;
		self::$quickBulkDone = false;
	}
}
