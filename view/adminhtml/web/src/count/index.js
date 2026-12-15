/**
 * Stock count screen (SPEC 7.3): phone and tablet counting app.
 */
import { createRoot, useState } from '@wordpress/element';
import CountPicker from './CountPicker';
import CountScreen from './CountScreen';
import './count.scss';

const boot = window.EXT_SIA_count || {};

function App() {
	const [ id, setId ] = useState( boot.countId || 0 );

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
