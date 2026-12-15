/**
 * CSV / Excel / PDF buttons for a report (SPEC 7.9). A click queues a
 * background export with the screen's filters, waits for it (asking the
 * server, which also builds a waiting step) and starts the download. Any
 * size works; the file stays under Stock Audit Tools for 7 days.
 */
import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post } from '../api';
import { qty } from '../format';

const FORMATS = [
	[ 'csv', 'CSV' ],
	[ 'xlsx', 'Excel' ],
	[ 'pdf', 'PDF' ],
];

/**
 * Export buttons.
 *
 * @param {Object} props
 * @param {string} props.report  ledger, period, variance, shrinkage, valuation or price_history.
 * @param {Object} props.filters The screen's filters.
 * @param {string} props.label   Text before the buttons.
 */
export default function ExportButtons( { report, filters, label } ) {
	const [ job, setJob ] = useState( null );
	const [ error, setError ] = useState( '' );
	const timer = useRef( null );

	useEffect( () => () => window.clearTimeout( timer.current ), [] );

	const follow = ( id ) => {
		get( '/exports/' + id )
			.then( ( row ) => {
				setJob( row );
				if ( row.status === 'done' && row.download_url ) {
					window.location.href = row.download_url;
				} else if ( row.status === 'failed' ) {
					setError(
						row.error ||
							__(
								'The export failed.',
								'stock-audit-for-woocommerce'
							)
					);
				} else {
					timer.current = window.setTimeout(
						() => follow( id ),
						1500
					);
				}
			} )
			.catch( ( e ) => setError( e.message ) );
	};

	const start = ( format ) => {
		setError( '' );
		window.clearTimeout( timer.current );
		post( '/exports', { report, format, filters: clean( filters ) } )
			.then( ( row ) => {
				setJob( row );
				follow( row.id );
			} )
			.catch( ( e ) => setError( e.message ) );
	};

	const working = job && [ 'queued', 'running' ].includes( job.status );

	return (
		<div className="ext-sia-export-links">
			<span>
				{ label || __( 'Download:', 'stock-audit-for-woocommerce' ) }
			</span>
			{ FORMATS.map( ( [ format, name ] ) => (
				<Button
					key={ format }
					variant="secondary"
					isBusy={ working && job.format === format }
					disabled={ working }
					onClick={ () => start( format ) }
				>
					{ name }
				</Button>
			) ) }
			{ working && (
				<span className="ext-sia-muted" aria-live="polite">
					{ job.rows
						? sprintf(
								/* translators: %s: rows written so far */
								__(
									'Preparing… %s rows',
									'stock-audit-for-woocommerce'
								),
								qty( job.rows )
						  )
						: __( 'Preparing…', 'stock-audit-for-woocommerce' ) }
				</span>
			) }
			{ job && job.status === 'done' && job.download_url && (
				<span className="ext-sia-muted" aria-live="polite">
					<a href={ job.download_url }>{ job.file_name }</a>
				</span>
			) }
			{ error && (
				<span className="ext-sia-diff ext-sia-diff--down" role="alert">
					{ error }
				</span>
			) }
		</div>
	);
}

/**
 * Filters without empty values.
 *
 * @param {Object} filters Filters.
 * @return {Object} Filters.
 */
function clean( filters ) {
	const out = {};
	Object.keys( filters || {} ).forEach( ( key ) => {
		const value = filters[ key ];
		if (
			value !== '' &&
			value !== null &&
			value !== undefined &&
			! ( Array.isArray( value ) && ! value.length )
		) {
			out[ key ] = value;
		}
	} );
	return out;
}
