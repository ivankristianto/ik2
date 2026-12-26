export function shownTheme( pinned, systemIsDark ) {
	return pinned || ( systemIsDark ? 'dark' : 'light' );
}

export function sendTheme( frame, trustedOrigin, messageType, theme ) {
	// Null once the frame has left about:blank for another origin: https://html.spec.whatwg.org/multipage/iframe-embed-object.html#dom-iframe-contentdocument
	if ( frame.contentDocument !== null ) {
		return;
	}

	frame.contentWindow?.postMessage(
		{ type: messageType, theme },
		trustedOrigin
	);
}

export function followTheme( tools, { root, systemDark, MutationObserver } ) {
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
	sendAll();
}
