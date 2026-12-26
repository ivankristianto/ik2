import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

import {
	followTheme,
	shownTheme,
} from '../wp-content/plugins/ik2/src/lab-tool/theme.js';

const PLAY = 'https://play.ivankristianto.com';
const LAB = 'https://lab.ivankristianto.com';

const listeners = () => {
	const added = {};
	return {
		addEventListener: ( type, listener ) => ( added[ type ] = listener ),
		fire: ( type ) => added[ type ]?.(),
	};
};

function setUp( { pinned, systemIsDark = false, tools } ) {
	const root = { dataset: pinned ? { theme: pinned } : {} };
	const systemDark = { matches: systemIsDark, ...listeners() };
	const observers = [];
	class MutationObserver {
		constructor( callback ) {
			this.callback = callback;
		}
		observe( target, options ) {
			observers.push( { target, options, callback: this.callback } );
		}
	}
	const page = {
		observers,
		pin( theme ) {
			if ( theme ) {
				root.dataset.theme = theme;
			} else {
				delete root.dataset.theme;
			}
			observers.forEach( ( { callback } ) => callback() );
		},
		setSystemDark( matches ) {
			systemDark.matches = matches;
			systemDark.fire( 'change' );
		},
	};

	followTheme( tools, { root, systemDark, MutationObserver } );
	return page;
}

function makeTool( dataset, { loaded = false } = {} ) {
	const sent = [];
	const frame = {
		contentDocument: loaded ? null : {},
		contentWindow: {
			postMessage: ( data, targetOrigin ) =>
				sent.push( { data, targetOrigin } ),
		},
		...listeners(),
	};
	return {
		dataset,
		sent,
		querySelector: () => frame,
		load() {
			frame.contentDocument = null;
			frame.fire( 'load' );
		},
	};
}

const game = ( options ) =>
	makeTool(
		{ labOrigin: PLAY, themeMessage: 'ik2-play:theme' },
		options
	);
const message = ( theme ) => ( {
	data: { type: 'ik2-play:theme', theme },
	targetOrigin: PLAY,
} );

test( 'a pinned theme wins over the system setting', () => {
	assert.equal( shownTheme( 'light', true ), 'light' );
	assert.equal( shownTheme( 'dark', false ), 'dark' );
	assert.equal( shownTheme( undefined, true ), 'dark' );
	assert.equal( shownTheme( undefined, false ), 'light' );
} );

test( 'a game gets the shown theme when its frame loads, on the play origin only', () => {
	const tool = game();
	setUp( { systemIsDark: true, tools: [ tool ] } );
	assert.deepEqual( tool.sent, [] );

	tool.load();
	assert.deepEqual( tool.sent, [ message( 'dark' ) ] );
} );

test( 'a frame that loaded before the script still gets the theme', () => {
	const tool = game( { loaded: true } );
	setUp( { pinned: 'dark', tools: [ tool ] } );
	assert.deepEqual( tool.sent, [ message( 'dark' ) ] );
} );

test( 'every switch reaches the game, both ways', () => {
	const tool = game();
	const page = setUp( { tools: [ tool ] } );
	assert.equal( page.observers[ 0 ].options.attributeFilter[ 0 ], 'data-theme' );

	tool.load();
	page.pin( 'dark' );
	page.pin( null );
	assert.deepEqual( tool.sent, [
		message( 'light' ),
		message( 'dark' ),
		message( 'light' ),
	] );
} );

test( 'a system change is followed, and a pin still wins', () => {
	const tool = game();
	const page = setUp( { tools: [ tool ] } );
	tool.load();
	page.setSystemDark( true );
	page.pin( 'light' );
	page.setSystemDark( false );
	assert.deepEqual(
		tool.sent.map( ( { data } ) => data.theme ),
		[ 'light', 'dark', 'light', 'light' ]
	);
} );

test( 'a switch before the frame loads waits for the load', () => {
	const tool = game();
	const page = setUp( { tools: [ tool ] } );
	page.pin( 'dark' );
	assert.deepEqual( tool.sent, [] );
	tool.load();
	assert.deepEqual( tool.sent, [ message( 'dark' ) ] );
} );

test( 'a lab frame gets nothing', () => {
	const lab = makeTool( { labOrigin: LAB }, { loaded: true } );
	const page = setUp( { pinned: 'dark', tools: [ lab ] } );
	lab.load();
	page.pin( 'light' );
	page.setSystemDark( true );
	assert.deepEqual( lab.sent, [] );
	assert.equal( page.observers.length, 0 );
} );

test( 'the block names the theme message on games only', () => {
	const php = readFileSync(
		new URL(
			'../wp-content/plugins/ik2/blocks/lab-tool/render.php',
			import.meta.url
		),
		'utf8'
	);
	const gameOnly = php.match( /if \( \$ik2_is_game \) \{([^}]*)\}/ )[ 1 ];
	assert.match( gameOnly, /'data-theme-message'\]\s*= 'ik2-play:theme'/ );
	assert.equal( php.split( 'data-theme-message' ).length, 2 );
} );
