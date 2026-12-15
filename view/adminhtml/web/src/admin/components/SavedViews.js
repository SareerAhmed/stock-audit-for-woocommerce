/**
 * Saved views: apply, save the current filters under a name, delete.
 */
import {
	Button,
	Modal,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { del, post } from '../api';

/**
 * @param {Object}   props
 * @param {Array}    props.views    Saved views.
 * @param {Object}   props.filters  Applied filters.
 * @param {Function} props.onApply  Called with a view's filters.
 * @param {Function} props.onChange Called with the new list.
 * @param {Function} props.onError  Called with an error message.
 * @param {Function} props.onCopy   Copies the link of the current view.
 */
export default function SavedViews( {
	views,
	filters,
	onApply,
	onChange,
	onError,
	onCopy,
} ) {
	const [ selected, setSelected ] = useState( '' );
	const [ naming, setNaming ] = useState( false );
	const [ name, setName ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	const save = () => {
		setBusy( true );
		post( '/saved-views', { name, filters } )
			.then( ( view ) => {
				onChange( [
					...views.filter( ( v ) => v.id !== view.id ),
					view,
				] );
				setSelected( view.id );
				setNaming( false );
				setName( '' );
			} )
			.catch( ( error ) => onError( error.message ) )
			.finally( () => setBusy( false ) );
	};

	const remove = () => {
		if ( ! selected ) {
			return;
		}
		setBusy( true );
		del( '/saved-views/' + selected )
			.then( () => {
				onChange( views.filter( ( v ) => v.id !== selected ) );
				setSelected( '' );
			} )
			.catch( ( error ) => onError( error.message ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<div className="ext-sia-views">
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Saved views', 'stock-audit-for-woocommerce' ) }
				hideLabelFromVision
				value={ selected }
				options={ [
					{
						value: '',
						label: __(
							'Saved views…',
							'stock-audit-for-woocommerce'
						),
					},
					...views.map( ( view ) => ( {
						value: view.id,
						label: view.name,
					} ) ),
				] }
				onChange={ ( id ) => {
					setSelected( id );
					const view = views.find( ( v ) => v.id === id );
					if ( view ) {
						onApply( view.filters );
					}
				} }
			/>
			<Button
				variant="secondary"
				onClick={ () => setNaming( true ) }
				disabled={ busy }
			>
				{ __( 'Save view', 'stock-audit-for-woocommerce' ) }
			</Button>
			{ selected && (
				<Button
					variant="tertiary"
					isDestructive
					onClick={ remove }
					disabled={ busy }
				>
					{ __( 'Delete view', 'stock-audit-for-woocommerce' ) }
				</Button>
			) }
			<Button variant="tertiary" onClick={ onCopy }>
				{ __( 'Copy link', 'stock-audit-for-woocommerce' ) }
			</Button>
			{ naming && (
				<Modal
					title={ __(
						'Save this view',
						'stock-audit-for-woocommerce'
					) }
					onRequestClose={ () => setNaming( false ) }
					size="small"
				>
					<form
						onSubmit={ ( event ) => {
							event.preventDefault();
							save();
						} }
					>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Name',
								'stock-audit-for-woocommerce'
							) }
							help={ __(
								'A view with the same name is replaced.',
								'stock-audit-for-woocommerce'
							) }
							value={ name }
							onChange={ setName }
						/>
						<div className="ext-sia-modal__actions">
							<Button
								variant="primary"
								type="submit"
								isBusy={ busy }
								disabled={ busy || ! name.trim() }
							>
								{ __( 'Save', 'stock-audit-for-woocommerce' ) }
							</Button>
						</div>
					</form>
				</Modal>
			) }
		</div>
	);
}
