/**
 * Number, money and date formatting with the store's settings.
 */
import { __, sprintf } from '@wordpress/i18n';

const boot = window.EXT_SIA_admin || {};

/**
 * Quantity without trailing zeros, with a sign when asked.
 *
 * @param {number}  value Value.
 * @param {boolean} sign  Show + for positive values.
 * @return {string} Formatted quantity.
 */
export function qty( value, sign = false ) {
	const number = Number( value ) || 0;
	const text = new Intl.NumberFormat( boot.locale || undefined, {
		maximumFractionDigits: 4,
	} ).format( number );
	return sign && number > 0 ? '+' + text : text;
}

/**
 * Money in the store currency.
 *
 * @param {number|null} value Value.
 * @return {string} Formatted amount, or an em dash.
 */
export function money( value ) {
	if ( value === null || value === undefined ) {
		return '—';
	}
	const c = boot.currency || {};
	const decimals = Number.isInteger( c.decimals ) ? c.decimals : 2;
	const parts = Math.abs( Number( value ) ).toFixed( decimals ).split( '.' );
	parts[ 0 ] = parts[ 0 ].replace(
		/\B(?=(\d{3})+(?!\d))/g,
		c.thousands || ','
	);
	const amount =
		( Number( value ) < 0 ? '-' : '' ) + parts.join( c.decimal || '.' );
	const symbol = c.symbol || '';
	switch ( c.position ) {
		case 'right':
			return amount + symbol;
		case 'left_space':
			return symbol + ' ' + amount;
		case 'right_space':
			return amount + ' ' + symbol;
		default:
			return symbol + amount;
	}
}

/**
 * Date and time in the site time zone.
 *
 * @param {string} iso RFC 3339 date (UTC).
 * @return {string} Formatted date.
 */
export function dateTime( iso ) {
	if ( ! iso ) {
		return '';
	}
	const options = { dateStyle: 'medium', timeStyle: 'short' };
	if ( boot.timezone && /^[A-Za-z_]+\/[A-Za-z_]+/.test( boot.timezone ) ) {
		options.timeZone = boot.timezone;
	}
	try {
		return new Intl.DateTimeFormat(
			boot.locale || undefined,
			options
		).format( new Date( utc( iso ) ) );
	} catch ( e ) {
		return iso;
	}
}

/**
 * The server sends UTC times without a zone (WordPress's
 * mysql_to_rfc3339()); without one, a browser would read them as its own
 * local time. Marks them as UTC.
 *
 * @param {string} iso Date and time.
 * @return {string} With a time zone.
 */
export function utc( iso ) {
	const text = String( iso );
	return /T\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/.test( text ) ? text + 'Z' : text;
}

/**
 * Human label for a line type.
 *
 * @param {string} type Type.
 * @return {string} Label.
 */
export function typeLabel( type ) {
	const labels = {
		sale: __( 'Sale', 'stock-audit-for-woocommerce' ),
		cancel: __( 'Cancelled order', 'stock-audit-for-woocommerce' ),
		refund: __( 'Refund', 'stock-audit-for-woocommerce' ),
		order_edit: __( 'Order edit', 'stock-audit-for-woocommerce' ),
		manual: __( 'Manual edit', 'stock-audit-for-woocommerce' ),
		api: __( 'API', 'stock-audit-for-woocommerce' ),
		import: __( 'CSV import', 'stock-audit-for-woocommerce' ),
		cli: __( 'WP-CLI', 'stock-audit-for-woocommerce' ),
		cron: __( 'Scheduled task', 'stock-audit-for-woocommerce' ),
		plugin: __( 'Plugin', 'stock-audit-for-woocommerce' ),
		direct_meta: __( 'Direct meta write', 'stock-audit-for-woocommerce' ),
		direct_db: __(
			'Direct database change',
			'stock-audit-for-woocommerce'
		),
		setting: __( 'Setting change', 'stock-audit-for-woocommerce' ),
		correction: __( 'Correction', 'stock-audit-for-woocommerce' ),
		adjustment: __( 'Adjustment', 'stock-audit-for-woocommerce' ),
		count: __( 'Stock count', 'stock-audit-for-woocommerce' ),
		receipt: __( 'Goods received', 'stock-audit-for-woocommerce' ),
		transfer_in: __( 'Transfer in', 'stock-audit-for-woocommerce' ),
		transfer_out: __( 'Transfer out', 'stock-audit-for-woocommerce' ),
		rebuilt: __( 'Rebuilt opening balance', 'stock-audit-for-woocommerce' ),
		count_undo: __( 'Count undone', 'stock-audit-for-woocommerce' ),
		adjustment_undo: __(
			'Adjustment undone',
			'stock-audit-for-woocommerce'
		),
	};
	return labels[ type ] || type;
}

/**
 * Human text for a setting line.
 *
 * @param {Object} line Ledger line.
 * @return {string} Text.
 */
export function settingText( line ) {
	const names = {
		stock_status: __( 'Stock status', 'stock-audit-for-woocommerce' ),
		manage_stock: __( 'Manage stock', 'stock-audit-for-woocommerce' ),
		backorders: __( 'Backorders', 'stock-audit-for-woocommerce' ),
	};
	return sprintf(
		/* translators: 1: setting name, 2: old value, 3: new value */
		__( '%1$s: %2$s → %3$s', 'stock-audit-for-woocommerce' ),
		names[ line.setting ] || line.setting,
		line.old_value ?? '—',
		line.new_value ?? '—'
	);
}
