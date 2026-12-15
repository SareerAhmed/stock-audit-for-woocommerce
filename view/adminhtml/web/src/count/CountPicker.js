/**
 * The counts this person can work on.
 */
import { Button, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { countStatusLabel, progressOf } from '../admin/countLabels';

const boot = window.EXT_SIA_count || {};

/**
 * @param {Object}   props
 * @param {Function} props.onPick Called with a count id.
 */
export default function CountPicker( { onPick } ) {
	const [ counts, setCounts ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		apiFetch( {
			path: '/ext-sia/v1/counts?status=open,counting,paused,in_review&per_page=50',
		} )
			.then( setCounts )
			.catch( ( e ) => {
				setError( e.message );
				setCounts( [] );
			} );
	}, [] );

	return (
		<div className="ext-sia-picker">
			<h1>{ __( 'Stock count', 'stock-audit-for-woocommerce' ) }</h1>
			<p className="ext-sia-muted">
				{ sprintf(
					/* translators: %s: person */
					__( 'Signed in as %s', 'stock-audit-for-woocommerce' ),
					boot.userName
				) }
			</p>
			{ error && <p className="ext-sia-error">{ error }</p> }
			{ counts === null && <Spinner /> }
			{ counts && counts.length === 0 && ! error && (
				<p className="ext-sia-empty-big">
					{ __(
						'No count is open for you right now.',
						'stock-audit-for-woocommerce'
					) }
				</p>
			) }
			<ul className="ext-sia-picker__list">
				{ ( counts || [] ).map( ( count ) => {
					const progress = progressOf( count );
					return (
						<li key={ count.id }>
							<button
								type="button"
								className="ext-sia-picker__item"
								onClick={ () => onPick( count.id ) }
							>
								<strong>{ count.title }</strong>
								<span>
									{ countStatusLabel( count.status ) }
									{ ' · ' }
									{ sprintf(
										/* translators: 1: counted, 2: all */
										__(
											'%1$d of %2$d counted',
											'stock-audit-for-woocommerce'
										),
										progress.done,
										progress.total
									) }
								</span>
							</button>
						</li>
					);
				} ) }
			</ul>
			<p className="ext-sia-picker__links">
				{ boot.canManage && (
					<a href={ boot.countsUrl }>
						{ __( 'Manage counts', 'stock-audit-for-woocommerce' ) }
					</a>
				) }
				<a href={ boot.logoutUrl }>
					{ __( 'Log out', 'stock-audit-for-woocommerce' ) }
				</a>
			</p>
			<Button variant="link" onClick={ () => window.location.reload() }>
				{ __( 'Refresh', 'stock-audit-for-woocommerce' ) }
			</Button>
		</div>
	);
}
