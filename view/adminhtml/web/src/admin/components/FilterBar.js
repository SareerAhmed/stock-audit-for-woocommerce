/**
 * Ledger filters (SPEC 7.1): product, SKU, category, source, type, reason,
 * user, order, event and dates.
 */
import { Button, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ProductPicker from './ProductPicker';
import TokenSelect from './TokenSelect';
import { typeLabel } from '../format';

/**
 * @param {Object}   props
 * @param {Object}   props.filters  Draft filters.
 * @param {Object}   props.options  Picker values from /ledger/filter-options.
 * @param {Function} props.onChange Called with the new draft.
 * @param {Function} props.onApply  Applies the draft.
 * @param {Function} props.onClear  Clears all filters.
 */
export default function FilterBar( {
	filters,
	options,
	onChange,
	onApply,
	onClear,
} ) {
	const set = ( key, value ) => onChange( { ...filters, [ key ]: value } );
	const list = ( key ) => filters[ key ] || [];

	const categories = ( options.categories || [] ).map( ( c ) => ( {
		value: c.id,
		label: c.name,
	} ) );
	const reasons = ( options.reasons || [] ).map( ( r ) => ( {
		value: r.id,
		label: r.label,
	} ) );
	const users = ( options.users || [] ).map( ( u ) => ( {
		value: u.id,
		label: u.name,
	} ) );
	const locations = ( options.locations || [] ).map( ( l ) => ( {
		value: l.id,
		label: l.name,
	} ) );
	const sources = ( options.sources || [] ).map( ( s ) => ( {
		value: s,
		label: ( options.source_labels || {} )[ s ] || s,
	} ) );
	const types = ( options.types || [] ).map( ( t ) => ( {
		value: t,
		label: typeLabel( t ),
	} ) );

	return (
		<form
			className="ext-sia-filters"
			onSubmit={ ( event ) => {
				event.preventDefault();
				onApply();
			} }
		>
			<div className="ext-sia-filters__grid">
				<div className="ext-sia-filters__wide">
					<ProductPicker
						value={ list( 'product' ) }
						onChange={ ( v ) => set( 'product', v ) }
					/>
				</div>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'SKU', 'stock-audit-for-woocommerce' ) }
					value={ filters.sku || '' }
					onChange={ ( v ) => set( 'sku', v ) }
				/>
				<TokenSelect
					label={ __( 'Categories', 'stock-audit-for-woocommerce' ) }
					options={ categories }
					value={ list( 'category' ) }
					onChange={ ( v ) => set( 'category', v ) }
				/>
				<TokenSelect
					label={ __( 'Types', 'stock-audit-for-woocommerce' ) }
					options={ types }
					value={ list( 'type' ) }
					onChange={ ( v ) => set( 'type', v ) }
				/>
				<TokenSelect
					label={ __( 'Sources', 'stock-audit-for-woocommerce' ) }
					options={ sources }
					value={ list( 'source' ) }
					onChange={ ( v ) => set( 'source', v ) }
				/>
				<TokenSelect
					label={ __( 'Reasons', 'stock-audit-for-woocommerce' ) }
					options={ reasons }
					value={ list( 'reason' ) }
					onChange={ ( v ) => set( 'reason', v ) }
				/>
				<TokenSelect
					label={ __( 'Users', 'stock-audit-for-woocommerce' ) }
					options={ users }
					value={ list( 'user' ) }
					onChange={ ( v ) => set( 'user', v ) }
				/>
				{ locations.length > 0 && (
					<TokenSelect
						label={ __(
							'Locations',
							'stock-audit-for-woocommerce'
						) }
						options={ locations }
						value={ list( 'location' ) }
						onChange={ ( v ) => set( 'location', v ) }
					/>
				) }
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					min="1"
					label={ __(
						'Order number',
						'stock-audit-for-woocommerce'
					) }
					value={ filters.order || '' }
					onChange={ ( v ) => set( 'order', v ) }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					min="1"
					label={ __( 'Event', 'stock-audit-for-woocommerce' ) }
					value={ filters.event || '' }
					onChange={ ( v ) => set( 'event', v ) }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'From', 'stock-audit-for-woocommerce' ) }
					value={ filters.from || '' }
					onChange={ ( v ) => set( 'from', v ) }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'To', 'stock-audit-for-woocommerce' ) }
					value={ filters.to || '' }
					onChange={ ( v ) => set( 'to', v ) }
				/>
			</div>
			<div className="ext-sia-filters__actions">
				<Button variant="primary" type="submit">
					{ __( 'Apply filters', 'stock-audit-for-woocommerce' ) }
				</Button>
				<Button variant="tertiary" onClick={ onClear }>
					{ __( 'Clear', 'stock-audit-for-woocommerce' ) }
				</Button>
			</div>
		</form>
	);
}
