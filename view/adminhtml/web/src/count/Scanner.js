/**
 * Camera scanning. Uses the browser's own BarcodeDetector where there is
 * one (Chrome on Android); otherwise loads the bundled ZXing reader (Safari
 * on iPhone and iPad). Nothing is installed and nothing is loaded from
 * another site. Cameras need HTTPS (or localhost).
 */
import { __ } from '@wordpress/i18n';

const FORMATS = [
	'ean_13',
	'ean_8',
	'upc_a',
	'upc_e',
	'code_128',
	'code_39',
	'code_93',
	'itf',
	'codabar',
	'qr_code',
	'data_matrix',
];
const SAME_CODE_MS = 1500;

/**
 * A native detector for the formats this device supports, or null.
 *
 * @return {Promise<Object|null>} Detector.
 */
async function nativeDetector() {
	if ( ! ( 'BarcodeDetector' in window ) ) {
		return null;
	}
	try {
		const supported = await window.BarcodeDetector.getSupportedFormats();
		const formats = FORMATS.filter( ( f ) => supported.includes( f ) );
		return formats.length
			? new window.BarcodeDetector( { formats } )
			: null;
	} catch ( e ) {
		return null;
	}
}

export default class Scanner {
	/**
	 * @param {HTMLElement} box    The camera box (holds a video element).
	 * @param {Function}    onCode Called with each code read.
	 * @param {Function}    onFail Called with a message when the camera cannot start.
	 */
	constructor( box, onCode, onFail ) {
		this.box = box;
		this.video = box.querySelector( 'video' );
		this.onCode = onCode;
		this.onFail = onFail;
		this.running = false;
		this.last = { code: '', at: 0 };
	}

	/**
	 * A code read from a frame; the same code is ignored for a moment so one
	 * label in front of the camera counts once.
	 *
	 * @param {string} code Code.
	 */
	found( code ) {
		const now = Date.now();
		if (
			! code ||
			( code === this.last.code && now - this.last.at < SAME_CODE_MS )
		) {
			return;
		}
		this.last = { code, at: now };
		this.onCode( code );
	}

	/**
	 * Starts the camera.
	 *
	 * @return {Promise<void>} Started (or failed).
	 */
	async start() {
		if ( this.running ) {
			return;
		}
		this.running = true;
		this.stream = null;
		this.controls = null;
		this.frame = 0;
		if ( ! window.isSecureContext ) {
			this.fail(
				__(
					'The camera only works when the site uses HTTPS. You can still type codes or use a scanner.',
					'stock-audit-for-woocommerce'
				)
			);
			return;
		}
		const constraints = {
			video: {
				facingMode: { ideal: 'environment' },
				width: { ideal: 1280 },
			},
			audio: false,
		};
		try {
			const detector = await nativeDetector();
			if ( detector ) {
				this.box.dataset.engine = 'native';
				this.stream =
					await window.navigator.mediaDevices.getUserMedia(
						constraints
					);
				if ( ! this.running ) {
					this.stopStream();
					return;
				}
				this.video.srcObject = this.stream;
				await this.video.play();
				let busy = false;
				const tick = async () => {
					if ( ! this.running ) {
						return;
					}
					if ( ! busy && this.video.readyState >= 2 ) {
						busy = true;
						try {
							const codes = await detector.detect( this.video );
							if ( codes.length ) {
								this.found( codes[ 0 ].rawValue );
							}
						} catch ( e ) {
							// A frame that could not be read; try the next.
						}
						busy = false;
					}
					this.frame = window.requestAnimationFrame( tick );
				};
				tick();
			} else {
				this.box.dataset.engine = 'zxing';
				const { BrowserMultiFormatReader } = await import(
					/* webpackChunkName: "count-zxing" */ '@zxing/browser'
				);
				if ( ! this.running ) {
					return;
				}
				const reader = new BrowserMultiFormatReader();
				this.controls = await reader.decodeFromConstraints(
					constraints,
					this.video,
					( result ) => {
						if ( result ) {
							this.found( result.getText() );
						}
					}
				);
				if ( ! this.running ) {
					this.controls.stop();
				}
			}
		} catch ( e ) {
			this.fail(
				e && e.name === 'NotAllowedError'
					? __(
							'Camera access was refused. Allow the camera for this site in the browser settings, or type codes instead.',
							'stock-audit-for-woocommerce'
					  )
					: __(
							'The camera could not be started on this device.',
							'stock-audit-for-woocommerce'
					  )
			);
		}
	}

	/**
	 * The camera did not start.
	 *
	 * @param {string} message Message.
	 */
	fail( message ) {
		this.stop();
		this.onFail( message );
	}

	/**
	 * Stops the camera stream.
	 */
	stopStream() {
		if ( this.stream ) {
			this.stream.getTracks().forEach( ( track ) => track.stop() );
			this.stream = null;
		}
	}

	/**
	 * Stops the camera.
	 */
	stop() {
		this.running = false;
		window.cancelAnimationFrame( this.frame );
		if ( this.controls ) {
			this.controls.stop();
			this.controls = null;
		}
		this.stopStream();
		if ( this.video ) {
			this.video.srcObject = null;
		}
	}
}
