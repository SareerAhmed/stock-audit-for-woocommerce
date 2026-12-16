/**
 * Ledger lines table. Read-only: the only action is "Correct", which adds a
 * new linked line.
 */
import { Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { dateTime, money, qty, settingText, typeLabel } from '../format';

/**
 * @param {Object}   props
 * @param {Array}    props.lines      Lines.
 * @param {boolean}  props.canCorrect Whether the user may add corrections.
 * @param {Function} props.onCorrect  Called with a line.
 * @param {Function} props.onFilter   Called with (key, value) to filter by a cell.
 */
export default function LedgerTable( {
	lines,
	canCorrect,
	onCorrect,
	onFilter,
} ) {
	return (
		<table className="wp-list-table widefat fixed striped ext-sia-ledger">
			<thead>
				<tr>
					<th scope="col" className="ext-sia-col-date">
						{ __( 'Date', 'stock-audit-for-woocommerce' ) }
					</th>
					<th scope="col" className="ext-sia-col-product">
						{ __( 'Product', 'stock-audit-for-woocommerce' ) }
					</th>
					<th scope="col" className="ext-sia-col-num">
						{ __( 'Change', 'stock-audit-for-woocommerce' ) }
					</th>
					<th scope="col" className="ext-sia-col-num">
						{ __( 'Stock', 'stock-audit-for-woocommerce' ) }
					</th>
					<th scope="col">
						{ __( 'Source', 'stock-audit-for-woocommerce' ) }
					</th>
					<th scope="col">
						{ __(
							'Reason and note',
							'stock-audit-for-woocommerce'
						) }
					</th>
					<th scope="col">
						{ __( 'User', 'stock-audit-for-woocommerce' ) }
					</th>
					<th scope="col">
						{ __( 'Reference', 'stock-audit-for-woocommerce' ) }
					</th>
					<th scope="col" className="ext-sia-col-num">
						{ __( 'Unit cost', 'stock-audit-for-woocommerce' ) }
					</th>
					{ canCorrect && (
						<th scope="col" className="ext-sia-col-action">
							<span className="screen-reader-text">
								{ __(
									'Actions',
									'stock-audit-for-woocommerce'
								) }
							</span>
						</th>
					) }
				</tr>
			</thead>
			<tbody>
				{ lines.map( ( line ) => (
					<tr
						key={ line.id }
						className={ line.is_rebuilt ? 'is-rebuilt' : '' }
					>
						<td>
							{ dateTime( line.created_at ) }
							<div className="ext-sia-muted">#{ line.id }</div>
						</td>
						<td>
							{ line.edit_url ? (
								<a href={ line.edit_url }>
									{ line.product_name }
								</a>
							) : (
								line.product_name
							) }
							{ line.sku && (
								<div className="ext-sia-muted">
									{ line.sku }
								</div>
							) }
							{ line.location && (
								<div className="ext-sia-muted">
									{ line.location }
								</div>
							) }
							<Button
								variant="link"
								className="ext-sia-cell-filter"
								onClick={ () =>
									onFilter( 'product', [ line.product_id ] )
								}
							>
								{ __(
									'Only this product',
									'stock-audit-for-woocommerce'
								) }
							</Button>
						</td>
						{ line.setting ? (
							<td colSpan="2" className="ext-sia-setting">
								{ settingText( line ) }
							</td>
						) : (
							<>
								<td
									className={
										'ext-sia-col-num ' +
										( line.qty_change < 0
											? 'is-out'
											: 'is-in' )
									}
								>
									{ qty( line.qty_change, true ) }
								</td>
								<td className="ext-sia-col-num">
									{ qty( line.qty_before ) } →{ ' ' }
									{ qty( line.qty_after ) }
								</td>
							</>
						) }
						<td>
							<strong>{ typeLabel( line.type ) }</strong>
							{ line.source && line.source !== line.type && (
								<div className="ext-sia-muted">
									{ line.source_label || line.source }
								</div>
							) }
							{ line.is_rebuilt && (
								<div className="ext-sia-badge">
									{ __(
										'Rebuilt',
										'stock-audit-for-woocommerce'
									) }
								</div>
							) }
						</td>
						<td>
							{ line.reason && <div>{ line.reason }</div> }
							{ line.note && (
								<div className="ext-sia-note">
									{ line.note }
								</div>
							) }
							{ line.photo_url && (
								<a
									href={ line.photo_url }
									target="_blank"
									rel="noreferrer"
								>
									<img
										src={ line.photo_url }
										alt={ __(
											'Photo',
											'stock-audit-for-woocommerce'
										) }
										className="ext-sia-thumb"
									/>
								</a>
							) }
						</td>
						<td>
							{ line.user ||
								( line.user_id
									? '#' + line.user_id
									: __(
											'System',
											'stock-audit-for-woocommerce'
									  ) ) }
						</td>
						<td>
							{ line.order_id && (
								<div>
									{ line.order_url ? (
										<a href={ line.order_url }>
											{ sprintf(
												/* translators: %d: order number */
												__(
													'Order #%d',
													'stock-audit-for-woocommerce'
												),
												line.order_id
											) }
										</a>
									) : (
										sprintf(
											/* translators: %d: order number */
											__(
												'Order #%d',
												'stock-audit-for-woocommerce'
											),
											line.order_id
										)
									) }
								</div>
							) }
							{ line.event_id && line.event_lines > 1 && (
								<Button
									variant="link"
									onClick={ () =>
										onFilter(
											'event',
											String( line.event_id )
										)
									}
								>
									{
										/* translators: %d: number of lines */ sprintf(
											__(
												'Group of %d lines',
												'stock-audit-for-woocommerce'
											),
											line.event_lines
										)
									}
								</Button>
							) }
							{ line.corrects_id && (
								<div>
									{ sprintf(
										/* translators: %d: ledger line id */
										__(
											'Corrects #%d',
											'stock-audit-for-woocommerce'
										),
										line.corrects_id
									) }
								</div>
							) }
							{ line.ref_type === 'api_key' && (
								<div className="ext-sia-muted">
									{ __(
										'API key',
										'stock-audit-for-woocommerce'
									) }
								</div>
							) }
						</td>
						<td className="ext-sia-col-num">
							{ money( line.unit_cost ) }
						</td>
						{ canCorrect && (
							<td className="ext-sia-col-action">
								<Button
									variant="secondary"
									size="small"
									onClick={ () => onCorrect( line ) }
								>
									{ __(
										'Correct',
										'stock-audit-for-woocommerce'
									) }
								</Button>
							</td>
						) }
					</tr>
				) ) }
			</tbody>
		</table>
	);
}
