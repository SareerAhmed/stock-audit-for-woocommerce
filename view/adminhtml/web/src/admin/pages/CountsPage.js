/**
 * Stock Counts page (SPEC 7.3): list, new count, one count (?count=id) and
 * the ABC cycle plan. The tab and the open count are kept in the URL.
 */
import { TabPanel } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import CountList from '../components/CountList';
import CountForm from '../components/CountForm';
import CountDetail from '../components/CountDetail';
import CyclePlan from '../components/CyclePlan';

const TABS = [ 'counts', 'new', 'plan' ];

/**
 * Reads the URL.
 *
 * @return {Object} tab, count.
 */
function fromUrl() {
	const params = new URLSearchParams( window.location.search );
	const tab = params.get( 'tab' );
	return {
		tab: TABS.includes( tab ) ? tab : 'counts',
		count: parseInt( params.get( 'count' ), 10 ) || 0,
	};
}

/**
 * Writes the URL.
 *
 * @param {string} tab   Tab.
 * @param {number} count Count id, 0 for none.
 */
function toUrl( tab, count ) {
	const url = new URL( window.location.href );
	url.searchParams.set( 'tab', tab );
	if ( count ) {
		url.searchParams.set( 'count', String( count ) );
	} else {
		url.searchParams.delete( 'count' );
	}
	window.history.replaceState( null, '', url.toString() );
}

export default function CountsPage() {
	const [ state, setState ] = useState( fromUrl );

	const go = ( tab, count = 0 ) => {
		toUrl( tab, count );
		setState( { tab, count } );
	};

	if ( state.count ) {
		return (
			<div className="ext-sia-counts-page">
				<CountDetail
					id={ state.count }
					onBack={ () => go( 'counts' ) }
				/>
			</div>
		);
	}

	return (
		<div className="ext-sia-counts-page">
			<p className="ext-sia-intro">
				{ __(
					'Build full, partial and cycle counts, assign them to staff, count on a phone or on paper, review recounts and apply the result. An applied count can be undone at any time.',
					'stock-audit-for-woocommerce'
				) }
			</p>
			<TabPanel
				className="ext-sia-tabs"
				initialTabName={ state.tab }
				onSelect={ ( name ) => {
					if ( name !== state.tab ) {
						go( name );
					}
				} }
				tabs={ [
					{
						name: 'counts',
						title: __( 'Counts', 'stock-audit-for-woocommerce' ),
					},
					{
						name: 'new',
						title: __( 'New count', 'stock-audit-for-woocommerce' ),
					},
					{
						name: 'plan',
						title: __(
							'Cycle count plan',
							'stock-audit-for-woocommerce'
						),
					},
				] }
			>
				{ ( tab ) => {
					if ( tab.name === 'new' ) {
						return (
							<CountForm
								onCreated={ ( count ) =>
									go( 'counts', count.id )
								}
							/>
						);
					}
					if ( tab.name === 'plan' ) {
						return (
							<CyclePlan
								onCreated={ ( count ) =>
									go( 'counts', count.id )
								}
							/>
						);
					}
					return (
						<CountList onOpen={ ( id ) => go( 'counts', id ) } />
					);
				} }
			</TabPanel>
		</div>
	);
}
