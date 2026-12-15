/**
 * Stock Audit admin app: mounts the React page named by the root element.
 */
import { createRoot } from '@wordpress/element';
import LedgerPage from './pages/LedgerPage';
import AdjustmentsPage from './pages/AdjustmentsPage';
import CountsPage from './pages/CountsPage';
import ReportsPage from './pages/ReportsPage';
import AnomaliesPage from './pages/AnomaliesPage';
import ToolsPage from './pages/ToolsPage';
import './admin.scss';

const PAGES = {
	ledger: LedgerPage,
	adjustments: AdjustmentsPage,
	counts: CountsPage,
	reports: ReportsPage,
	anomalies: AnomaliesPage,
	tools: ToolsPage,
};

const root = document.getElementById( 'ext-sia-admin-root' );
if ( root ) {
	const Page = PAGES[ root.dataset.page ];
	if ( Page ) {
		createRoot( root ).render( <Page /> );
	}
}
