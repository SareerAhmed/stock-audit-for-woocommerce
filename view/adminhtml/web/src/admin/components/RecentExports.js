/**
 * The current user's recent exports, kept 7 days, with download links.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get } from '../api';
import { dateTime, qty } from '../format';

export default function RecentExports() {
	const [ list, setList ] = useState( null );

	useEffect( () => {
		get( '/exports' )
			.then( setList )
			.catch( () => setList( [] ) );
	}, [] );

	return (
		<section className="ext-sia-panel-box" id="exports">
			<h3>{ __( 'Your exports', 'stock-audit-for-woocommerce' ) }</h3>
			<p className="ext-sia-muted">
				{ __(
					'Files from the Download buttons on the ledger and report pages, kept for 7 days.',
					'stock-audit-for-woocommerce'
				) }
			</p>
			{ list && ! list.length && (
				<p>
					{ __( 'No exports yet.', 'stock-audit-for-woocommerce' ) }
				</p>
			) }
			{ list && list.length > 0 && (
				<table className="widefat striped">
					<tbody>
						{ list.map( ( row ) => (
							<tr key={ row.id }>
								<td>
									{ row.download_url ? (
										<a href={ row.download_url }>
											{ row.file_name }
										</a>
									) : (
										row.file_name
									) }
								</td>
								<td>{ dateTime( row.created_at ) }</td>
								<td className="num">
									{ row.status === 'done'
										? sprintf(
												/* translators: %s: rows */
												__(
													'%s rows',
													'stock-audit-for-woocommerce'
												),
												qty( row.rows )
										  )
										: row.error || row.status }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
		</section>
	);
}
