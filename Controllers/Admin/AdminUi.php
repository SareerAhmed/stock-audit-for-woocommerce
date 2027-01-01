<?php
/**
 * Helpers for the server-rendered admin pages
 *
 * @package EXT_SIA\Controllers\Admin
 */

namespace EXT_SIA\Controllers\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AdminUi
 *
 * Shared helpers for the admin pages (BUILD-PLAN 5.21): reading the
 * plugin's own REST routes from PHP (so pages show exactly what the API
 * gives, with the same permission checks), reading query arguments, and
 * formatting quantities, money, dates and line types.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Admin
 * @since 1.0.0
 */
class AdminUi {

	/**
	 * Calls a route of the plugin's REST API as the current user.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route, e.g. "/ledger".
	 * @param array<string, mixed> $params Query or body arguments.
	 * @return array{ok: bool, data: mixed, status: int, total: int, pages: int, error: string}
	 */
	public static function rest( $method, $route, array $params = array() ) {
		$request = new \WP_REST_Request( strtoupper( $method ), '/ext-sia/v1' . $route );
		if ( 'GET' === strtoupper( $method ) ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}
		$response = rest_do_request( $request );
		$server   = rest_get_server();
		$data     = $server->response_to_data( $response, false );
		$headers  = $response->get_headers();
		$ok       = ! $response->is_error();
		return array(
			'ok'     => $ok,
			'data'   => $ok ? $data : null,
			'status' => (int) $response->get_status(),
			'total'  => isset( $headers['X-WP-Total'] ) ? (int) $headers['X-WP-Total'] : 0,
			'pages'  => isset( $headers['X-WP-TotalPages'] ) ? (int) $headers['X-WP-TotalPages'] : 0,
			'error'  => $ok ? '' : (string) ( is_array( $data ) && isset( $data['message'] ) ? $data['message'] : __( 'Something went wrong.', 'stock-audit-for-woocommerce' ) ),
		);
	}

	/**
	 * Data of a GET route, or a default when it fails.
	 *
	 * @param string               $route    Route.
	 * @param array<string, mixed> $params   Query.
	 * @param mixed                $fallback Default.
	 * @return mixed
	 */
	public static function get( $route, array $params = array(), $fallback = array() ) {
		$result = self::rest( 'GET', $route, $params );
		return $result['ok'] ? $result['data'] : $fallback;
	}

	/**
	 * A query argument as text.
	 *
	 * @param string $key     Key.
	 * @param string $fallback Default.
	 * @return string
	 */
	public static function arg( $key, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen arguments.
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : $fallback;
	}

	/**
	 * A query argument as a positive integer.
	 *
	 * @param string $key      Key.
	 * @param int    $fallback Default.
	 * @return int
	 */
	public static function intArg( $key, $fallback = 0 ) {
		$value = absint( self::arg( $key ) );
		return $value ? $value : $fallback;
	}

	/**
	 * A query argument as a list (comma separated or an array).
	 *
	 * @param string $key  Key.
	 * @param bool   $ints Positive integers only.
	 * @return array<int, int|string>
	 */
	public static function listArg( $key, $ints = false ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only screen arguments, sanitized below.
		$raw  = isset( $_GET[ $key ] ) ? wp_unslash( $_GET[ $key ] ) : '';
		$list = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		$list = array_map( 'sanitize_text_field', array_map( 'strval', $list ) );
		$list = array_values(
			array_filter(
				array_map( 'trim', $list ),
				static function ( $item ) {
					return '' !== $item;
				}
			)
		);
		if ( $ints ) {
			$list = array_values( array_filter( array_map( 'absint', $list ) ) );
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * Prints a help tip ("?" icon; the text shows on hover or keyboard focus),
	 * WooCommerce's own markup from wc_help_tip(). tips.js starts it.
	 *
	 * @param string $text Plain text (escaped here).
	 * @return void
	 */
	public static function tip( $text ) {
		echo self::tipHtml( $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tipHtml() escapes.
	}

	/**
	 * Help tip markup.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	public static function tipHtml( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		if ( '' === $text ) {
			return '';
		}
		if ( function_exists( 'wc_help_tip' ) ) {
			return ' ' . wc_help_tip( $text );
		}
		return sprintf( ' <span class="woocommerce-help-tip" tabindex="0" aria-label="%1$s" data-tip="%1$s"></span>', esc_attr( $text ) );
	}

	/**
	 * Admin URL of a plugin page.
	 *
	 * @param string               $page Page slug.
	 * @param array<string, mixed> $args Query arguments (lists are joined with commas; empty values dropped).
	 * @return string
	 */
	public static function url( $page, array $args = array() ) {
		$query = array( 'page' => $page );
		foreach ( $args as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( ',', $value );
			}
			if ( null === $value || '' === $value || false === $value ) {
				continue;
			}
			$query[ $key ] = true === $value ? '1' : (string) $value;
		}
		return add_query_arg( array_map( 'rawurlencode', $query ), admin_url( 'admin.php' ) );
	}

	/**
	 * Quantity without trailing zeros.
	 *
	 * @param mixed $value Value.
	 * @param bool  $sign  Plus sign for positive values.
	 * @return string
	 */
	public static function qty( $value, $sign = false ) {
		$number = (float) $value;
		$text   = number_format_i18n( $number, 4 );
		$point  = isset( $GLOBALS['wp_locale'] ) ? $GLOBALS['wp_locale']->number_format['decimal_point'] : '.';
		if ( false !== strpos( $text, $point ) ) {
			$text = rtrim( rtrim( $text, '0' ), $point );
		}
		return ( $sign && $number > 0 ? '+' : '' ) . $text;
	}

	/**
	 * Money in the store currency, as plain text.
	 *
	 * @param mixed $value Value; null shows a dash.
	 * @return string
	 */
	public static function money( $value ) {
		if ( null === $value || '' === $value ) {
			return '—';
		}
		return html_entity_decode( wp_strip_all_tags( wc_price( (float) $value ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Percentage.
	 *
	 * @param mixed $value Value (already a percentage).
	 * @return string
	 */
	public static function percent( $value ) {
		if ( null === $value || '' === $value ) {
			return '—';
		}
		/* translators: %s: percentage */
		return sprintf( __( '%s%%', 'stock-audit-for-woocommerce' ), self::qty( round( (float) $value, 1 ) ) );
	}

	/**
	 * Date and time in the site's time zone and format.
	 *
	 * @param string $iso Date from the API (UTC, with or without a zone).
	 * @return string
	 */
	public static function dateTime( $iso ) {
		if ( ! $iso ) {
			return '';
		}
		$text = (string) $iso;
		if ( preg_match( '/T\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/', $text ) ) {
			$text .= 'Z';
		}
		$time = strtotime( $text );
		if ( false === $time ) {
			return (string) $iso;
		}
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	/**
	 * Date in the site's format.
	 *
	 * @param string $iso Date (Y-m-d or RFC 3339).
	 * @return string
	 */
	public static function date( $iso ) {
		if ( ! $iso ) {
			return '';
		}
		$text = (string) $iso;
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $text ) ) {
			$time = strtotime( $text . ' 12:00:00' );
			return false === $time ? $text : (string) date_i18n( get_option( 'date_format' ), $time );
		}
		$full = self::dateTime( $text );
		$time = strtotime( preg_match( '/T\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/', $text ) ? $text . 'Z' : $text );
		return false === $time ? $full : (string) wp_date( get_option( 'date_format' ), $time );
	}

	/**
	 * Label of a ledger line type.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function typeLabel( $type ) {
		$labels = self::typeLabels();
		return isset( $labels[ $type ] ) ? $labels[ $type ] : (string) $type;
	}

	/**
	 * All ledger line type labels.
	 *
	 * @return array<string, string>
	 */
	public static function typeLabels() {
		return array(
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
			'receipt'         => __( 'Goods received', 'stock-audit-for-woocommerce' ),
			'transfer_in'     => __( 'Transfer in', 'stock-audit-for-woocommerce' ),
			'transfer_out'    => __( 'Transfer out', 'stock-audit-for-woocommerce' ),
			'rebuilt'         => __( 'Rebuilt opening balance', 'stock-audit-for-woocommerce' ),
			'count_undo'      => __( 'Count undone', 'stock-audit-for-woocommerce' ),
			'adjustment_undo' => __( 'Adjustment undone', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * Text of a setting change line.
	 *
	 * @param array<string, mixed> $line Ledger line.
	 * @return string
	 */
	public static function settingText( array $line ) {
		$names   = array(
			'stock_status' => __( 'Stock status', 'stock-audit-for-woocommerce' ),
			'manage_stock' => __( 'Manage stock', 'stock-audit-for-woocommerce' ),
			'backorders'   => __( 'Backorders', 'stock-audit-for-woocommerce' ),
		);
		$setting = (string) ( $line['setting'] ?? '' );
		$old     = $line['old_value'] ?? null;
		$new     = $line['new_value'] ?? null;
		return sprintf(
			/* translators: 1: setting name, 2: old value, 3: new value */
			__( '%1$s: %2$s → %3$s', 'stock-audit-for-woocommerce' ),
			$names[ $setting ] ?? $setting,
			null === $old ? '—' : (string) $old,
			null === $new ? '—' : (string) $new
		);
	}

	/**
	 * Filters without empty values (for exports and links).
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, mixed>
	 */
	public static function clean( array $filters ) {
		return array_filter(
			$filters,
			function ( $value ) {
				return ! ( null === $value || '' === $value || false === $value || ( is_array( $value ) && ! $value ) );
			}
		);
	}

	/**
	 * Data attribute value for JSON.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function json( $value ) {
		return (string) wp_json_encode( $value );
	}

	/**
	 * Prints the export menu for one report.
	 *
	 * @param string               $report  Report.
	 * @param array<string, mixed> $filters Filters.
	 * @param string               $label   Name of what is exported.
	 * @return void
	 */
	public static function exportButtons( $report, array $filters, $label = '' ) {
		self::exportMenu(
			array(
				array(
					'report'  => $report,
					'filters' => $filters,
					'label'   => $label ? $label : __( 'This report', 'stock-audit-for-woocommerce' ),
				),
			),
			true
		);
	}

	/**
	 * Prints one "Export" menu with CSV / Excel / PDF buttons for each group.
	 *
	 * @param array<int, array{report: string, filters: array<string, mixed>, label: string}> $groups Groups.
	 * @param bool                                                                            $row    Put it on its own row at the right.
	 * @return void
	 */
	public static function exportMenu( array $groups, $row = false ) {
		foreach ( $groups as $key => $group ) {
			$groups[ $key ]['filters'] = self::clean( $group['filters'] );
		}
		\EXT_SIA\Core\View::adminEcho(
			'admin.parts.export-buttons',
			array(
				'groups' => $groups,
				'row'    => (bool) $row,
			)
		);
	}

	/**
	 * Prints a pager (page numbers) like WordPress list tables.
	 *
	 * @param int                  $current Current page.
	 * @param int                  $pages   Pages.
	 * @param int                  $total   Items.
	 * @param string               $page    Page slug.
	 * @param array<string, mixed> $args    Other query arguments.
	 * @param string               $key     Page argument name.
	 * @return void
	 */
	public static function pager( $current, $pages, $total, $page, array $args, $key = 'paged' ) {
		\EXT_SIA\Core\View::adminEcho(
			'admin.parts.pager',
			array(
				'current' => max( 1, (int) $current ),
				'pages'   => max( 1, (int) $pages ),
				'total'   => (int) $total,
				'url'     => function ( $n ) use ( $page, $args, $key ) {
					return self::url( $page, array_merge( $args, array( $key => $n > 1 ? $n : '' ) ) );
				},
			)
		);
	}

	/**
	 * Terms of a product taxonomy as id => name.
	 *
	 * @param string $taxonomy product_cat or product_tag.
	 * @return array<int, string>
	 */
	public static function terms( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'number'     => 500,
			)
		);
		$out   = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$out[ (int) $term->term_id ] = $term->name;
			}
		}
		return $out;
	}
}
