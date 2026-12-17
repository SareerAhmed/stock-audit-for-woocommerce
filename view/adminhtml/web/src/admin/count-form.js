/**
 * New count form (templates/admin/counts/form.php): the product list,
 * the "open now / later" choice and the sales scope. behaviors.js sends
 * the form; this adds what plain fields cannot say.
 */
import { __ } from '@wordpress/i18n';
import adder from './adder';

/**
 * Adds a product to the chip list (once).
 *
 * @param {Element} list The chip list.
 * @param {Object}  row  Product from the API.
 */
function addChip( list, row ) {
	if ( list.querySelector( `input[value="${ row.id }"]` ) ) {
		return;
	}
	const li = document.createElement( 'li' );
	li.append( row.name + ' ' );
	const input = document.createElement( 'input' );
	input.type = 'hidden';
	input.name = 'scope[product][]';
	input.value = row.id;
	input.dataset.type = 'int';
	const remove = document.createElement( 'button' );
	remove.type = 'button';
	remove.className = 'button-link ext-sia-link-danger';
	remove.textContent = '×';
	remove.setAttribute(
		'aria-label',
		__( 'Remove', 'stock-audit-for-woocommerce' ) + ' ' + row.name
	);
	remove.addEventListener( 'click', () => li.remove() );
	li.append( input, remove );
	list.appendChild( li );
}

/**
 * Value of the checked radio of a name.
 *
 * @param {HTMLFormElement} form Form.
 * @param {string}          name Name.
 * @return {string} Value.
 */
function checked( form, name ) {
	const field = form.querySelector( `input[name="${ name }"]:checked` );
	return field ? field.value : '';
}

/**
 * Starts the new count form, if the page has one.
 */
export default function countForm() {
	const form = document.querySelector( 'form[data-ext-sia-count-form]' );
	if ( ! form ) {
		return;
	}
	const list = form.querySelector( '[data-ext-sia-chips]' );
	const box = form.querySelector( '[data-ext-sia-adder]' );
	if ( box && list ) {
		adder( box, ( row ) => addChip( list, row ) );
	}
	const submit = form.querySelector( 'button[type="submit"]' );
	const label = () => {
		submit.textContent =
			checked( form, 'when' ) === 'now'
				? submit.dataset.labelNow
				: submit.dataset.labelLater;
	};
	form.addEventListener( 'change', label );
	label();

	form.addEventListener( 'ext-sia-body', ( event ) => {
		const body = event.detail.body;
		const when = checked( form, 'when' );
		body.scope = body.scope || {};
		body.open = when === 'now';
		if ( when !== 'later' ) {
			delete body.scheduled_for;
		} else if ( ! body.scheduled_for ) {
			event.detail.cancel = __(
				'Pick the date and time the count opens.',
				'stock-audit-for-woocommerce'
			);
			return;
		}
		const kind = checked( form, 'kind' );
		if ( kind === 'cycle' && ! ( body.scope.product || [] ).length ) {
			event.detail.cancel = __(
				'Add at least one product to count.',
				'stock-audit-for-woocommerce'
			);
			return;
		}
		const sales = form.querySelector( '[name="sales"]' );
		if ( kind === 'partial' && sales && sales.value ) {
			body.scope[ sales.value ] = {
				limit:
					parseInt(
						form.querySelector( '[name="sales_limit"]' ).value,
						10
					) || 50,
				days:
					parseInt(
						form.querySelector( '[name="sales_days"]' ).value,
						10
					) || 90,
			};
		}
	} );
}
