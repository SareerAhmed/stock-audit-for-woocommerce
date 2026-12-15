/**
 * Scans waiting to be saved. Kept in localStorage per user and count, so a
 * poor connection, a closed tab or a reload loses nothing. Every scan has
 * its own client_uuid; the server stores each uuid once, so sending a scan
 * twice (a retry after a timeout) never counts it twice.
 */
import apiFetch from '@wordpress/api-fetch';

const BATCH = 50;
const BACKOFF = [ 2000, 5000, 10000, 30000 ];

/**
 * Random id.
 *
 * @return {string} Id.
 */
export function uuid() {
	if ( window.crypto && window.crypto.randomUUID ) {
		return window.crypto.randomUUID();
	}
	return (
		Date.now().toString( 36 ) +
		'-' +
		Math.random().toString( 36 ).slice( 2, 12 )
	);
}

/**
 * This browser's id (sent as "device" with each scan).
 *
 * @return {string} Id.
 */
export function deviceId() {
	try {
		let id = window.localStorage.getItem( 'ext_sia_count_device' );
		if ( ! id ) {
			id = 'd-' + uuid().slice( 0, 12 );
			window.localStorage.setItem( 'ext_sia_count_device', id );
		}
		return id;
	} catch ( e ) {
		return 'd-unknown';
	}
}

export default class OfflineQueue {
	/**
	 * @param {number}   countId  Count.
	 * @param {number}   userId   User.
	 * @param {Function} onChange Called with ( event, data ) on every change:
	 *                            'queue' (items), 'saved' (result, item),
	 *                            'failed' (result, item), 'blocked' (message),
	 *                            'offline' (bool).
	 */
	constructor( countId, userId, onChange ) {
		this.key = `ext_sia_count_queue_${ userId }_${ countId }`;
		this.countId = countId;
		this.onChange = onChange;
		this.items = this.read();
		this.sending = false;
		this.attempt = 0;
		this.timer = null;
		this.blocked = false;
		this.online = this.online.bind( this );
		window.addEventListener( 'online', this.online );
	}

	/**
	 * Stops timers and listeners.
	 */
	destroy() {
		window.clearTimeout( this.timer );
		window.removeEventListener( 'online', this.online );
	}

	/**
	 * Back online: send now.
	 */
	online() {
		this.attempt = 0;
		this.flush();
	}

	/**
	 * Stored items.
	 *
	 * @return {Array} Items.
	 */
	read() {
		try {
			const raw = window.localStorage.getItem( this.key );
			return raw ? JSON.parse( raw ) : [];
		} catch ( e ) {
			return [];
		}
	}

	/**
	 * Stores the items and tells the screen.
	 */
	write() {
		try {
			window.localStorage.setItem(
				this.key,
				JSON.stringify( this.items )
			);
		} catch ( e ) {
			// Storage full or blocked: the items stay in memory.
		}
		this.onChange( 'queue', this.items );
	}

	/**
	 * Adds a scan and sends it.
	 *
	 * @param {Object} scan code | line_id | product_id, qty, mode.
	 * @return {Object} The queued item.
	 */
	add( scan ) {
		const item = {
			...scan,
			client_uuid: uuid(),
			device: deviceId(),
			at: Date.now(),
		};
		this.items.push( item );
		this.write();
		this.blocked = false;
		this.flush();
		return item;
	}

	/**
	 * Sends waiting scans, oldest first, in batches.
	 *
	 * @return {Promise} Done.
	 */
	flush() {
		if ( this.sending || ! this.items.length || this.blocked ) {
			return Promise.resolve();
		}
		window.clearTimeout( this.timer );
		this.sending = true;
		const batch = this.items.slice( 0, BATCH );
		return apiFetch( {
			path: `/ext-sia/v1/counts/${ this.countId }/scans`,
			method: 'POST',
			data: {
				scans: batch.map( ( item ) => {
					const out = { ...item };
					delete out.at;
					return out;
				} ),
			},
		} )
			.then( ( answer ) => {
				this.attempt = 0;
				this.onChange( 'offline', false );
				const done = {};
				answer.results.forEach( ( result, index ) => {
					const item = batch[ index ];
					if ( result.ok ) {
						done[ item.client_uuid ] = true;
						this.onChange( 'saved', { result, item } );
					} else if ( ! result.retry ) {
						done[ item.client_uuid ] = true;
						this.onChange( 'failed', { result, item } );
					}
				} );
				const kept = answer.results.some( ( r ) => ! r.ok && r.retry );
				this.items = this.items.filter(
					( item ) => ! done[ item.client_uuid ]
				);
				this.write();
				this.sending = false;
				if ( kept ) {
					// Paused count: try again later.
					this.later( 15000 );
				} else if ( this.items.length ) {
					this.flush();
				}
			} )
			.catch( ( error ) => {
				this.sending = false;
				const status = error && error.data && error.data.status;
				if ( status && status >= 400 && status < 500 ) {
					// The count closed, or access changed: keep the scans and
					// say so; retrying will not help.
					this.blocked = true;
					this.onChange( 'blocked', error.message );
					return;
				}
				this.onChange( 'offline', true );
				this.later(
					BACKOFF[ Math.min( this.attempt, BACKOFF.length - 1 ) ]
				);
				this.attempt++;
			} );
	}

	/**
	 * Tries again after a pause.
	 *
	 * @param {number} ms Milliseconds.
	 */
	later( ms ) {
		window.clearTimeout( this.timer );
		this.timer = window.setTimeout( () => this.flush(), ms );
	}

	/**
	 * Tries again now (button).
	 */
	retry() {
		this.blocked = false;
		this.attempt = 0;
		this.flush();
	}

	/**
	 * Drops waiting scans (after the counter confirms).
	 */
	clear() {
		this.items = [];
		this.blocked = false;
		this.write();
	}
}
