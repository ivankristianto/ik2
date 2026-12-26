export function shownTheme( pinned, systemIsDark ) {
	return pinned || ( systemIsDark ? 'dark' : 'light' );
}

function isOnAnotherOrigin( frameWindow ) {
	try {
		// Throws unless the frame is still on our own about:blank: https://html.spec.whatwg.org/multipage/nav-history-apis.html#dom-location-href
		return ! frameWindow.location.href;
	} catch {
		return true;
	}
}

export function sendTheme( frame, trustedOrigin, messageType, theme ) {
	const frameWindow = frame.contentWindow;

	if ( frameWindow && isOnAnotherOrigin( frameWindow ) ) {
		frameWindow.postMessage( { type: messageType, theme }, trustedOrigin );
	}
}

export function followTheme(
	tools,
	{ root, systemDark, page, MutationObserver }
) {
	const framed = [ ...tools ]
		.filter( ( tool ) => tool.dataset.themeMessage )
		.map( ( tool ) => ( { tool, frame: tool.querySelector( 'iframe' ) } ) )
		.filter( ( { frame } ) => frame );

	if ( ! framed.length ) {
		return;
	}

	const send = ( { tool, frame } ) =>
		sendTheme(
			frame,
			tool.dataset.labOrigin,
			tool.dataset.themeMessage,
			shownTheme( root.dataset.theme, systemDark.matches )
		);
	const sendAll = () => framed.forEach( send );

	for ( const item of framed ) {
		item.frame.addEventListener( 'load', () => send( item ) );
	}

	new MutationObserver( sendAll ).observe( root, {
		attributes: true,
		attributeFilter: [ 'data-theme' ],
	} );
	systemDark.addEventListener( 'change', sendAll );
	page.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			sendAll();
		}
	} );
	sendAll();
}
