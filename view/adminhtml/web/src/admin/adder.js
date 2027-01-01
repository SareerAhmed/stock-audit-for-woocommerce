/**
 * Product adder (templates/admin/parts/product-adder.php): Enter looks the
 * text up as a SKU or barcode (a scanner types the code and presses
 * Enter); typing two or more letters shows name and SKU matches to click.
 */
import { __ } from '@wordpress/i18n';
import { request, message } from './rest';
import { qty } from './format';

/**
 * Makes an adder work.
 *
 * @param {Element}  box   The [data-ext-sia-adder] element.
 * @param {Function} onAdd Called with a product row from the API.
 */
export default function adder( box, onAdd ) {
	const input = box.querySelector( 'input' );
	const list = box.querySelector( '.ext-sia-adder__matches' );
	const error = box.querySelector( '.ext-sia-adder__error' );
	let timer = 0;

	const clear = () => {
		list.innerHTML = '';
		list.hidden = true;
	};
	const pick = ( row ) => {
		onAdd( row );
		input.value = '';
		clear();
		input.focus();
	};
	const show = ( rows ) => {
		list.innerHTML = '';
		rows.forEach( ( row ) => {
			const li = document.createElement( 'li' );
			const button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'button-link';
			button.textContent = row.name;
			button.disabled = ! row.manage_stock;
			button.addEventListener( 'click', () => pick( row ) );
			const stock = document.createElement( 'span' );
			stock.className = 'ext-sia-adder__stock';
			stock.textContent = row.manage_stock
				? qty( row.stock_quantity )
				: __( 'Stock not tracked', 'stock-audit-for-woocommerce' );
			li.append( button, ' ', stock );
			list.appendChild( li );
		} );
		list.hidden = ! rows.length;
	};

	input.addEventListener( 'input', () => {
		error.textContent = '';
		window.clearTimeout( timer );
		const text = input.value.trim();
		if ( text.length < 2 ) {
			clear();
			return;
		}
		timer = window.setTimeout( () => {
			request(
				'GET',
				'/ext-sia/v1/products/search?search=' +
					encodeURIComponent( text )
			)
				.then( show )
				.catch( clear );
		}, 300 );
	} );
	input.addEventListener( 'keydown', ( event ) => {
		if ( event.key !== 'Enter' ) {
			return;
		}
		event.preventDefault();
		const code = input.value.trim();
		if ( ! code ) {
			return;
		}
		window.clearTimeout( timer );
		request(
			'GET',
			'/ext-sia/v1/products/lookup?code=' + encodeURIComponent( code )
		)
			.then( pick )
			.catch( ( e ) => {
				error.textContent = message( e );
			} );
	} );
}
