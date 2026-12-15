/**
 * Stock Reports page: shrinkage (SPEC 7.5), count variance (SPEC 7.4), period report and stock
 * valuation / stock as of a date (SPEC 7.1, 7.6), as tabs. The tab is kept
 * in the URL; switching tabs clears the other tab's filters.
 */
import { TabPanel } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import VarianceReport from '../components/VarianceReport';
import PeriodReport from '../components/PeriodReport';
import ValuationReport from '../components/ValuationReport';
import ShrinkageDashboard from '../components/ShrinkageDashboard';

const TABS = [ 'shrinkage', 'variance', 'period', 'valuation' ];

/**
 * Tab from the URL.
 *
 * @return {string} Tab.
 */
function initialTab() {
	const tab = new URLSearchParams( window.location.search ).get( 'tab' );
	return TABS.includes( tab ) ? tab : 'shrinkage';
}

/**
 * Keeps only page and tab in the URL.
 *
 * @param {string} tab Tab.
 */
function selectTab( tab ) {
	const url = new URL( window.location.href );
	const current = url.searchParams.get( 'tab' ) || 'shrinkage';
	if ( current === tab ) {
		return;
	}
	const page = url.searchParams.get( 'page' );
	url.search = '';
	url.searchParams.set( 'page', page );
	url.searchParams.set( 'tab', tab );
	window.history.replaceState( null, '', url.toString() );
}

export default function ReportsPage() {
	const intros = {
		shrinkage: __(
			'The value of missing stock: everything taken away for a reason marked as shrinkage, with its share of sales. Every figure opens the ledger lines behind it.',
			'stock-audit-for-woocommerce'
		),
		variance: __(
			'What counts found against what the system expected, for every applied count: in units, at cost and at retail, with accuracy and the products that are often wrong.',
			'stock-audit-for-woocommerce'
		),
		period: __(
			'Opening stock, everything that moved it and closing stock for a period, in units and at cost. Anything the ledger cannot explain is shown, not hidden.',
			'stock-audit-for-woocommerce'
		),
		valuation: __(
			'Stock and its value at cost and at retail, now or at the end of any past day, worked out from the ledger.',
			'stock-audit-for-woocommerce'
		),
	};
	return (
		<div className="ext-sia-reports-page">
			<TabPanel
				className="ext-sia-tabs"
				initialTabName={ initialTab() }
				onSelect={ selectTab }
				tabs={ [
					{
						name: 'shrinkage',
						title: __( 'Shrinkage', 'stock-audit-for-woocommerce' ),
					},
					{
						name: 'variance',
						title: __(
							'Count variance',
							'stock-audit-for-woocommerce'
						),
					},
					{
						name: 'period',
						title: __(
							'Period report',
							'stock-audit-for-woocommerce'
						),
					},
					{
						name: 'valuation',
						title: __(
							'Stock valuation',
							'stock-audit-for-woocommerce'
						),
					},
				] }
			>
				{ ( tab ) => (
					<>
						<p className="ext-sia-intro">{ intros[ tab.name ] }</p>
						{ tab.name === 'shrinkage' && <ShrinkageDashboard /> }
						{ tab.name === 'variance' && <VarianceReport /> }
						{ tab.name === 'period' && <PeriodReport /> }
						{ tab.name === 'valuation' && <ValuationReport /> }
					</>
				) }
			</TabPanel>
		</div>
	);
}
