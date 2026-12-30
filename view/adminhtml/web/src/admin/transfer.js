/**
 * Transfer form (templates/admin/adjustments/transfer.php): once a product
 * is picked, shows its stock at each of its locations and disables the
 * locations it cannot use; links the result to the ledger.
 */
import { __, sprintf } from '@wordpress/i18n';
import { notice } from './behaviors';
import { request } from './rest';
import { qty } from './format';

/**
 * Starts the transfer form.
 */
export default function transferForm() {
	const form = document.querySelector( 'form[data-ext-sia-transfer]' );
	if ( ! form ) {
		return;
	}
	const product = form.querySelector( '[name="product_id"]' );
	const options = form.querySelectorAll(
		'select[name="from"] option[data-name], select[name="to"] option[data-name]'
	);
	const refresh = () => {
		const id = parseInt( product.value, 10 );
		options.forEach( ( o ) => {
			o.textContent = o.dataset.name;
			o.disabled = false;
		} );
		if ( ! id ) {
			return;
		}
		request( 'GET', '/ext-sia/v1/locations?product=' + id )
			.then( ( list ) => {
				const stock = {};
				list.forEach( ( l ) => ( stock[ l.id ] = l.stock ) );
				options.forEach( ( o ) => {
					o.disabled = stock[ o.value ] === undefined;
					if ( o.disabled && o.selected ) {
						o.parentElement.value = '';
					}
					if ( stock[ o.value ] !== undefined ) {
						o.textContent = sprintf(
							/* translators: 1: location, 2: stock there */
							__(
								'%1$s (%2$s in stock)',
								'stock-audit-for-woocommerce'
							),
							o.dataset.name,
							qty( stock[ o.value ] )
						);
					}
				} );
			} )
			.catch( () => {} );
	};
	if ( window.jQuery ) {
		window.jQuery( product ).on( 'change', refresh );
	}
	product.addEventListener( 'change', refresh );
	form.addEventListener( 'ext-sia-done', ( event ) => {
		const result = event.detail || {};
		form.querySelector( '[name="qty"]' ).value = '';
		form.querySelector( '[name="note"]' ).value = '';
		notice(
			__( 'Transferred.', 'stock-audit-for-woocommerce' ),
			'success',
			null,
			{
				url:
					'admin.php?page=ext-sia-ledger&line=' +
					result.out +
					',' +
					result.in,
				text: __(
					'See it in the ledger',
					'stock-audit-for-woocommerce'
				),
			}
		);
		refresh();
	} );
}
