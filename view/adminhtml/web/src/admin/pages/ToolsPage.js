/**
 * Stock Audit Tools page: rebuild past history from orders (SPEC 7.1
 * "Rebuilt history") with progress, the direct database check, scheduled
 * reports and the user's recent exports (SPEC 7.9).
 */
import { Button, Notice, TextControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post } from '../api';
import { dateTime } from '../format';
import ScheduledReports from '../components/ScheduledReports';
import RecentExports from '../components/RecentExports';

/**
 * Status text.
 *
 * @param {Object} p Progress.
 * @return {string} Text.
 */
function statusText( p ) {
	switch ( p.status ) {
		case 'queued':
			return __(
				'Waiting to start in the background.',
				'stock-audit-for-woocommerce'
			);
		case 'running':
			return sprintf(
				/* translators: 1: orders read, 2: orders in all */
				__(
					'Reading orders: %1$d of %2$d.',
					'stock-audit-for-woocommerce'
				),
				p.done,
				p.total
			);
		case 'balancing':
			return __(
				'Working out the stock balances…',
				'stock-audit-for-woocommerce'
			);
		case 'done':
			return sprintf(
				/* translators: 1: orders, 2: ledger lines, 3: products, 4: date */
				__(
					'Done: %1$d orders read, %2$d lines rebuilt for %3$d products (%4$s).',
					'stock-audit-for-woocommerce'
				),
				p.done,
				p.lines,
				p.products,
				p.finished_at ? dateTime( p.finished_at ) : ''
			);
		case 'skipped':
			return __(
				'Turned off in the settings when the plugin was activated.',
				'stock-audit-for-woocommerce'
			);
		default:
			return __( 'Not run yet.', 'stock-audit-for-woocommerce' );
	}
}

export default function ToolsPage() {
	const [ progress, setProgress ] = useState( null );
	const [ months, setMonths ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( '' );

	const load = () =>
		get( '/tools/rebuild-history' )
			.then( ( p ) => {
				setProgress( p );
				setMonths( ( m ) => m || String( p.months ) );
			} )
			.catch( ( e ) => setError( e.message ) );

	useEffect( () => {
		load();
	}, [] );

	// Follow a running rebuild.
	const running =
		progress &&
		[ 'queued', 'running', 'balancing' ].includes( progress.status );
	useEffect( () => {
		if ( ! running ) {
			return undefined;
		}
		const timer = window.setInterval( load, 3000 );
		return () => window.clearInterval( timer );
	}, [ running ] );

	const start = () => {
		setBusy( true );
		setError( '' );
		post( '/tools/rebuild-history', {
			months: parseInt( months, 10 ) || 12,
		} )
			.then( setProgress )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const checkDb = () => {
		setBusy( true );
		post( '/tools/check-db' )
			.then( ( result ) =>
				setNotice(
					sprintf(
						/* translators: %d: changes found */
						__(
							'Database check done: %d changes made outside WordPress found. See Stock Anomalies.',
							'stock-audit-for-woocommerce'
						),
						result.found
					)
				)
			)
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const percent =
		progress && progress.total
			? Math.round( ( progress.done / progress.total ) * 100 )
			: 0;

	return (
		<div className="ext-sia-tools-page">
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( '' ) }>
					{ notice }
				</Notice>
			) }

			<section className="ext-sia-panel-box">
				<h3>
					{ __(
						'Rebuild past history',
						'stock-audit-for-woocommerce'
					) }
				</h3>
				<p>
					{ __(
						'Adds the sales, cancellations, order edits and refunds from before the plugin was installed, read from your orders, so reports have history from day one. Each product starts with a "Rebuilt opening balance" worked back from later stock. Running it again replaces the rebuilt lines; lines recorded live are never touched.',
						'stock-audit-for-woocommerce'
					) }
				</p>
				{ progress && (
					<>
						<p className="ext-sia-muted" aria-live="polite">
							{ statusText( progress ) }
						</p>
						{ running && progress.total > 0 && (
							<div
								className="ext-sia-progress"
								role="progressbar"
								aria-valuenow={ percent }
								aria-valuemin={ 0 }
								aria-valuemax={ 100 }
							>
								<span style={ { width: percent + '%' } } />
							</div>
						) }
						{ progress.since && progress.status === 'done' && (
							<p className="ext-sia-muted">
								{ sprintf(
									/* translators: 1: start date, 2: end date */
									__(
										'Rebuilt from %1$s to %2$s (when the live ledger starts).',
										'stock-audit-for-woocommerce'
									),
									dateTime( progress.since ),
									dateTime( progress.cutoff )
								) }
							</p>
						) }
					</>
				) }
				<div className="ext-sia-toolbar">
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						min={ 1 }
						max={ 120 }
						label={ __(
							'Months back',
							'stock-audit-for-woocommerce'
						) }
						value={ months }
						onChange={ setMonths }
					/>
					<Button
						variant="primary"
						isBusy={ busy && ! running }
						disabled={ busy || running }
						onClick={ start }
					>
						{ progress && progress.status === 'done'
							? __(
									'Rebuild again',
									'stock-audit-for-woocommerce'
							  )
							: __(
									'Rebuild history',
									'stock-audit-for-woocommerce'
							  ) }
					</Button>
				</div>
			</section>

			<section className="ext-sia-panel-box">
				<h3>
					{ __(
						'Direct database check',
						'stock-audit-for-woocommerce'
					) }
				</h3>
				<p>
					{ __(
						"Compares every product's stock with the ledger to find changes made outside WordPress, such as a direct SQL update. It also runs in the background on the interval in the settings.",
						'stock-audit-for-woocommerce'
					) }
				</p>
				<Button
					variant="secondary"
					disabled={ busy }
					onClick={ checkDb }
				>
					{ __( 'Run the check now', 'stock-audit-for-woocommerce' ) }
				</Button>
			</section>
			<ScheduledReports />
			<RecentExports />
		</div>
	);
}
