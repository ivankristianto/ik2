// Inlined in <head> by inc/color-scheme.php, so a pinned theme is set before first paint.
// No stored choice means the page follows the system. Without JS the switch stays hidden.
( () => {
	const KEY = 'ik2-theme';
	const root = document.documentElement;
	const systemDark = window.matchMedia( '(prefers-color-scheme: dark)' );
	// Printed just before this script; it decides the canvas colour until the CSS arrives.
	const meta = document.querySelector( 'meta[name="color-scheme"]' );

	const systemTheme = () => ( systemDark.matches ? 'dark' : 'light' );
	const current = () => root.dataset.theme || systemTheme();

	function stored() {
		try {
			const value = localStorage.getItem( KEY );
			return value === 'light' || value === 'dark' ? value : null;
		} catch {
			return null;
		}
	}

	function store( pin ) {
		try {
			if ( pin ) {
				localStorage.setItem( KEY, pin );
			} else {
				localStorage.removeItem( KEY );
			}
		} catch {}
	}

	function sync() {
		const pressed = String( current() === 'dark' );
		document
			.querySelectorAll( '.ik-theme-switch' )
			.forEach( ( button ) =>
				button.setAttribute( 'aria-pressed', pressed )
			);
	}

	function apply( pin ) {
		if ( pin ) {
			root.dataset.theme = pin;
		} else {
			delete root.dataset.theme;
		}
		if ( meta ) {
			meta.content = pin || 'light dark';
		}
		sync();
	}

	function toggle( event ) {
		if ( ! event.target.closest?.( '.ik-theme-switch' ) ) {
			return;
		}
		const next = current() === 'dark' ? 'light' : 'dark';
		// Picking what the system already shows hands control back to the system.
		const pin = next === systemTheme() ? null : next;
		store( pin );
		apply( pin );
	}

	root.dataset.themeSwitch = '';
	apply( stored() );

	// The header is parsed long before DOMContentLoaded; set the button's state as soon as it exists.
	const early = new window.MutationObserver( () => {
		if ( document.querySelector( '.ik-theme-switch' ) ) {
			sync();
			early.disconnect();
		}
	} );
	early.observe( root, { childList: true, subtree: true } );

	document.addEventListener( 'click', toggle );
	document.addEventListener( 'DOMContentLoaded', sync );
	systemDark.addEventListener( 'change', sync );
	window.addEventListener( 'storage', ( event ) => {
		if ( event.key === KEY ) {
			apply( stored() );
		}
	} );
	window.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			apply( stored() );
		}
	} );
} )();
