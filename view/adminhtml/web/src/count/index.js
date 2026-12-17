/**
 * Stock count screen (SPEC 7.3): phone and tablet counting app.
 */
import { createRoot, useState } from '@wordpress/element';
import CountPicker from './CountPicker';
import CountScreen from './CountScreen';
import './count.scss';

const boot = window.EXT_SIA_count || {};

function App() {
	// wp_localize_script stringifies numbers, so a missing count arrives as
	// the string "0". That string is truthy, and the screen then requests
	// /counts/0, which WordPress rejects as "Invalid parameter(s): id".
	const countId = Number( boot.countId );
	const [ id, setId ] = useState( countId > 0 ? countId : 0 );

	const go = ( next ) => {
		const url = new URL( window.location.href );
		if ( next ) {
			url.searchParams.set( 'count', String( next ) );
		} else {
			url.searchParams.delete( 'count' );
		}
		window.history.replaceState( null, '', url.toString() );
		setId( next );
	};

	return id ? (
		<CountScreen key={ id } id={ id } onBack={ () => go( 0 ) } />
	) : (
		<CountPicker onPick={ go } />
	);
}

const root = document.getElementById( 'ext-sia-count-root' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
