/**
 * Monthly shrinkage at cost as columns (one series, so no legend: the
 * heading names it). Hover or focus a month for its figures; click to
 * open its ledger lines. A table of the same months sits below it.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { money, qty } from '../format';

const WIDTH = 720;
const HEIGHT = 220;
const PAD = { top: 16, right: 8, bottom: 28, left: 64 };
const BAR = 24;

/**
 * Rounded-top column path (square at the baseline).
 *
 * @param {number} x Left.
 * @param {number} y Top.
 * @param {number} w Width.
 * @param {number} h Height.
 * @return {string} Path.
 */
function column( x, y, w, h ) {
	const r = Math.min( 4, h, w / 2 );
	return `M${ x },${ y + h }V${ y + r }Q${ x },${ y } ${ x + r },${ y }H${
		x + w - r
	}Q${ x + w },${ y } ${ x + w },${ y + r }V${ y + h }Z`;
}

/**
 * A round step above a value for the axis.
 *
 * @param {number} max Largest value.
 * @return {number} Axis top.
 */
function niceMax( max ) {
	if ( max <= 0 ) {
		return 1;
	}
	const power = Math.pow( 10, Math.floor( Math.log10( max ) ) );
	const steps = [ 1, 2, 2.5, 5, 10 ];
	const step = steps.find( ( s ) => s * power >= max );
	return step * power;
}

export default function ShrinkageTrend( { months } ) {
	const [ active, setActive ] = useState( null );
	const max = niceMax( Math.max( 0, ...months.map( ( m ) => m.cost ) ) );
	const plotW = WIDTH - PAD.left - PAD.right;
	const plotH = HEIGHT - PAD.top - PAD.bottom;
	const band = plotW / months.length;
	const y = ( v ) => PAD.top + plotH - ( Math.max( 0, v ) / max ) * plotH;
	const ticks = [ 0, max / 2, max ];
	const shown = active === null ? null : months[ active ];

	return (
		<div className="ext-sia-trend">
			<svg
				viewBox={ `0 0 ${ WIDTH } ${ HEIGHT }` }
				role="img"
				aria-label={ __(
					'Shrinkage at cost by month',
					'stock-audit-for-woocommerce'
				) }
				onMouseLeave={ () => setActive( null ) }
			>
				{ ticks.map( ( t ) => (
					<g key={ t }>
						<line
							x1={ PAD.left }
							x2={ WIDTH - PAD.right }
							y1={ y( t ) }
							y2={ y( t ) }
							className={
								t === 0
									? 'ext-sia-trend__base'
									: 'ext-sia-trend__grid'
							}
						/>
						<text
							x={ PAD.left - 8 }
							y={ y( t ) + 4 }
							textAnchor="end"
							className="ext-sia-trend__axis"
						>
							{ money( t ) }
						</text>
					</g>
				) ) }
				{ months.map( ( m, i ) => {
					const x = PAD.left + i * band;
					const w = Math.min( BAR, band - 8 );
					const h = Math.max( 0, y( 0 ) - y( m.cost ) );
					return (
						<g key={ m.month }>
							{ h > 0 && (
								<path
									d={ column(
										x + ( band - w ) / 2,
										y( m.cost ),
										w,
										h
									) }
									className={
										'ext-sia-trend__bar' +
										( active === i ? ' is-active' : '' )
									}
								/>
							) }
							<text
								x={ x + band / 2 }
								y={ HEIGHT - 8 }
								textAnchor="middle"
								className="ext-sia-trend__axis"
							>
								{ m.label.split( ' ' )[ 0 ] }
							</text>
							<a
								href={ m.ledger_url }
								aria-label={ sprintf(
									/* translators: 1: month, 2: amount */
									__(
										'%1$s: %2$s at cost. Open the ledger lines.',
										'stock-audit-for-woocommerce'
									),
									m.label,
									money( m.cost )
								) }
								onFocus={ () => setActive( i ) }
								onBlur={ () => setActive( null ) }
							>
								<rect
									x={ x }
									y={ PAD.top }
									width={ band }
									height={ plotH }
									className="ext-sia-trend__hit"
									onMouseEnter={ () => setActive( i ) }
								/>
							</a>
						</g>
					);
				} ) }
			</svg>
			{ shown && (
				<div
					className="ext-sia-trend__tip"
					style={ {
						left:
							(
								( ( PAD.left + ( active + 0.5 ) * band ) /
									WIDTH ) *
								100
							).toFixed( 2 ) + '%',
					} }
				>
					<strong>{ shown.label }</strong>
					<span>
						{ sprintf(
							/* translators: %s: amount */
							__( 'At cost: %s', 'stock-audit-for-woocommerce' ),
							money( shown.cost )
						) }
					</span>
					<span>
						{ sprintf(
							/* translators: %s: amount */
							__(
								'At retail: %s',
								'stock-audit-for-woocommerce'
							),
							money( shown.retail )
						) }
					</span>
					<span>
						{ sprintf(
							/* translators: %s: units */
							__( 'Units: %s', 'stock-audit-for-woocommerce' ),
							qty( shown.units )
						) }
					</span>
					<span>
						{ shown.rate === null
							? __( 'No sales', 'stock-audit-for-woocommerce' )
							: sprintf(
									/* translators: %s: percent */
									__(
										'%s of sales',
										'stock-audit-for-woocommerce'
									),
									qty( shown.rate ) + '%'
							  ) }
					</span>
				</div>
			) }
		</div>
	);
}
