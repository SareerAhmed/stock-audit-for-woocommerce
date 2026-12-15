/**
 * Short beep and vibration after a scan, so counters can keep their eyes
 * on the shelf.
 */
let audio = null;

/**
 * Beeps (high = saved, low = problem) and vibrates where supported.
 *
 * @param {boolean} ok Success.
 */
export default function feedback( ok ) {
	try {
		if ( window.navigator.vibrate ) {
			window.navigator.vibrate( ok ? 40 : [ 80, 60, 80 ] );
		}
		const Context = window.AudioContext || window.webkitAudioContext;
		if ( ! Context ) {
			return;
		}
		audio = audio || new Context();
		const tone = audio.createOscillator();
		const gain = audio.createGain();
		tone.frequency.value = ok ? 1100 : 300;
		gain.gain.value = 0.08;
		tone.connect( gain );
		gain.connect( audio.destination );
		tone.start();
		tone.stop( audio.currentTime + ( ok ? 0.08 : 0.25 ) );
	} catch ( e ) {
		// Sound is optional.
	}
}
