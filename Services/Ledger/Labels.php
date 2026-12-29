<?php
/**
 * Labels for ledger values
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Labels
 *
 * Human labels for line types and settings in the PHP-rendered panels (the
 * React app has the same list in src/admin/format.js).
 *
 * @package EXT_SIA
 * @subpackage Services\Ledger
 * @since 1.0.0
 */
class Labels {

	/**
	 * Label of a line type.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function type( $type ) {
		$labels = array(
			'sale'            => __( 'Sale', 'stock-audit-for-woocommerce' ),
			'cancel'          => __( 'Cancelled order', 'stock-audit-for-woocommerce' ),
			'refund'          => __( 'Refund', 'stock-audit-for-woocommerce' ),
			'order_edit'      => __( 'Order edit', 'stock-audit-for-woocommerce' ),
			'manual'          => __( 'Manual edit', 'stock-audit-for-woocommerce' ),
			'api'             => __( 'API', 'stock-audit-for-woocommerce' ),
			'import'          => __( 'CSV import', 'stock-audit-for-woocommerce' ),
			'cli'             => __( 'WP-CLI', 'stock-audit-for-woocommerce' ),
			'cron'            => __( 'Scheduled task', 'stock-audit-for-woocommerce' ),
			'plugin'          => __( 'Plugin', 'stock-audit-for-woocommerce' ),
			'direct_meta'     => __( 'Direct meta write', 'stock-audit-for-woocommerce' ),
			'direct_db'       => __( 'Direct database change', 'stock-audit-for-woocommerce' ),
			'setting'         => __( 'Setting change', 'stock-audit-for-woocommerce' ),
			'correction'      => __( 'Correction', 'stock-audit-for-woocommerce' ),
			'adjustment'      => __( 'Adjustment', 'stock-audit-for-woocommerce' ),
			'count'           => __( 'Stock count', 'stock-audit-for-woocommerce' ),
			'count_undo'      => __( 'Count undone', 'stock-audit-for-woocommerce' ),
			'adjustment_undo' => __( 'Adjustment undone', 'stock-audit-for-woocommerce' ),
			'receipt'         => __( 'Goods received', 'stock-audit-for-woocommerce' ),
			'transfer_in'     => __( 'Transfer in', 'stock-audit-for-woocommerce' ),
			'transfer_out'    => __( 'Transfer out', 'stock-audit-for-woocommerce' ),
			'rebuilt'         => __( 'Rebuilt opening balance', 'stock-audit-for-woocommerce' ),
		);
		return isset( $labels[ $type ] ) ? $labels[ $type ] : (string) $type;
	}

	/**
	 * Label of a stored source key, e.g. "bulk_edit" => "Bulk edit".
	 *
	 * Sources this plugin writes as keys get a label; free text (a count's name,
	 * a WP-CLI command, an import file, an API key's description) is shown as it is.
	 *
	 * @param string $source Stored source.
	 * @return string
	 */
	public static function source( $source ) {
		$source = (string) $source;
		$labels = array(
			'adjustment_screen' => __( 'Adjustment screen', 'stock-audit-for-woocommerce' ),
			'goods_received'    => __( 'Goods received', 'stock-audit-for-woocommerce' ),
			'product_screen'    => __( 'Product screen', 'stock-audit-for-woocommerce' ),
			'variation_screen'  => __( 'Variation screen', 'stock-audit-for-woocommerce' ),
			'quick_edit'        => __( 'Quick edit', 'stock-audit-for-woocommerce' ),
			'bulk_edit'         => __( 'Bulk edit', 'stock-audit-for-woocommerce' ),
			'order_screen'      => __( 'Order screen', 'stock-audit-for-woocommerce' ),
			'admin'             => __( 'WordPress admin', 'stock-audit-for-woocommerce' ),
			'admin_ajax'        => __( 'WordPress admin', 'stock-audit-for-woocommerce' ),
			'checkout'          => __( 'Checkout', 'stock-audit-for-woocommerce' ),
			'store-api'         => __( 'Checkout (blocks)', 'stock-audit-for-woocommerce' ),
			'rest-api'          => __( 'REST API', 'stock-audit-for-woocommerce' ),
			'rest'              => __( 'REST API', 'stock-audit-for-woocommerce' ),
			'wp-cron'           => __( 'Scheduled task', 'stock-audit-for-woocommerce' ),
			'cancelled'         => __( 'Order cancelled', 'stock-audit-for-woocommerce' ),
			'refund'            => __( 'Refund', 'stock-audit-for-woocommerce' ),
			'correction'        => __( 'Correction', 'stock-audit-for-woocommerce' ),
			'transfer'          => __( 'Transfer', 'stock-audit-for-woocommerce' ),
			'rebuilt'           => __( 'Rebuilt from order notes', 'stock-audit-for-woocommerce' ),
			'order_gap'         => __( 'Order notes (recorded later)', 'stock-audit-for-woocommerce' ),
			'summary'           => __( 'Monthly summary', 'stock-audit-for-woocommerce' ),
			'unknown'           => __( 'Unknown', 'stock-audit-for-woocommerce' ),
		);
		if ( isset( $labels[ $source ] ) ) {
			return $labels[ $source ];
		}
		if ( 0 === strpos( $source, 'mu:' ) ) {
			/* translators: %s: must-use plugin file name */
			return sprintf( __( 'Must-use plugin: %s', 'stock-audit-for-woocommerce' ), substr( $source, 3 ) );
		}
		if ( 0 === strpos( $source, 'theme:' ) ) {
			/* translators: %s: theme folder */
			return sprintf( __( 'Theme: %s', 'stock-audit-for-woocommerce' ), substr( $source, 6 ) );
		}
		return $source;
	}

	/**
	 * Text of a setting line, e.g. "Stock status: instock → outofstock".
	 *
	 * @param object|array<string, mixed> $line Line with setting, old_value, new_value.
	 * @return string
	 */
	public static function setting( $line ) {
		$line  = (array) $line;
		$names = array(
			'stock_status' => __( 'Stock status', 'stock-audit-for-woocommerce' ),
			'manage_stock' => __( 'Manage stock', 'stock-audit-for-woocommerce' ),
			'backorders'   => __( 'Backorders', 'stock-audit-for-woocommerce' ),
		);
		$name  = isset( $names[ $line['setting'] ] ) ? $names[ $line['setting'] ] : (string) $line['setting'];
		return sprintf(
			/* translators: 1: setting name, 2: old value, 3: new value */
			__( '%1$s: %2$s → %3$s', 'stock-audit-for-woocommerce' ),
			$name,
			null === $line['old_value'] ? '—' : $line['old_value'],
			null === $line['new_value'] ? '—' : $line['new_value']
		);
	}

	/**
	 * Label of a price history field.
	 *
	 * @param string $field Field.
	 * @return string
	 */
	public static function priceField( $field ) {
		$labels = array(
			'regular'   => __( 'Regular price', 'stock-audit-for-woocommerce' ),
			'sale'      => __( 'Sale price', 'stock-audit-for-woocommerce' ),
			'sale_from' => __( 'Sale starts', 'stock-audit-for-woocommerce' ),
			'sale_to'   => __( 'Sale ends', 'stock-audit-for-woocommerce' ),
			'cost'      => __( 'Cost', 'stock-audit-for-woocommerce' ),
		);
		return isset( $labels[ $field ] ) ? $labels[ $field ] : (string) $field;
	}

	/**
	 * A price history value for display: money for prices and cost, a date
	 * for sale dates, an em dash for empty.
	 *
	 * @param string      $field Field.
	 * @param string|null $value Stored value.
	 * @return string
	 */
	public static function priceValue( $field, $value ) {
		if ( null === $value || '' === $value ) {
			return '—';
		}
		if ( in_array( $field, array( 'sale_from', 'sale_to' ), true ) ) {
			return is_numeric( $value ) ? wp_date( get_option( 'date_format' ), (int) $value ) : (string) $value;
		}
		return is_numeric( $value ) ? html_entity_decode( wp_strip_all_tags( wc_price( (float) $value ) ), ENT_QUOTES, 'UTF-8' ) : (string) $value;
	}

	/**
	 * A ledger admin page URL with filters.
	 *
	 * @param array<string, mixed> $filters Filters (LedgerQuery keys).
	 * @return string
	 */
	public static function ledgerUrl( array $filters = array() ) {
		$args = array( 'page' => 'ext-sia-ledger' );
		foreach ( LedgerQuery::sanitize( $filters ) as $key => $value ) {
			$args[ $key ] = is_array( $value ) ? implode( ',', $value ) : $value;
		}
		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php' ) );
	}
}
