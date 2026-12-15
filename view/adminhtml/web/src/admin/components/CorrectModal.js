/**
 * Correction of a ledger line: a new line linked to the original (SPEC 7.1).
 * Lines themselves are never edited or deleted.
 */
import {
	Button,
	Modal,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { post } from '../api';
import { qty } from '../format';

/**
 * @param {Object}   props
 * @param {Object}   props.line    Line being corrected.
 * @param {Array}    props.reasons Reasons.
 * @param {Function} props.onClose Closes the modal.
 * @param {Function} props.onDone  Called with the new line.
 */
export default function CorrectModal( { line, reasons, onClose, onDone } ) {
	const [ change, setChange ] = useState( '' );
	const [ reason, setReason ] = useState( '' );
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	const submit = () => {
		setBusy( true );
		setError( '' );
		post( '/ledger/' + line.id + '/corrections', {
			qty_change: Number( change ) || 0,
			reason: reason ? Number( reason ) : undefined,
			note,
		} )
			.then( onDone )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Modal
			title={ sprintf(
				/* translators: %d: ledger line id */
				__( 'Correct line #%d', 'stock-audit-for-woocommerce' ),
				line.id
			) }
			onRequestClose={ onClose }
		>
			<p>
				{ sprintf(
					/* translators: 1: product, 2: quantity change */
					__(
						'%1$s, change %2$s. The original line stays as it is; the correction is added as a new line that points to it.',
						'stock-audit-for-woocommerce'
					),
					line.product_name,
					qty( line.qty_change, true )
				) }
			</p>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			<form
				onSubmit={ ( event ) => {
					event.preventDefault();
					submit();
				} }
			>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					step="any"
					label={ __(
						'Quantity to add or remove',
						'stock-audit-for-woocommerce'
					) }
					help={ __(
						'For example -2 removes two from stock now. Leave empty to correct only the reason or note.',
						'stock-audit-for-woocommerce'
					) }
					value={ change }
					onChange={ setChange }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Reason', 'stock-audit-for-woocommerce' ) }
					value={ reason }
					options={ [
						{
							value: '',
							label: __(
								'No reason',
								'stock-audit-for-woocommerce'
							),
						},
						...reasons
							.filter( ( r ) => r.status === 'active' )
							.map( ( r ) => ( {
								value: String( r.id ),
								label: r.label,
							} ) ),
					] }
					onChange={ setReason }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Note', 'stock-audit-for-woocommerce' ) }
					value={ note }
					onChange={ setNote }
				/>
				<div className="ext-sia-modal__actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'stock-audit-for-woocommerce' ) }
					</Button>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={
							busy ||
							( ! Number( change ) && ! reason && ! note.trim() )
						}
					>
						{ __(
							'Add correction',
							'stock-audit-for-woocommerce'
						) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}
