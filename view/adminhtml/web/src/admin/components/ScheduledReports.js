/**
 * Scheduled reports (SPEC 7.9): a list with "Send now" and "Remove", and a
 * form to add one (report, format, how often, email addresses and roles).
 * Each covers the period that just ended.
 */
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { del, get, post } from '../api';
import { dateTime } from '../format';

const boot = window.EXT_SIA_admin || {};

/**
 * Names.
 *
 * @return {Object} reports, formats, frequencies.
 */
function names() {
	return {
		reports: {
			period: __( 'Stock period report', 'stock-audit-for-woocommerce' ),
			valuation: __( 'Stock valuation', 'stock-audit-for-woocommerce' ),
			shrinkage: __( 'Shrinkage', 'stock-audit-for-woocommerce' ),
			variance: __( 'Count variance', 'stock-audit-for-woocommerce' ),
			ledger: __( 'Stock ledger', 'stock-audit-for-woocommerce' ),
			price_history: __(
				'Price and cost history',
				'stock-audit-for-woocommerce'
			),
		},
		formats: { csv: 'CSV', xlsx: 'Excel', pdf: 'PDF' },
		frequencies: {
			monthly: __(
				'Monthly (last month)',
				'stock-audit-for-woocommerce'
			),
			weekly: __( 'Weekly (last week)', 'stock-audit-for-woocommerce' ),
			daily: __( 'Daily (yesterday)', 'stock-audit-for-woocommerce' ),
		},
	};
}

/**
 * Options for a select from a map.
 *
 * @param {Object} map value => label.
 * @return {Array} Options.
 */
function options( map ) {
	return Object.keys( map ).map( ( value ) => ( {
		value,
		label: map[ value ],
	} ) );
}

export default function ScheduledReports() {
	const [ list, setList ] = useState( [] );
	const [ form, setForm ] = useState( {
		report: 'period',
		format: 'xlsx',
		frequency: 'monthly',
		emails: '',
		roles: [],
	} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( '' );
	const n = names();
	const roles = boot.roles || {};

	const load = () =>
		get( '/schedules' )
			.then( setList )
			.catch( ( e ) => setError( e.message ) );

	useEffect( () => {
		load();
	}, [] );

	const add = () => {
		setBusy( true );
		setError( '' );
		post( '/schedules', {
			report: form.report,
			format: form.format,
			frequency: form.frequency,
			recipients: { emails: form.emails, roles: form.roles },
		} )
			.then( () => {
				setForm( { ...form, emails: '', roles: [] } );
				setNotice(
					__(
						'Scheduled report added.',
						'stock-audit-for-woocommerce'
					)
				);
				load();
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const send = ( row ) => {
		setBusy( true );
		setError( '' );
		post( '/schedules/' + row.id + '/send' )
			.then( () => {
				setNotice( __( 'Sent.', 'stock-audit-for-woocommerce' ) );
				load();
			} )
			.catch( ( e ) => {
				setError( e.message );
				load();
			} )
			.finally( () => setBusy( false ) );
	};

	const remove = ( row ) => {
		setBusy( true );
		del( '/schedules/' + row.id )
			.then( load )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<section className="ext-sia-panel-box" id="schedules">
			<h3>
				{ __( 'Scheduled reports', 'stock-audit-for-woocommerce' ) }
			</h3>
			<p>
				{ __(
					'Reports emailed as attachments at 07:00 store time, each covering the period that just ended (a valuation is the stock at its end). For example a monthly period report for your accountant.',
					'stock-audit-for-woocommerce'
				) }
			</p>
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
			{ list.length > 0 && (
				<table className="widefat striped">
					<thead>
						<tr>
							<th>
								{ __(
									'Report',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th>
								{ __( 'To', 'stock-audit-for-woocommerce' ) }
							</th>
							<th>
								{ __(
									'Next / last',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						{ list.map( ( row ) => (
							<tr key={ row.id }>
								<td>
									<strong>{ n.reports[ row.report ] }</strong>
									<div className="ext-sia-muted">
										{ n.formats[ row.format ] } ·{ ' ' }
										{ n.frequencies[ row.frequency ] }
									</div>
								</td>
								<td>
									{ [
										...row.recipients.emails,
										...row.recipients.roles.map(
											( r ) => roles[ r ] || r
										),
									].join( ', ' ) }
								</td>
								<td>
									{ row.next_run && (
										<div>{ dateTime( row.next_run ) }</div>
									) }
									{ row.last_run && (
										<div
											className={
												row.last_status === 'failed'
													? 'ext-sia-diff ext-sia-diff--down'
													: 'ext-sia-muted'
											}
										>
											{ sprintf(
												/* translators: 1: date, 2: sent or failed */
												__(
													'Last: %1$s (%2$s)',
													'stock-audit-for-woocommerce'
												),
												dateTime( row.last_run ),
												row.last_status === 'failed'
													? row.last_error ||
															__(
																'failed',
																'stock-audit-for-woocommerce'
															)
													: __(
															'sent',
															'stock-audit-for-woocommerce'
													  )
											) }
										</div>
									) }
								</td>
								<td className="ext-sia-row-actions">
									<Button
										variant="secondary"
										size="compact"
										disabled={ busy }
										onClick={ () => send( row ) }
									>
										{ __(
											'Send now',
											'stock-audit-for-woocommerce'
										) }
									</Button>
									<Button
										variant="tertiary"
										size="compact"
										isDestructive
										disabled={ busy }
										onClick={ () => remove( row ) }
									>
										{ __(
											'Remove',
											'stock-audit-for-woocommerce'
										) }
									</Button>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }

			<h4>{ __( 'Add a report', 'stock-audit-for-woocommerce' ) }</h4>
			<div className="ext-sia-toolbar ext-sia-schedule-form">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Report', 'stock-audit-for-woocommerce' ) }
					value={ form.report }
					options={ options( n.reports ) }
					onChange={ ( v ) => setForm( { ...form, report: v } ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Format', 'stock-audit-for-woocommerce' ) }
					value={ form.format }
					options={ options( n.formats ) }
					onChange={ ( v ) => setForm( { ...form, format: v } ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'How often', 'stock-audit-for-woocommerce' ) }
					value={ form.frequency }
					options={ options( n.frequencies ) }
					onChange={ ( v ) => setForm( { ...form, frequency: v } ) }
				/>
			</div>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Email addresses', 'stock-audit-for-woocommerce' ) }
				help={ __(
					'One per line or separated by commas.',
					'stock-audit-for-woocommerce'
				) }
				rows={ 2 }
				value={ form.emails }
				onChange={ ( v ) => setForm( { ...form, emails: v } ) }
			/>
			<fieldset className="ext-sia-roles">
				<legend>
					{ __(
						'And everyone with these roles',
						'stock-audit-for-woocommerce'
					) }
				</legend>
				{ Object.keys( roles ).map( ( role ) => (
					<CheckboxControl
						__nextHasNoMarginBottom
						key={ role }
						label={ roles[ role ] }
						checked={ form.roles.includes( role ) }
						onChange={ ( on ) =>
							setForm( {
								...form,
								roles: on
									? [ ...form.roles, role ]
									: form.roles.filter( ( r ) => r !== role ),
							} )
						}
					/>
				) ) }
			</fieldset>
			<Button
				variant="primary"
				disabled={
					busy || ( ! form.emails.trim() && ! form.roles.length )
				}
				onClick={ add }
			>
				{ __( 'Add scheduled report', 'stock-audit-for-woocommerce' ) }
			</Button>
		</section>
	);
}
