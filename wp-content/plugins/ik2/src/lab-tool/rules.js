export const RESIZE_MESSAGE = 'ik2-lab:resize';

const MIN_HEIGHT = 160;
const MAX_HEIGHT = 4000;

function originOf( candidate ) {
	try {
		return globalThis.Origin.from( candidate );
	} catch ( error ) {
		// A scripted MessageEvent has only the string: https://html.spec.whatwg.org/multipage/browsers.html#dom-origin-from
		if ( typeof candidate?.origin === 'string' ) {
			return globalThis.Origin.from( candidate.origin );
		}
		throw error;
	}
}

export function isFromOrigin( event, trusted ) {
	try {
		if ( 'Origin' in globalThis ) {
			return originOf( event ).isSameOrigin(
				globalThis.Origin.from( trusted )
			);
		}

		const sender = new URL( event.origin );

		// Opaque origins are "null": https://html.spec.whatwg.org/multipage/browsers.html#ascii-serialisation-of-an-origin
		return (
			sender.origin !== 'null' &&
			sender.origin === new URL( trusted ).origin
		);
	} catch {
		return false;
	}
}

export function resizeHeight(
	event,
	frameWindow,
	trustedOrigin,
	messageType = RESIZE_MESSAGE
) {
	if ( ! frameWindow || event.source !== frameWindow ) {
		return null;
	}

	if ( ! isFromOrigin( event, trustedOrigin ) ) {
		return null;
	}

	const data = event.data;

	if ( ! data || typeof data !== 'object' || data.type !== messageType ) {
		return null;
	}

	if (
		typeof data.height !== 'number' ||
		! Number.isFinite( data.height ) ||
		data.height <= 0
	) {
		return null;
	}

	return Math.min( MAX_HEIGHT, Math.max( MIN_HEIGHT, Math.ceil( data.height ) ) );
}
