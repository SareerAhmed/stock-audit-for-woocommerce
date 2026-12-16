<?php
/**
 * Printable barcode label sheets (PDF)
 *
 * @package EXT_SIA\Services\Labels
 */

namespace EXT_SIA\Services\Labels;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Counts\CountSheetPdf;
use EXT_SIA\Services\Export\PdfWriter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LabelSheet
 *
 * Sheets of shelf and product labels with a Code 128 barcode (SPEC 7.12,
 * built in so no barcode plugin is needed). Every label carries a code that
 * the count screen and the adjustment form already resolve:
 *
 * 1. the product's SKU, when it is printable ASCII and scans back to this product;
 * 2. else its GTIN, UPC, EAN or ISBN (WooCommerce's global unique id), same test;
 * 3. else "SIA-<product id>", resolved by productFromLabelCode().
 *
 * A code too long to fit the label at the narrowest readable bar width also
 * falls back to "SIA-<product id>".
 *
 * Sources: a count (its lines, a section optional), an adjustment or a
 * goods receipt (its lines, optionally one label per unit received), or
 * products picked in Products → All Products (bulk action "Print stock
 * labels"). Variable products print one label per variation.
 *
 * Served by admin-post.php?action=ext_sia_labels with the ext_sia_labels
 * nonce, rendered with the bundled dompdf through PdfWriter.
 *
 * @package EXT_SIA\Services\Labels
 * @since 1.0.0
 */
class LabelSheet {

	/**
	 * The admin-post action and the nonce action.
	 */
	const ACTION = 'ext_sia_labels';
	const NONCE  = 'ext_sia_labels';

	/**
	 * Bulk action on the products list.
	 */
	const BULK_ACTION = 'ext_sia_print_labels';

	/**
	 * Prefix of the plugin's own label codes.
	 */
	const CODE_PREFIX = 'SIA-';

	/**
	 * Most labels in one PDF.
	 */
	const MAX_LABELS = 2000;

	/**
	 * Narrowest bar (module) in mm that common scanners and laser or thermal
	 * printers handle (7.5 mil). Codes that would need narrower bars fall back.
	 */
	const MIN_MODULE = 0.19;

	/**
	 * Widest bar in mm (keeps short codes from filling the label).
	 */
	const MAX_MODULE = 0.4;

	/**
	 * Fixed parts of a label in mm: space above the name, the name's two
	 * lines, the space between name and bars, the line of text under the bars.
	 */
	const NAME_TOP    = 1.5;
	const NAME_HEIGHT = 6.4;
	const NAME_GAP    = 1.2;
	const CODE_HEIGHT = 3;

	/**
	 * Default sheet layout.
	 */
	const DEFAULT_LAYOUT = 'a4-24';

	/**
	 * Registers the download handler and the products bulk action.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'download' ) );
		add_filter( 'bulk_actions-edit-product', array( __CLASS__, 'addBulkAction' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( __CLASS__, 'handleBulkAction' ), 10, 3 );
	}

	/*
	 * ------------------------------------------------------------------
	 * Layouts.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Sheet layouts: paper, columns, rows, label size and the space around
	 * and between labels, all in mm.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function layouts() {
		$layouts = array(
			'a4-24'     => array(
				'name'   => __( 'A4, 24 labels (3 × 8, 70 × 37 mm)', 'stock-audit-for-woocommerce' ),
				'paper'  => 'A4',
				'cols'   => 3,
				'rows'   => 8,
				'width'  => 70,
				'height' => 37,
				'left'   => 0,
				'top'    => 0.5,
				'gap_x'  => 0,
				'gap_y'  => 0,
			),
			'a4-21'     => array(
				'name'   => __( 'A4, 21 labels (3 × 7, 70 × 42.3 mm)', 'stock-audit-for-woocommerce' ),
				'paper'  => 'A4',
				'cols'   => 3,
				'rows'   => 7,
				'width'  => 70,
				'height' => 42.3,
				'left'   => 0,
				'top'    => 0,
				'gap_x'  => 0,
				'gap_y'  => 0,
			),
			'a4-40'     => array(
				'name'   => __( 'A4, 40 labels (4 × 10, 52.5 × 29.7 mm)', 'stock-audit-for-woocommerce' ),
				'paper'  => 'A4',
				'cols'   => 4,
				'rows'   => 10,
				'width'  => 52.5,
				'height' => 29.7,
				'left'   => 0,
				'top'    => 0,
				'gap_x'  => 0,
				'gap_y'  => 0,
			),
			'letter-30' => array(
				'name'   => __( 'US Letter, 30 labels (3 × 10, 2⅝ × 1 in)', 'stock-audit-for-woocommerce' ),
				'paper'  => 'letter',
				'cols'   => 3,
				'rows'   => 10,
				'width'  => 66.7,
				'height' => 25.4,
				'left'   => 4.8,
				'top'    => 12.7,
				'gap_x'  => 3.2,
				'gap_y'  => 0,
			),
		);

		/**
		 * Filters the label sheet layouts (sizes in mm; paper is a dompdf
		 * paper name such as "A4" or "letter").
		 *
		 * @since 1.0.0
		 * @param array<string, array<string, mixed>> $layouts Layouts by key.
		 */
		$filtered = apply_filters( 'ext_sia_label_layouts', $layouts );
		return is_array( $filtered ) && $filtered ? $filtered : $layouts;
	}

	/**
	 * A layout by key, the default one when unknown.
	 *
	 * @param string $key Layout key.
	 * @return array<string, mixed> Layout with its key under 'key'.
	 */
	public static function layout( $key ) {
		$layouts = self::layouts();
		if ( ! isset( $layouts[ $key ] ) ) {
			$key = isset( $layouts[ self::DEFAULT_LAYOUT ] ) ? self::DEFAULT_LAYOUT : (string) array_key_first( $layouts );
		}
		return array_merge(
			array(
				'paper'  => 'A4',
				'cols'   => 3,
				'rows'   => 8,
				'width'  => 70,
				'height' => 37,
				'left'   => 0,
				'top'    => 0,
				'gap_x'  => 0,
				'gap_y'  => 0,
			),
			(array) $layouts[ $key ],
			array( 'key' => $key )
		);
	}

	/**
	 * Layouts for a select control: key => name.
	 *
	 * @return array<string, string>
	 */
	public static function layoutOptions() {
		$options = array();
		foreach ( self::layouts() as $key => $layout ) {
			$options[ $key ] = isset( $layout['name'] ) ? (string) $layout['name'] : (string) $key;
		}
		return $options;
	}

	/*
	 * ------------------------------------------------------------------
	 * Codes.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Product id for one of the plugin's own label codes ("SIA-123").
	 *
	 * @param string $code Scanned or typed code.
	 * @return int 0 when the code is not a label code or the product is gone.
	 */
	public static function productFromLabelCode( $code ) {
		if ( ! is_string( $code ) || 1 !== preg_match( '/^' . preg_quote( self::CODE_PREFIX, '/' ) . '(\d{1,20})$/i', trim( $code ), $match ) ) {
			return 0;
		}
		$product = wc_get_product( (int) $match[1] );
		if ( ! $product || 'trash' === $product->get_status( 'edit' ) ) {
			return 0;
		}
		return (int) $product->get_id();
	}

	/**
	 * The plugin's own label code of a product.
	 *
	 * @param int $product_id Product id.
	 * @return string
	 */
	public static function ownCode( $product_id ) {
		return self::CODE_PREFIX . (int) $product_id;
	}

	/**
	 * The code printed on a product's label: SKU, else global unique id,
	 * else "SIA-<id>"; each only when it scans back to this product.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public static function code( $product ) {
		$id         = (int) $product->get_id();
		$candidates = array( (string) $product->get_sku( 'edit' ) );
		if ( method_exists( $product, 'get_global_unique_id' ) ) {
			$candidates[] = (string) $product->get_global_unique_id( 'edit' );
		}
		$code = self::ownCode( $id );
		foreach ( $candidates as $candidate ) {
			if ( Code128::canEncode( $candidate ) && AdjustmentService::findByCode( $candidate ) === $id ) {
				$code = $candidate;
				break;
			}
		}

		/**
		 * Filters the code printed on a product's label. The code must scan
		 * back to the product (see the ext_sia_product_lookup filter) and be
		 * printable ASCII; anything else prints "SIA-<id>".
		 *
		 * @since 1.0.0
		 * @param string      $code    Code.
		 * @param \WC_Product $product Product.
		 */
		$filtered = apply_filters( 'ext_sia_label_code', $code, $product );
		return is_string( $filtered ) && Code128::canEncode( $filtered ) ? $filtered : self::ownCode( $id );
	}

	/*
	 * ------------------------------------------------------------------
	 * Links and download.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Link to a label sheet.
	 *
	 * @param string               $source 'count', 'adjustment' or 'products'.
	 * @param int|int[]            $id     Count or adjustment id, or product ids.
	 * @param array<string, mixed> $args   layout, skip, copies, section (count), per_unit (adjustment, 1).
	 * @return string
	 */
	public static function url( $source, $id, array $args = array() ) {
		$query = array(
			'action' => self::ACTION,
			'source' => $source,
		);
		if ( 'products' === $source ) {
			$query['ids'] = implode( ',', array_slice( array_filter( array_map( 'absint', (array) $id ) ), 0, self::MAX_LABELS ) );
		} else {
			$query['id'] = (int) $id;
		}
		// Not wp_nonce_url(): it HTML-escapes the URL, and this link goes into JSON.
		return add_query_arg(
			rawurlencode_deep( array_merge( $query, $args, array( '_wpnonce' => wp_create_nonce( self::NONCE ) ) ) ),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Whether the current user may print labels from a source.
	 *
	 * @param string $source 'count', 'adjustment' or 'products'.
	 * @return bool
	 */
	public static function canPrint( $source ) {
		if ( 'count' === $source ) {
			return current_user_can( Capabilities::COUNT_STOCK ) || current_user_can( Capabilities::APPROVE );
		}
		return current_user_can( Capabilities::ADJUST_STOCK ) || current_user_can( Capabilities::APPROVE );
	}

	/**
	 * Sends the PDF.
	 *
	 * @return void
	 */
	public static function download() {
		check_admin_referer( self::NONCE );
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
		if ( ! in_array( $source, array( 'count', 'adjustment', 'products' ), true ) ) {
			wp_die( esc_html__( 'Unknown label source.', 'stock-audit-for-woocommerce' ), '', array( 'response' => 400 ) );
		}
		if ( ! self::canPrint( $source ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'stock-audit-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$args = array(
			'layout'   => isset( $_GET['layout'] ) ? sanitize_key( wp_unslash( $_GET['layout'] ) ) : '',
			'skip'     => isset( $_GET['skip'] ) ? absint( $_GET['skip'] ) : 0,
			'copies'   => isset( $_GET['copies'] ) ? absint( $_GET['copies'] ) : 1,
			'section'  => isset( $_GET['section'] ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '',
			'per_unit' => ! empty( $_GET['per_unit'] ),
		);

		if ( 'products' === $source ) {
			$raw   = isset( $_GET['ids'] ) ? sanitize_text_field( wp_unslash( $_GET['ids'] ) ) : '';
			$items = self::fromProducts( array_map( 'absint', explode( ',', $raw ) ) );
			$name  = 'labels';
		} else {
			$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			$items = 'count' === $source ? self::fromCount( $id, $args ) : self::fromAdjustment( $id, $args );
			$name  = 'labels-' . $source . '-' . $id;
		}
		if ( is_wp_error( $items ) ) {
			wp_die( esc_html( $items->get_error_message() ), '', array( 'response' => 404 ) );
		}

		$pdf = self::render( $items, $args );
		if ( is_wp_error( $pdf ) ) {
			wp_die( esc_html( $pdf->get_error_message() ), '', array( 'response' => 500 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $name . '.pdf' ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF.
		exit;
	}

	/*
	 * ------------------------------------------------------------------
	 * Sources. Each returns a list of [ product_id, copies ].
	 * ------------------------------------------------------------------
	 */

	/**
	 * Products of a count, in line order (a section optional). Counters see
	 * only counts and lines assigned to them, as on the count sheet.
	 *
	 * @param int                  $id   Count id.
	 * @param array<string, mixed> $args section.
	 * @return array<int, array{0:int, 1:int}>|\WP_Error
	 */
	public static function fromCount( $id, array $args = array() ) {
		$count = CountSession::find( $id );
		if ( ! $count || ! CountSheetPdf::visible( $count ) ) {
			return new \WP_Error( 'ext_sia_not_found', __( 'Count not found.', 'stock-audit-for-woocommerce' ) );
		}
		$items   = array();
		$seen    = array();
		$page    = 1;
		$fetched = 0;
		do {
			$result   = CountSession::lines(
				(int) $count->id,
				array(
					'section'  => isset( $args['section'] ) ? (string) $args['section'] : '',
					'mine'     => ! current_user_can( Capabilities::APPROVE ),
					'user_id'  => get_current_user_id(),
					'page'     => $page,
					'per_page' => 500,
				)
			);
			$fetched += count( $result['items'] );
			foreach ( $result['items'] as $line ) {
				$product_id = (int) $line->product_id;
				if ( ! isset( $seen[ $product_id ] ) ) {
					$seen[ $product_id ] = true;
					$items[]             = array( $product_id, 1 );
				}
			}
			++$page;
		} while ( $result['items'] && $fetched < $result['total'] && $page < 1000 );
		return $items;
	}

	/**
	 * Products of an adjustment or goods receipt. With per_unit, one label
	 * per unit added (whole units, at least one).
	 *
	 * @param int                  $id   Adjustment id.
	 * @param array<string, mixed> $args per_unit.
	 * @return array<int, array{0:int, 1:int}>|\WP_Error
	 */
	public static function fromAdjustment( $id, array $args = array() ) {
		$row = AdjustmentService::find( $id );
		if ( ! $row ) {
			return new \WP_Error( 'ext_sia_not_found', __( 'Adjustment not found.', 'stock-audit-for-woocommerce' ) );
		}
		$items = array();
		foreach ( AdjustmentService::lines( (int) $row->id ) as $line ) {
			$copies = 1;
			if ( ! empty( $args['per_unit'] ) ) {
				$units  = null !== $line->qty_before && null !== $line->qty_after
					? (float) $line->qty_after - (float) $line->qty_before
					: ( 'add' === $line->mode ? (float) $line->qty : 0 );
				$copies = max( 1, (int) floor( $units ) );
			}
			$items[] = array( (int) $line->product_id, $copies );
		}
		return $items;
	}

	/**
	 * Picked products; variable products become their variations.
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int, array{0:int, 1:int}>
	 */
	public static function fromProducts( array $ids ) {
		$items = array();
		$seen  = array();
		foreach ( array_filter( $ids ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$children = $product->is_type( 'variable' ) ? $product->get_children() : array();
			foreach ( $children ? $children : array( $id ) as $product_id ) {
				$product_id = (int) $product_id;
				if ( ! isset( $seen[ $product_id ] ) ) {
					$seen[ $product_id ] = true;
					$items[]             = array( $product_id, 1 );
				}
			}
		}
		return $items;
	}

	/*
	 * ------------------------------------------------------------------
	 * Rendering.
	 * ------------------------------------------------------------------
	 */

	/**
	 * The PDF of a label sheet.
	 *
	 * @param array<int, array{0:int, 1:int}> $items [ product id, copies ].
	 * @param array<string, mixed>            $args  layout, skip, copies.
	 * @return string|\WP_Error PDF bytes.
	 */
	public static function render( array $items, array $args = array() ) {
		$layout = self::layout( isset( $args['layout'] ) ? (string) $args['layout'] : '' );
		return PdfWriter::render(
			self::html( $items, $args ),
			'portrait',
			array(
				'paper'        => (string) $layout['paper'],
				'page_numbers' => false,
			)
		);
	}

	/**
	 * The sheet as HTML (also used by tests).
	 *
	 * @param array<int, array{0:int, 1:int}> $items [ product id, copies ].
	 * @param array<string, mixed>            $args  layout, skip (labels already used on the first sheet), copies (per product, 1–100).
	 * @return string
	 */
	public static function html( array $items, array $args = array() ) {
		$layout   = self::layout( isset( $args['layout'] ) ? (string) $args['layout'] : '' );
		$per_page = max( 1, (int) $layout['cols'] * (int) $layout['rows'] );
		$skip     = min( $per_page - 1, max( 0, isset( $args['skip'] ) ? (int) $args['skip'] : 0 ) );
		$copies   = min( 100, max( 1, isset( $args['copies'] ) ? (int) $args['copies'] : 1 ) );

		$labels = array();
		foreach ( $items as $item ) {
			$product = wc_get_product( (int) $item[0] );
			if ( ! $product ) {
				continue;
			}
			$label = self::label( $product, $layout );
			$times = min( max( 1, (int) $item[1] ) * $copies, self::MAX_LABELS - count( $labels ) );
			for ( $i = 0; $i < $times; $i++ ) {
				$labels[] = $label;
			}
		}

		$cells = array_merge( array_fill( 0, $skip, null ), $labels );
		$pages = $cells ? array_chunk( $cells, $per_page ) : array();
		if ( ! $labels ) {
			$pages = array();
		}

		return View::admin(
			'pdf.labels',
			array(
				'layout' => $layout,
				'pages'  => $pages,
				'total'  => count( $labels ),
			)
		);
	}

	/**
	 * One label: name, code and the barcode sized to the label.
	 *
	 * @param \WC_Product          $product Product.
	 * @param array<string, mixed> $layout  Layout.
	 * @return array<string, mixed>
	 */
	public static function label( $product, array $layout ) {
		$inner = (float) $layout['width'] - 4; // 2 mm padding each side.
		$code  = self::code( $product );
		$size  = self::moduleSize( $code, $inner );
		if ( ! $size ) {
			$code = self::ownCode( (int) $product->get_id() );
			$size = self::moduleSize( $code, $inner );
		}
		$size = $size ? $size : self::MIN_MODULE;

		// Bars take what is left of the height after the name (two lines), the code line and the margins.
		$bar_mm  = max( 6, min( 15, (float) $layout['height'] - self::NAME_TOP - self::NAME_HEIGHT - self::NAME_GAP - 0.5 - self::CODE_HEIGHT - 1 ) );
		$bar_mod = max( 1, (int) round( $bar_mm / $size ) );
		$modules = Code128::modules( $code );

		return array(
			'name'    => self::nameLines( wp_strip_all_tags( $product->get_name() ), (float) $layout['width'] ),
			'code'    => $code,
			'svg'     => 'data:image/svg+xml;base64,' . base64_encode( Code128::svg( $code, $bar_mod ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Data URI of a generated image.
			'width'   => round( $modules * $size, 3 ),
			'height'  => round( $bar_mod * $size, 3 ),
			'module'  => $size,
			'product' => (int) $product->get_id(),
		);
	}

	/**
	 * A product name as at most two lines that fit the label, the second
	 * ending with "…" when the name is longer.
	 *
	 * @param string $name  Name.
	 * @param float  $width Label width in mm.
	 * @return string[]
	 */
	public static function nameLines( $name, $width ) {
		$per_line = max( 8, (int) floor( ( $width - 4 ) / 1.4 ) ); // About 1.4 mm a character at 6.5 pt.
		$words    = preg_split( '/\s+/u', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY );
		$lines    = array( '' );
		foreach ( $words ? $words : array() as $word ) {
			$last = count( $lines ) - 1;
			$join = '' === $lines[ $last ] ? $word : $lines[ $last ] . ' ' . $word;
			if ( mb_strlen( $join ) <= $per_line ) {
				$lines[ $last ] = $join;
				continue;
			}
			if ( '' === $lines[ $last ] ) {
				$lines[ $last ] = $word; // One long word: cut below.
				continue;
			}
			$lines[] = $word;
		}
		$more  = count( $lines ) > 2;
		$lines = array_slice( $lines, 0, 2 );
		foreach ( $lines as $i => $line ) {
			$cut = mb_strlen( $line ) > $per_line || ( $more && 1 === $i );
			if ( $cut ) {
				$lines[ $i ] = rtrim( mb_substr( $line, 0, $per_line - 1 ) ) . '…';
			}
		}
		return array_values(
			array_filter(
				$lines,
				static function ( $line ) {
					return '' !== $line;
				}
			)
		);
	}

	/**
	 * Bar width in mm for a code in the given width, 0 when the bars would be
	 * narrower than MIN_MODULE.
	 *
	 * @param string $code  Code.
	 * @param float  $width Available width in mm.
	 * @return float
	 */
	public static function moduleSize( $code, $width ) {
		$modules = Code128::modules( $code );
		if ( ! $modules ) {
			return 0.0;
		}
		$size = min( self::MAX_MODULE, $width / $modules );
		return $size < self::MIN_MODULE ? 0.0 : floor( $size * 1000 ) / 1000;
	}

	/*
	 * ------------------------------------------------------------------
	 * Products list bulk action.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Adds "Print stock labels" to the products list bulk actions.
	 *
	 * @param array<string, string> $actions Bulk actions.
	 * @return array<string, string>
	 */
	public static function addBulkAction( $actions ) {
		if ( self::canPrint( 'products' ) ) {
			$actions[ self::BULK_ACTION ] = __( 'Print stock labels', 'stock-audit-for-woocommerce' );
		}
		return $actions;
	}

	/**
	 * Sends the picked products to the label sheet.
	 *
	 * WordPress checks the bulk-posts nonce before this filter runs.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Bulk action.
	 * @param int[]  $post_ids Picked products.
	 * @return string
	 */
	public static function handleBulkAction( $redirect, $action, $post_ids ) {
		if ( self::BULK_ACTION !== $action || ! self::canPrint( 'products' ) || ! $post_ids ) {
			return $redirect;
		}
		return self::url( 'products', array_map( 'absint', (array) $post_ids ) );
	}
}
