/**
 * Help tips ("?" icons) on the plugin's admin pages. They use WooCommerce's
 * own markup (wc_help_tip(): span.woocommerce-help-tip[data-tip]) and its
 * tipTip script, as on WooCommerce's screens. WooCommerce starts tipTip only
 * on its own screens, so the plugin pages start it here.
 */

/**
 * Starts the help tips under a root element.
 *
 * @param {Document|Element} root Where to look.
 */
export default function tips( root = document ) {
	const $ = window.jQuery;
	if ( ! $ || ! $.fn || typeof $.fn.tipTip !== 'function' ) {
		return;
	}
	$( root )
		.find( '.woocommerce-help-tip' )
		.not( '.ext-sia-tip-ready' )
		.addClass( 'ext-sia-tip-ready' )
		.tipTip( {
			attribute: 'data-tip',
			fadeIn: 50,
			fadeOut: 50,
			delay: 200,
			keepAlive: true,
		} )
		// tipTip listens to the mouse only: show the tip on keyboard focus too.
		.on( 'focus', function () {
			$( this ).trigger( 'mouseenter' );
		} )
		.on( 'blur', function () {
			$( this ).trigger( 'mouseleave' );
		} );
}
