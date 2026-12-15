/**
 * Camera scanning. Uses the browser's own BarcodeDetector where there is
 * one (Chrome on Android); otherwise loads the bundled ZXing reader (Safari
 * on iPhone and iPad). Nothing is installed and nothing is loaded from
 * another site. Cameras need HTTPS (or localhost).
 */
import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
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

/**
 * @param {Object}   props
 * @param {Function} props.onCode  Called with each code read.
 * @param {Function} props.onClose Close the camera.
 */
export default function Scanner( { onCode, onClose } ) {
	const video = useRef();
	const last = useRef( { code: '', at: 0 } );
	// The latest callback, so a new render never restarts the camera.
	const handler = useRef( onCode );
	handler.current = onCode;
	const [ error, setError ] = useState( '' );
	const [ engine, setEngine ] = useState( '' );

	useEffect( () => {
		let stopped = false;
		let stream = null;
		let controls = null;
		let frame = 0;

		const found = ( code ) => {
			const now = Date.now();
			if (
				! code ||
				( code === last.current.code &&
					now - last.current.at < SAME_CODE_MS )
			) {
				return;
			}
			last.current = { code, at: now };
			handler.current( code );
		};

		const start = async () => {
			if ( ! window.isSecureContext ) {
				setError(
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
			const detector = await nativeDetector();
			try {
				if ( detector ) {
					setEngine( 'native' );
					stream =
						await window.navigator.mediaDevices.getUserMedia(
							constraints
						);
					if ( stopped ) {
						return;
					}
					video.current.srcObject = stream;
					await video.current.play();
					let busy = false;
					const tick = async () => {
						if ( stopped ) {
							return;
						}
						if ( ! busy && video.current.readyState >= 2 ) {
							busy = true;
							try {
								const codes = await detector.detect(
									video.current
								);
								if ( codes.length ) {
									found( codes[ 0 ].rawValue );
								}
							} catch ( e ) {
								// A frame that could not be read; try the next.
							}
							busy = false;
						}
						frame = window.requestAnimationFrame( tick );
					};
					tick();
				} else {
					setEngine( 'zxing' );
					const { BrowserMultiFormatReader } = await import(
						/* webpackChunkName: "count-zxing" */ '@zxing/browser'
					);
					if ( stopped ) {
						return;
					}
					const reader = new BrowserMultiFormatReader();
					controls = await reader.decodeFromConstraints(
						constraints,
						video.current,
						( result ) => {
							if ( result ) {
								found( result.getText() );
							}
						}
					);
					if ( stopped ) {
						controls.stop();
					}
				}
			} catch ( e ) {
				setError(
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
		};
		start();

		return () => {
			stopped = true;
			window.cancelAnimationFrame( frame );
			if ( controls ) {
				controls.stop();
			}
			if ( stream ) {
				stream.getTracks().forEach( ( track ) => track.stop() );
			}
		};
	}, [] );

	return (
		<div className="ext-sia-scanner" data-engine={ engine }>
			{ error ? (
				<p className="ext-sia-scanner__error">{ error }</p>
			) : (
				<div className="ext-sia-scanner__view">
					<video ref={ video } muted playsInline />
					<span className="ext-sia-scanner__aim" aria-hidden="true" />
				</div>
			) }
			<Button
				variant="secondary"
				className="ext-sia-big-button"
				onClick={ onClose }
			>
				{ __( 'Close camera', 'stock-audit-for-woocommerce' ) }
			</Button>
		</div>
	);
}
