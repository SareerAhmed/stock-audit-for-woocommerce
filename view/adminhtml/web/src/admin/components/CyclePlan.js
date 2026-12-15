/**
 * ABC cycle count plan: groups by sales value, how often each group is
 * counted, and the daily count it opens.
 */
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post } from '../api';
import { dateTime } from '../format';

const NUMBERS = [
	'a_share',
	'b_share',
	'a_days',
	'b_days',
	'c_days',
	'lookback_days',
	'max_lines',
];

/**
 * @param {Object}   props
 * @param {Function} props.onCreated Called with a count created now.
 */
export default function CyclePlan( { onCreated } ) {
	const [ data, setData ] = useState( null );
	const [ plan, setPlan ] = useState( null );
	const [ counters, setCounters ] = useState( [] );
	const [ busy, setBusy ] = useState( '' );
	const [ notice, setNotice ] = useState( null );

	const load = ( answer ) => {
		setData( answer );
		const editable = { ...answer.plan };
		NUMBERS.forEach( ( key ) => {
			editable[ key ] = String( editable[ key ] );
		} );
		editable.assign_to = String( editable.assign_to );
		setPlan( editable );
	};

	useEffect( () => {
		get( '/cycle-plan' )
			.then( load )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
		get( '/counts/counters' )
			.then( setCounters )
			.catch( () => setCounters( [] ) );
	}, [] );

	if ( ! plan ) {
		return notice ? (
			<Notice status="error" isDismissible={ false }>
				{ notice.text }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const set = ( key ) => ( value ) => setPlan( { ...plan, [ key ]: value } );

	const save = () => {
		const body = { ...plan };
		NUMBERS.forEach( ( key ) => {
			body[ key ] = parseInt( body[ key ], 10 ) || 0;
		} );
		body.assign_to = parseInt( body.assign_to, 10 ) || 0;
		setBusy( 'save' );
		setNotice( null );
		post( '/cycle-plan', body )
			.then( ( answer ) => {
				load( answer );
				setNotice( {
					status: 'success',
					text: __( 'Plan saved.', 'stock-audit-for-woocommerce' ),
				} );
			} )
			.catch( ( e ) => setNotice( { status: 'error', text: e.message } ) )
			.finally( () => setBusy( '' ) );
	};

	const runNow = () => {
		setBusy( 'run' );
		setNotice( null );
		post( '/cycle-plan/run', {} )
			.then( onCreated )
			.catch( ( e ) => setNotice( { status: 'error', text: e.message } ) )
			.finally( () => setBusy( '' ) );
	};

	const number = ( key, label, help = '' ) => (
		<TextControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			type="number"
			min="1"
			label={ label }
			help={ help }
			value={ plan[ key ] }
			onChange={ set( key ) }
		/>
	);

	const cShare = Math.max(
		0,
		100 -
			( parseInt( plan.a_share, 10 ) || 0 ) -
			( parseInt( plan.b_share, 10 ) || 0 )
	);

	return (
		<div className="ext-sia-panel-box ext-sia-cycle-plan">
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<p className="ext-sia-intro">
				{ __(
					'Products are split by sales value over the look-back period. Group A is the few products that make most of your sales, so they are counted most often. Each day the plan opens one cycle count with the products that are due.',
					'stock-audit-for-woocommerce'
				) }
			</p>
			<table className="widefat ext-sia-abc">
				<thead>
					<tr>
						<th>
							{ __( 'Group', 'stock-audit-for-woocommerce' ) }
						</th>
						<th>
							{ __(
								'Share of sales value',
								'stock-audit-for-woocommerce'
							) }
						</th>
						<th>
							{ __(
								'Count every … days',
								'stock-audit-for-woocommerce'
							) }
						</th>
						<th>
							{ __( 'Products', 'stock-audit-for-woocommerce' ) }
						</th>
						<th>
							{ __( 'Due now', 'stock-audit-for-woocommerce' ) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ [ 'A', 'B', 'C' ].map( ( group ) => {
						const key = group.toLowerCase();
						return (
							<tr key={ group }>
								<th scope="row">{ group }</th>
								<td>
									{ group === 'C' ? (
										sprintf(
											/* translators: %d: percent */
											__(
												'The rest (%d%%) and products with no sales',
												'stock-audit-for-woocommerce'
											),
											cShare
										)
									) : (
										<TextControl
											__next40pxDefaultSize
											__nextHasNoMarginBottom
											type="number"
											min="1"
											max="98"
											label={ sprintf(
												/* translators: %s: group letter */
												__(
													'Group %s share (%%)',
													'stock-audit-for-woocommerce'
												),
												group
											) }
											hideLabelFromVision
											value={ plan[ key + '_share' ] }
											onChange={ set( key + '_share' ) }
										/>
									) }
								</td>
								<td>
									<TextControl
										__next40pxDefaultSize
										__nextHasNoMarginBottom
										type="number"
										min="1"
										label={ sprintf(
											/* translators: %s: group letter */
											__(
												'Group %s: days between counts',
												'stock-audit-for-woocommerce'
											),
											group
										) }
										hideLabelFromVision
										value={ plan[ key + '_days' ] }
										onChange={ set( key + '_days' ) }
									/>
								</td>
								<td>{ data.summary[ group ].products }</td>
								<td>{ data.summary[ group ].due }</td>
							</tr>
						);
					} ) }
				</tbody>
			</table>
			<div className="ext-sia-form-grid">
				{ number(
					'lookback_days',
					__(
						'Sales look-back (days)',
						'stock-audit-for-woocommerce'
					)
				) }
				{ number(
					'max_lines',
					__(
						'Products per daily count',
						'stock-audit-for-woocommerce'
					),
					__(
						'Products due beyond this wait for the next day.',
						'stock-audit-for-woocommerce'
					)
				) }
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="time"
					label={ __(
						'Open the count at (store time)',
						'stock-audit-for-woocommerce'
					) }
					value={ plan.run_at }
					onChange={ set( 'run_at' ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Counted by', 'stock-audit-for-woocommerce' ) }
					value={ plan.assign_to }
					options={ [
						{
							value: '0',
							label: __(
								'Anyone who can count',
								'stock-audit-for-woocommerce'
							),
						},
						...counters.map( ( c ) => ( {
							value: String( c.id ),
							label: c.name,
						} ) ),
					] }
					onChange={ set( 'assign_to' ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Blind counts',
						'stock-audit-for-woocommerce'
					) }
					checked={ !! plan.blind }
					onChange={ set( 'blind' ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Run the plan every day',
						'stock-audit-for-woocommerce'
					) }
					help={
						data.next_run
							? sprintf(
									/* translators: %s: date */
									__(
										'Next run: %s',
										'stock-audit-for-woocommerce'
									),
									dateTime( data.next_run )
							  )
							: ''
					}
					checked={ !! plan.enabled }
					onChange={ set( 'enabled' ) }
				/>
			</div>
			<div className="ext-sia-form-actions">
				<Button
					variant="primary"
					isBusy={ busy === 'save' }
					onClick={ save }
				>
					{ __( 'Save plan', 'stock-audit-for-woocommerce' ) }
				</Button>
				<Button
					variant="secondary"
					isBusy={ busy === 'run' }
					disabled={ ! data.due_now }
					onClick={ runNow }
				>
					{ sprintf(
						/* translators: %d: products due */
						__(
							'Create a count now (%d due)',
							'stock-audit-for-woocommerce'
						),
						data.due_now
					) }
				</Button>
			</div>
		</div>
	);
}
