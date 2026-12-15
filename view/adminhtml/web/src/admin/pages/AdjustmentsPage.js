/**
 * Stock Adjustments page (SPEC 7.2): new adjustment, goods received, and the
 * list with approvals and undo. The tab is kept in the URL (?tab=).
 */
import { Notice, TabPanel } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get } from '../api';
import AdjustmentForm from '../components/AdjustmentForm';
import AdjustmentList, { statusLabel } from '../components/AdjustmentList';
import TransferForm from '../components/TransferForm';

const TABS = [ 'adjust', 'receive', 'transfer', 'history' ];

/**
 * Tab from the URL.
 *
 * @return {string} Tab name.
 */
function tabFromUrl() {
	const tab = new URLSearchParams( window.location.search ).get( 'tab' );
	return TABS.includes( tab ) ? tab : 'adjust';
}

export default function AdjustmentsPage() {
	const [ reasons, setReasons ] = useState( [] );
	const [ notice, setNotice ] = useState( null );
	const [ refreshKey, setRefreshKey ] = useState( 0 );
	const [ tab, setTab ] = useState( tabFromUrl );

	useEffect( () => {
		get( '/reasons' )
			.then( setReasons )
			.catch( () => setReasons( [] ) );
	}, [] );

	const select = ( name ) => {
		setTab( name );
		const url = new URL( window.location.href );
		url.searchParams.set( 'tab', name );
		window.history.replaceState( null, '', url.toString() );
	};

	const saved = ( item ) => {
		setRefreshKey( ( key ) => key + 1 );
		let text;
		if ( item.status === 'pending' ) {
			text = __(
				'Saved as "Pending approval". No stock has changed yet.',
				'stock-audit-for-woocommerce'
			);
		} else if ( item.status === 'applying' ) {
			text = __(
				'Saved. The products are being updated in the background; the list shows when it is done.',
				'stock-audit-for-woocommerce'
			);
		} else {
			text = sprintf(
				/* translators: 1: adjustment id, 2: status */
				__( 'Adjustment #%1$d: %2$s.', 'stock-audit-for-woocommerce' ),
				item.id,
				statusLabel( item.status )
			);
		}
		setNotice( { text, url: item.ledger_url } );
	};

	return (
		<div className="ext-sia-adjustments-page">
			<p className="ext-sia-intro">
				{ __(
					'Change stock for any number of products with one reason, receive goods, approve held adjustments and undo applied ones. Every change is written to the stock ledger.',
					'stock-audit-for-woocommerce'
				) }
			</p>
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( null ) }>
					{ notice.text }{ ' ' }
					{ notice.url && (
						<a href={ notice.url }>
							{ __(
								'See it in the ledger',
								'stock-audit-for-woocommerce'
							) }
						</a>
					) }
				</Notice>
			) }
			<TabPanel
				className="ext-sia-tabs"
				initialTabName={ tab }
				onSelect={ select }
				tabs={ [
					{
						name: 'adjust',
						title: __(
							'New adjustment',
							'stock-audit-for-woocommerce'
						),
					},
					{
						name: 'receive',
						title: __(
							'Goods received',
							'stock-audit-for-woocommerce'
						),
					},
					{
						name: 'transfer',
						title: __( 'Transfer', 'stock-audit-for-woocommerce' ),
					},
					{
						name: 'history',
						title: __(
							'Adjustments and approvals',
							'stock-audit-for-woocommerce'
						),
					},
				] }
			>
				{ ( current ) => {
					if ( current.name === 'transfer' ) {
						return <TransferForm />;
					}
					if ( current.name === 'history' ) {
						return (
							<AdjustmentList
								refreshKey={ refreshKey }
								initialStatus=""
							/>
						);
					}
					const kind =
						current.name === 'receive' ? 'receipt' : 'adjustment';
					return (
						<AdjustmentForm
							key={ kind }
							kind={ kind }
							reasons={ reasons.filter(
								( reason ) =>
									reason.status === 'active' &&
									( kind === 'adjustment' ||
										reason.direction !== 'out' )
							) }
							onSaved={ saved }
						/>
					);
				} }
			</TabPanel>
		</div>
	);
}
