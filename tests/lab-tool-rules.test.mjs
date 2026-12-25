import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

import {
	isFromOrigin,
	resizeHeight,
} from '../wp-content/plugins/ik2/src/lab-tool/rules.js';

const LAB = 'https://lab.ivankristianto.com';
const frame = { name: 'tool frame' };
const message = ( overrides = {} ) => ( {
	origin: LAB,
	source: frame,
	data: { type: 'ik2-lab:resize', height: 612.4 },
	...overrides,
} );

test( 'a resize from the tool frame on the lab origin is accepted and rounded up', () => {
	assert.equal( resizeHeight( message(), frame, LAB ), 613 );
} );

test( 'the same message from another window is ignored', () => {
	assert.equal( resizeHeight( message( { source: {} } ), frame, LAB ), null );
	assert.equal( resizeHeight( message(), null, LAB ), null );
} );

test( 'the same message from another origin is ignored', () => {
	for ( const origin of [
		'https://www.ivankristianto.com',
		'https://lab.ivankristianto.com.evil.test',
		'http://lab.ivankristianto.com',
		'https://lab.ivankristianto.com:8443',
		'null',
		'',
	] ) {
		assert.equal(
			resizeHeight( message( { origin } ), frame, LAB ),
			null,
			origin
		);
	}
} );

test( 'an explicit default port still matches', () => {
	assert.equal( isFromOrigin( { origin: `${ LAB }:443` }, LAB ), true );
} );

test( 'other message shapes are ignored', () => {
	for ( const data of [
		null,
		'ik2-lab:resize',
		{ type: 'resize', height: 400 },
		{ type: 'ik2-lab:resize' },
		{ type: 'ik2-lab:resize', height: '400' },
		{ type: 'ik2-lab:resize', height: Number.NaN },
		{ type: 'ik2-lab:resize', height: -5 },
	] ) {
		assert.equal( resizeHeight( message( { data } ), frame, LAB ), null );
	}
} );

test( 'heights are clamped to the allowed range', () => {
	const at = ( height ) =>
		resizeHeight(
			message( { data: { type: 'ik2-lab:resize', height } } ),
			frame,
			LAB
		);

	assert.equal( at( 20 ), 160 );
	assert.equal( at( 99999 ), 4000 );
} );

const PLAY = 'https://play.ivankristianto.com';
const PLAY_MESSAGE = 'ik2-play:resize';
const gameMessage = ( overrides = {} ) => ( {
	origin: PLAY,
	source: frame,
	data: { type: PLAY_MESSAGE, height: 700.2 },
	...overrides,
} );

test( 'a game frame takes the play message from the play origin', () => {
	assert.equal( resizeHeight( gameMessage(), frame, PLAY, PLAY_MESSAGE ), 701 );
} );

test( 'a game frame ignores other origins, windows and messages', () => {
	for ( const overrides of [
		{ origin: LAB },
		{ origin: 'https://www.ivankristianto.com' },
		{ origin: 'https://play.ivankristianto.com.evil.test' },
		{ origin: 'http://play.ivankristianto.com' },
		{ origin: 'null' },
		{ source: {} },
		{ data: { type: 'ik2-lab:resize', height: 700 } },
		{ data: { type: PLAY_MESSAGE, height: '700' } },
	] ) {
		assert.equal(
			resizeHeight( gameMessage( overrides ), frame, PLAY, PLAY_MESSAGE ),
			null,
			JSON.stringify( overrides )
		);
	}
} );

test( 'a game height is clamped like a tool height', () => {
	const at = ( height ) =>
		resizeHeight(
			gameMessage( { data: { type: PLAY_MESSAGE, height } } ),
			frame,
			PLAY,
			PLAY_MESSAGE
		);

	assert.equal( at( 20 ), 160 );
	assert.equal( at( 99999 ), 4000 );
} );

test( 'a lab frame ignores the play message', () => {
	assert.equal(
		resizeHeight(
			message( { data: { type: PLAY_MESSAGE, height: 700 } } ),
			frame,
			LAB
		),
		null
	);
} );

test( 'the script and lab-rules.php clamp to the same range', () => {
	const php = readFileSync(
		new URL(
			'../wp-content/plugins/ik2/inc/post-types/lab-rules.php',
			import.meta.url
		),
		'utf8'
	);
	const limit = ( name ) =>
		Number( php.match( new RegExp( `const ${ name }\\s*= (\\d+);` ) )[ 1 ] );
	const at = ( height ) =>
		resizeHeight(
			message( { data: { type: 'ik2-lab:resize', height } } ),
			frame,
			LAB
		);

	assert.equal( at( 1 ), limit( 'MIN_HEIGHT' ) );
	assert.equal( at( 1e6 ), limit( 'MAX_HEIGHT' ) );
} );
