import { resizeHeight } from './rules';
import { followTheme } from './theme';

const FAIL_AFTER_MS = 8000;

const tools = document.querySelectorAll( '.ik-lab-tool[data-lab-origin]' );
const timers = new WeakMap();

function onMessage( event ) {
	for ( const tool of tools ) {
		const height = resizeHeight(
			event,
			tool.querySelector( 'iframe' )?.contentWindow ?? null,
			tool.dataset.labOrigin,
			tool.dataset.resizeMessage
		);

		if ( height !== null ) {
			clearTimeout( timers.get( tool ) );
			tool.dataset.state = 'ready';
			tool.style.setProperty( '--ik-lab-tool-height', `${ height }px` );
			tool.style.setProperty(
				'--ik-lab-tool-height-narrow',
				`${ height }px`
			);
		}
	}
}

function startTimer( tool ) {
	if ( tool.dataset.state !== 'loading' || timers.has( tool ) ) {
		return;
	}

	timers.set(
		tool,
		setTimeout( () => {
			if ( tool.dataset.state === 'loading' ) {
				tool.dataset.state = 'failed';
			}
		}, FAIL_AFTER_MS )
	);
}

if ( tools.length ) {
	window.addEventListener( 'message', onMessage );
	followTheme( tools, {
		root: document.documentElement,
		systemDark: window.matchMedia( '(prefers-color-scheme: dark)' ),
		page: window,
		MutationObserver: window.MutationObserver,
	} );

	// The clock starts near the viewport, where a lazy frame loads: https://html.spec.whatwg.org/multipage/urls-and-fetching.html#lazy-loading-attributes
	const nearViewport = new IntersectionObserver(
		( entries ) => {
			for ( const entry of entries ) {
				if ( entry.isIntersecting ) {
					startTimer( entry.target );
					nearViewport.unobserve( entry.target );
				}
			}
		},
		{ rootMargin: '50%' }
	);

	for ( const tool of tools ) {
		if ( tool.querySelector( '.ik-lab-tool__note' ) ) {
			tool.dataset.state = 'loading';
			nearViewport.observe( tool );
		}
	}
}
