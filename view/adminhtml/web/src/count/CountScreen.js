/**
 * Counting one count on a phone, tablet or desktop: scan with a camera or a
 * USB / Bluetooth scanner (they type the code and press Enter), or tap a
 * line. Tally mode adds one per scan; quantity mode asks how many. Scans
 * wait in the offline queue until the server has them.
 */
import { Button, Spinner } from '@wordpress/components';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { ask, countStatusLabel } from '../admin/countLabels';
import OfflineQueue from './OfflineQueue';
import Scanner from './Scanner';
import feedback from './feedback';

const boot = window.EXT_SIA_count || {};
const SCANNING = [ 'open', 'counting', 'in_review' ];

/**
 * Number without trailing zeros.
 *
 * @param {number} value Value.
 * @return {string} Text.
 */
function num( value ) {
	return value === null || value === undefined
		? '—'
		: String( Math.round( Number( value ) * 10000 ) / 10000 );
}

/**
 * Every line this person may count.
 *
 * @param {number} id Count id.
 * @return {Promise<Array>} Lines.
 */
async function allLines( id ) {
	let page = 1;
	let out = [];
	for (;;) {
		const rows = await apiFetch( {
			path: `/ext-sia/v1/counts/${ id }/lines?mine=1&per_page=500&page=${ page }`,
		} );
		out = out.concat( rows );
		if ( rows.length < 500 || page > 40 ) {
			return out;
		}
		page++;
	}
}

/**
 * @param {Object}   props
 * @param {number}   props.id     Count id.
 * @param {Function} props.onBack Back to the list of counts.
 */
export default function CountScreen( { id, onBack } ) {
	const [ count, setCount ] = useState( null );
	const [ lines, setLines ] = useState( [] );
	const [ waiting, setWaiting ] = useState( [] );
	const [ offline, setOffline ] = useState( false );
	const [ blocked, setBlocked ] = useState( '' );
	const [ mode, setMode ] = useState( 'tally' );
	const [ code, setCode ] = useState( '' );
	const [ camera, setCamera ] = useState( false );
	const [ asking, setAsking ] = useState( null );
	const [ amount, setAmount ] = useState( '' );
	const [ last, setLast ] = useState( null );
	const [ tab, setTab ] = useState( 'todo' );
	const [ search, setSearch ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const queue = useRef( null );
	const input = useRef();

	const loadCount = useCallback(
		() =>
			apiFetch( { path: `/ext-sia/v1/counts/${ id }` } )
				.then( setCount )
				.catch( ( e ) => setError( e.message ) ),
		[ id ]
	);
	const loadLines = useCallback(
		() =>
			allLines( id )
				.then( setLines )
				.catch( () => {} ),
		[ id ]
	);

	const mergeLine = ( line ) =>
		setLines( ( list ) => {
			const at = list.findIndex( ( l ) => l.id === line.id );
			if ( at < 0 ) {
				return [ ...list, line ];
			}
			const copy = list.slice();
			copy[ at ] = line;
			return copy;
		} );

	useEffect( () => {
		loadCount();
		loadLines();
		queue.current = new OfflineQueue( id, boot.userId, ( event, data ) => {
			if ( event === 'queue' ) {
				setWaiting( [ ...data ] );
			} else if ( event === 'offline' ) {
				setOffline( data );
			} else if ( event === 'blocked' ) {
				setBlocked( data );
			} else if ( event === 'saved' ) {
				mergeLine( data.result.line );
				setLast( {
					ok: true,
					line: data.result.line,
					uuid: data.item.client_uuid,
				} );
			} else if ( event === 'failed' ) {
				feedback( false );
				setLast( {
					ok: false,
					message: data.result.message,
					code: data.item.code,
					uuid: data.item.client_uuid,
				} );
			}
		} );
		setWaiting( [ ...queue.current.items ] );
		queue.current.flush();
		return () => queue.current.destroy();
	}, [ id, loadCount, loadLines ] );

	// See other counters' progress and status changes.
	useEffect( () => {
		const timer = window.setInterval( () => {
			if ( ! document.hidden && ! queue.current.items.length ) {
				loadCount();
				loadLines();
			}
		}, 20000 );
		return () => window.clearInterval( timer );
	}, [ loadCount, loadLines ] );

	const bySku = useMemo( () => {
		const map = {};
		lines.forEach( ( line ) => {
			if ( line.sku ) {
				map[ line.sku.toLowerCase() ] = line;
			}
		} );
		return map;
	}, [ lines ] );

	const pendingFor = ( line ) =>
		waiting
			.filter(
				( item ) =>
					item.mode === 'add' &&
					( item.line_id === line.id ||
						( item.code &&
							line.sku &&
							item.code.toLowerCase() ===
								line.sku.toLowerCase() ) )
			)
			.reduce( ( sum, item ) => sum + Number( item.qty ), 0 );

	const focus = () =>
		window.setTimeout( () => input.current && input.current.focus(), 50 );

	const scanned = ( raw ) => {
		const value = String( raw ).trim();
		if ( ! value ) {
			return;
		}
		setCode( '' );
		if ( mode === 'qty' ) {
			setAsking( {
				code: value,
				line: bySku[ value.toLowerCase() ] || null,
			} );
			setAmount( '' );
			return;
		}
		feedback( true );
		queue.current.add( { code: value, qty: 1, mode: 'add' } );
		setLast( {
			ok: true,
			waiting: true,
			line: bySku[ value.toLowerCase() ] || null,
			code: value,
		} );
		focus();
	};

	const saveAmount = () => {
		const value = parseFloat( String( amount ).replace( ',', '.' ) );
		if ( Number.isNaN( value ) || value < 0 ) {
			return;
		}
		const scan = asking.line
			? { line_id: asking.line.id, qty: value, mode: 'set' }
			: { code: asking.code, qty: value, mode: 'set' };
		feedback( true );
		queue.current.add( scan );
		setLast( {
			ok: true,
			waiting: true,
			line: asking.line,
			code: asking.code,
		} );
		setAsking( null );
		focus();
	};

	const act = ( action, question ) => {
		if ( question && ! ask( question ) ) {
			return;
		}
		apiFetch( {
			path: `/ext-sia/v1/counts/${ id }/${ action }`,
			method: 'POST',
		} )
			.then( setCount )
			.then( loadLines )
			.catch( ( e ) => setError( e.message ) );
	};

	// The camera keeps one callback; it always calls the latest scanned().
	const latest = useRef( scanned );
	latest.current = scanned;
	const onCamera = useCallback( ( value ) => latest.current( value ), [] );

	if ( error && ! count ) {
		return (
			<div className="ext-sia-screen">
				<p className="ext-sia-error">{ error }</p>
				<Button
					variant="secondary"
					className="ext-sia-big-button"
					onClick={ onBack }
				>
					{ __( 'Back', 'stock-audit-for-woocommerce' ) }
				</Button>
			</div>
		);
	}
	if ( ! count ) {
		return <Spinner />;
	}

	const recounting = count.status === 'in_review';
	const canScan = SCANNING.includes( count.status );
	const todo = lines.filter( ( l ) =>
		recounting ? l.status === 'recount' : l.status === 'pending'
	);
	const done = lines.filter( ( l ) => ! todo.includes( l ) );
	const shown = ( tab === 'todo' ? todo : done ).filter(
		( l ) =>
			! search ||
			( l.name + ' ' + l.sku )
				.toLowerCase()
				.includes( search.toLowerCase() )
	);

	return (
		<div className="ext-sia-screen">
			<header className="ext-sia-screen__head">
				<Button
					variant="tertiary"
					onClick={ onBack }
					label={ __( 'All counts', 'stock-audit-for-woocommerce' ) }
				>
					←
				</Button>
				<div className="ext-sia-screen__title">
					<strong>{ count.title }</strong>
					<span>
						{ countStatusLabel( count.status ) }
						{ ' · ' }
						{ sprintf(
							/* translators: 1: lines left, 2: all lines */
							__(
								'%1$d of %2$d left',
								'stock-audit-for-woocommerce'
							),
							todo.length,
							lines.length
						) }
					</span>
				</div>
				<span
					className={
						'ext-sia-sync' +
						( offline || blocked ? ' is-offline' : '' ) +
						( waiting.length ? ' is-waiting' : '' )
					}
					role="status"
				>
					{ waiting.length
						? sprintf(
								/* translators: %d: scans not yet saved */
								_n(
									'%d waiting',
									'%d waiting',
									waiting.length,
									'stock-audit-for-woocommerce'
								),
								waiting.length
						  )
						: __( 'Saved', 'stock-audit-for-woocommerce' ) }
				</span>
			</header>

			{ offline && (
				<p className="ext-sia-banner">
					{ __(
						'No connection. Keep counting: scans are kept on this device and sent when the connection is back.',
						'stock-audit-for-woocommerce'
					) }
				</p>
			) }
			{ blocked && (
				<div className="ext-sia-banner ext-sia-banner--error">
					<p>
						{ blocked }{ ' ' }
						{ sprintf(
							/* translators: %d: scans */
							_n(
								'%d scan is not saved.',
								'%d scans are not saved.',
								waiting.length,
								'stock-audit-for-woocommerce'
							),
							waiting.length
						) }
					</p>
					<Button
						variant="secondary"
						onClick={ () => {
							setBlocked( '' );
							queue.current.retry();
						} }
					>
						{ __( 'Try again', 'stock-audit-for-woocommerce' ) }
					</Button>
					<Button
						variant="tertiary"
						isDestructive
						onClick={ () => {
							if (
								ask(
									__(
										'Throw away the scans that are not saved?',
										'stock-audit-for-woocommerce'
									)
								)
							) {
								setBlocked( '' );
								queue.current.clear();
							}
						} }
					>
						{ __( 'Discard', 'stock-audit-for-woocommerce' ) }
					</Button>
				</div>
			) }
			{ count.status === 'paused' && (
				<p className="ext-sia-banner">
					{ __(
						'This count is paused. Scans wait on this device until it is resumed.',
						'stock-audit-for-woocommerce'
					) }
				</p>
			) }
			{ recounting && (
				<p className="ext-sia-banner">
					{ __(
						'Recounts: count only the lines on the list below.',
						'stock-audit-for-woocommerce'
					) }
				</p>
			) }
			{ ! canScan && count.status !== 'paused' && (
				<p className="ext-sia-banner">
					{ __(
						'Counting has finished for this count.',
						'stock-audit-for-woocommerce'
					) }
				</p>
			) }

			{ ( canScan || count.status === 'paused' ) && (
				<section className="ext-sia-scan">
					<div
						className="ext-sia-mode"
						role="radiogroup"
						aria-label={ __(
							'Counting mode',
							'stock-audit-for-woocommerce'
						) }
					>
						<button
							type="button"
							role="radio"
							aria-checked={ mode === 'tally' }
							className={ mode === 'tally' ? 'is-on' : '' }
							onClick={ () => setMode( 'tally' ) }
						>
							{ __(
								'Tally: +1 per scan',
								'stock-audit-for-woocommerce'
							) }
						</button>
						<button
							type="button"
							role="radio"
							aria-checked={ mode === 'qty' }
							className={ mode === 'qty' ? 'is-on' : '' }
							onClick={ () => setMode( 'qty' ) }
						>
							{ __(
								'Quantity: type how many',
								'stock-audit-for-woocommerce'
							) }
						</button>
					</div>
					<form
						className="ext-sia-scan__form"
						onSubmit={ ( event ) => {
							event.preventDefault();
							scanned( code );
						} }
					>
						<label
							className="screen-reader-text"
							htmlFor="ext-sia-code"
						>
							{ __(
								'Barcode or SKU',
								'stock-audit-for-woocommerce'
							) }
						</label>
						<input
							id="ext-sia-code"
							ref={ input }
							value={ code }
							onChange={ ( event ) =>
								setCode( event.target.value )
							}
							placeholder={ __(
								'Scan or type a code',
								'stock-audit-for-woocommerce'
							) }
							autoComplete="off"
							autoCapitalize="off"
							autoCorrect="off"
							spellCheck="false"
							enterKeyHint="go"
							// eslint-disable-next-line jsx-a11y/no-autofocus -- Count screen on a phone: the scan/amount field must take input at once, one hand on the scanner.
							autoFocus
						/>
						<Button
							type="submit"
							variant="primary"
							className="ext-sia-big-button"
						>
							{ __( 'Add', 'stock-audit-for-woocommerce' ) }
						</Button>
						<Button
							variant="secondary"
							className="ext-sia-big-button"
							onClick={ () => setCamera( ! camera ) }
						>
							{ camera
								? __(
										'Hide camera',
										'stock-audit-for-woocommerce'
								  )
								: __(
										'Camera',
										'stock-audit-for-woocommerce'
								  ) }
						</Button>
					</form>
					{ camera && (
						<Scanner
							onCode={ onCamera }
							onClose={ () => setCamera( false ) }
						/>
					) }
				</section>
			) }

			{ asking && (
				<div
					className="ext-sia-sheet"
					role="dialog"
					aria-modal="true"
					aria-label={ __(
						'How many?',
						'stock-audit-for-woocommerce'
					) }
				>
					<div className="ext-sia-sheet__box">
						<strong>
							{ asking.line ? asking.line.name : asking.code }
						</strong>
						{ asking.line &&
							! count.blind &&
							asking.line.stock_quantity !== undefined && (
								<span className="ext-sia-muted">
									{ sprintf(
										/* translators: %s: quantity */
										__(
											'In stock: %s',
											'stock-audit-for-woocommerce'
										),
										num( asking.line.stock_quantity )
									) }
								</span>
							) }
						<label htmlFor="ext-sia-amount">
							{ __(
								'How many are on the shelf?',
								'stock-audit-for-woocommerce'
							) }
						</label>
						<input
							id="ext-sia-amount"
							type="number"
							inputMode="decimal"
							min="0"
							step="any"
							value={ amount }
							onChange={ ( event ) =>
								setAmount( event.target.value )
							}
							onKeyDown={ ( event ) => {
								if ( event.key === 'Enter' ) {
									event.preventDefault();
									saveAmount();
								}
							} }
							// eslint-disable-next-line jsx-a11y/no-autofocus -- Count screen on a phone: the scan/amount field must take input at once, one hand on the scanner.
							autoFocus
						/>
						<div className="ext-sia-sheet__actions">
							<Button
								variant="primary"
								className="ext-sia-big-button"
								disabled={ amount === '' }
								onClick={ saveAmount }
							>
								{ __( 'Save', 'stock-audit-for-woocommerce' ) }
							</Button>
							<Button
								variant="secondary"
								className="ext-sia-big-button"
								onClick={ () => {
									setAsking( null );
									focus();
								} }
							>
								{ __(
									'Cancel',
									'stock-audit-for-woocommerce'
								) }
							</Button>
						</div>
					</div>
				</div>
			) }

			{ last && (
				<div
					className={
						'ext-sia-last' +
						( last.ok ? '' : ' ext-sia-last--error' )
					}
					aria-live="polite"
				>
					{ last.ok ? (
						<>
							<strong>
								{ last.line ? last.line.name : last.code }
							</strong>
							<span>
								{ last.waiting && ! last.line
									? __(
											'Sent, waiting for the server…',
											'stock-audit-for-woocommerce'
									  )
									: sprintf(
											/* translators: %s: quantity */
											__(
												'Counted: %s',
												'stock-audit-for-woocommerce'
											),
											num(
												( last.line
													? lines.find(
															( l ) =>
																l.id ===
																last.line.id
													  ) || last.line
													: {}
												).counted_qty
											)
									  ) }
							</span>
						</>
					) : (
						<>
							<strong>{ last.code }</strong>
							<span>{ last.message }</span>
						</>
					) }
				</div>
			) }

			<section className="ext-sia-lines">
				<div className="ext-sia-tabs-small" role="tablist">
					<button
						type="button"
						role="tab"
						aria-selected={ tab === 'todo' }
						className={ tab === 'todo' ? 'is-on' : '' }
						onClick={ () => setTab( 'todo' ) }
					>
						{ sprintf(
							/* translators: %d: lines */
							__(
								'To count (%d)',
								'stock-audit-for-woocommerce'
							),
							todo.length
						) }
					</button>
					<button
						type="button"
						role="tab"
						aria-selected={ tab === 'done' }
						className={ tab === 'done' ? 'is-on' : '' }
						onClick={ () => setTab( 'done' ) }
					>
						{ sprintf(
							/* translators: %d: lines */
							__( 'Counted (%d)', 'stock-audit-for-woocommerce' ),
							done.length
						) }
					</button>
				</div>
				<input
					type="search"
					className="ext-sia-lines__search"
					placeholder={ __(
						'Find a product',
						'stock-audit-for-woocommerce'
					) }
					aria-label={ __(
						'Find a product',
						'stock-audit-for-woocommerce'
					) }
					value={ search }
					onChange={ ( event ) => setSearch( event.target.value ) }
				/>
				<ul>
					{ shown.slice( 0, 300 ).map( ( line ) => {
						const extra = pendingFor( line );
						return (
							<li key={ line.id }>
								<button
									type="button"
									className="ext-sia-line"
									disabled={ ! canScan }
									onClick={ () => {
										setAsking( { line, code: line.sku } );
										setAmount(
											line.counted_qty === null
												? ''
												: String( line.counted_qty )
										);
									} }
								>
									{ line.image ? (
										<img src={ line.image } alt="" />
									) : (
										<span className="ext-sia-line__noimg" />
									) }
									<span className="ext-sia-line__text">
										<strong>{ line.name }</strong>
										<span>
											{ line.sku }
											{ line.section &&
												' · ' + line.section }
											{ line.recount &&
												' · ' +
													__(
														'Recount',
														'stock-audit-for-woocommerce'
													) }
										</span>
									</span>
									<span className="ext-sia-line__qty">
										{ num( line.counted_qty ) }
										{ extra > 0 && (
											<small>+{ num( extra ) }</small>
										) }
										{ ! count.blind &&
											line.stock_quantity !==
												undefined && (
												<small>
													{ sprintf(
														/* translators: %s: quantity */
														__(
															'of %s',
															'stock-audit-for-woocommerce'
														),
														num(
															line.stock_quantity
														)
													) }
												</small>
											) }
									</span>
								</button>
							</li>
						);
					} ) }
				</ul>
				{ shown.length > 300 && (
					<p className="ext-sia-muted">
						{ __(
							'Search to see more lines.',
							'stock-audit-for-woocommerce'
						) }
					</p>
				) }
			</section>

			<footer className="ext-sia-screen__foot">
				{ ( count.status === 'open' ||
					count.status === 'counting' ) && (
					<Button
						variant="secondary"
						className="ext-sia-big-button"
						onClick={ () => act( 'pause' ) }
					>
						{ __( 'Pause', 'stock-audit-for-woocommerce' ) }
					</Button>
				) }
				{ count.status === 'paused' && (
					<Button
						variant="secondary"
						className="ext-sia-big-button"
						onClick={ () => act( 'resume' ) }
					>
						{ __( 'Resume', 'stock-audit-for-woocommerce' ) }
					</Button>
				) }
				{ [ 'open', 'counting', 'paused' ].includes( count.status ) && (
					<Button
						variant="primary"
						className="ext-sia-big-button"
						disabled={ waiting.length > 0 }
						onClick={ () =>
							act(
								'finish',
								__(
									'Finish counting for everyone? Lines nobody counted are left out.',
									'stock-audit-for-woocommerce'
								)
							)
						}
					>
						{ __(
							'Finish counting',
							'stock-audit-for-woocommerce'
						) }
					</Button>
				) }
			</footer>
			{ error && <p className="ext-sia-error">{ error }</p> }
		</div>
	);
}
