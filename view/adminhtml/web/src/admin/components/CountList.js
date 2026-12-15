/**
 * Counts, newest first, with a status filter.
 */
import { Button, SelectControl, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { flatten } from '../api';
import { dateTime } from '../format';
import { countStatusLabel, kindLabel, progressOf } from '../countLabels';

const GROUPS = {
	'': [],
	active: [ 'draft', 'open', 'counting', 'paused' ],
	review: [ 'in_review', 'awaiting_approval', 'approved' ],
	done: [ 'applied', 'undone', 'cancelled' ],
};

/**
 * @param {Object}   props
 * @param {Function} props.onOpen Called with a count id.
 */
export default function CountList( { onOpen } ) {
	const [ group, setGroup ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ items, setItems ] = useState( null );
	const [ pages, setPages ] = useState( 1 );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		setItems( null );
		apiFetch( {
			path: addQueryArgs(
				'/ext-sia/v1/counts',
				flatten( { status: GROUPS[ group ], page, per_page: 20 } )
			),
			parse: false,
		} )
			.then( ( response ) => {
				setPages(
					parseInt( response.headers.get( 'X-WP-TotalPages' ), 10 ) ||
						1
				);
				return response.json();
			} )
			.then( setItems )
			.catch( ( e ) => {
				setError( e.message || String( e ) );
				setItems( [] );
			} );
	}, [ group, page ] );

	return (
		<div className="ext-sia-panel-box">
			<div className="ext-sia-toolbar">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Show', 'stock-audit-for-woocommerce' ) }
					value={ group }
					options={ [
						{
							value: '',
							label: __(
								'All counts',
								'stock-audit-for-woocommerce'
							),
						},
						{
							value: 'active',
							label: __(
								'Being prepared or counted',
								'stock-audit-for-woocommerce'
							),
						},
						{
							value: 'review',
							label: __(
								'Recounts and approval',
								'stock-audit-for-woocommerce'
							),
						},
						{
							value: 'done',
							label: __(
								'Applied, undone or cancelled',
								'stock-audit-for-woocommerce'
							),
						},
					] }
					onChange={ ( value ) => {
						setGroup( value );
						setPage( 1 );
					} }
				/>
			</div>
			{ error && <p className="ext-sia-field-error">{ error }</p> }
			{ items === null && <Spinner /> }
			{ items && items.length === 0 && (
				<p className="ext-sia-empty">
					{ __( 'No counts yet.', 'stock-audit-for-woocommerce' ) }
				</p>
			) }
			{ items && items.length > 0 && (
				<table className="widefat striped ext-sia-adjustments ext-sia-counts">
					<thead>
						<tr>
							<th className="ext-sia-col-id">#</th>
							<th>
								{ __( 'Count', 'stock-audit-for-woocommerce' ) }
							</th>
							<th>
								{ __(
									'Status',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th>
								{ __(
									'Progress',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th>
								{ __(
									'Created',
									'stock-audit-for-woocommerce'
								) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ items.map( ( count ) => {
							const progress = progressOf( count );
							return (
								<tr key={ count.id }>
									<td className="ext-sia-col-id">
										{ count.id }
									</td>
									<td>
										<Button
											variant="link"
											onClick={ () => onOpen( count.id ) }
										>
											{ count.title }
										</Button>
										<div className="ext-sia-muted">
											{ kindLabel( count.kind ) }
											{ count.blind &&
												' · ' +
													__(
														'Blind',
														'stock-audit-for-woocommerce'
													) }
											{ count.scheduled_for &&
												count.status === 'draft' &&
												' · ' +
													sprintf(
														/* translators: %s: date */
														__(
															'Opens %s',
															'stock-audit-for-woocommerce'
														),
														dateTime(
															count.scheduled_for
														)
													) }
										</div>
									</td>
									<td>
										<span
											className={
												'ext-sia-badge ext-sia-badge--' +
												count.status
											}
										>
											{ countStatusLabel( count.status ) }
										</span>
									</td>
									<td>
										{ sprintf(
											/* translators: 1: lines counted, 2: all lines */
											__(
												'%1$d of %2$d',
												'stock-audit-for-woocommerce'
											),
											progress.done,
											progress.total
										) }
									</td>
									<td>
										{ dateTime( count.created_at ) }
										<div className="ext-sia-muted">
											{ count.created_by }
										</div>
									</td>
								</tr>
							);
						} ) }
					</tbody>
				</table>
			) }
			{ pages > 1 && (
				<div className="ext-sia-pager">
					<Button
						variant="secondary"
						disabled={ page <= 1 }
						onClick={ () => setPage( page - 1 ) }
					>
						{ __( 'Previous', 'stock-audit-for-woocommerce' ) }
					</Button>
					<span>
						{ sprintf(
							/* translators: 1: page, 2: pages */
							__(
								'Page %1$d of %2$d',
								'stock-audit-for-woocommerce'
							),
							page,
							pages
						) }
					</span>
					<Button
						variant="secondary"
						disabled={ page >= pages }
						onClick={ () => setPage( page + 1 ) }
					>
						{ __( 'Next', 'stock-audit-for-woocommerce' ) }
					</Button>
				</div>
			) }
		</div>
	);
}
