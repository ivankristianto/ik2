#!/usr/bin/env node
/**
 * Copy the theme's theme.json into design-system/ and generate its CSS custom properties.
 * Also fails when settings.custom.scheme drifts from the hex palette. Usage: pnpm tokens [--check]
 */
import { existsSync, readFileSync, writeFileSync } from 'node:fs';

const SOURCE = 'wp-content/themes/ik2/theme.json';
const COPY = 'design-system/theme.json';
const CSS = 'design-system/tokens.css';

const PRESETS = [
	[ 'color', 'palette', 'color' ],
	[ 'typography', 'fontSizes', 'size', 'font-size' ],
	[ 'typography', 'fontFamilies', 'fontFamily', 'font-family' ],
	[ 'spacing', 'spacingSizes', 'size', 'spacing' ],
	[ 'border', 'radiusSizes', 'size', 'border-radius' ],
	[ 'shadow', 'presets', 'shadow' ],
];

// Same word split as WordPress's _wp_to_kebab_case(): "webApis" -> "web-apis", "2xl" -> "2-xl".
function kebab( value ) {
	return String( value )
		.match( /[A-Z]{2,}(?=[A-Z][a-z]+\d*|\b)|[A-Z]?[a-z]+\d*|[A-Z]|\d+/g )
		.join( '-' )
		.toLowerCase();
}

function presetLines( settings ) {
	return PRESETS.flatMap( ( [ group, list, field, type = group ] ) =>
		( settings[ group ]?.[ list ] ?? [] ).map(
			( preset ) =>
				`--wp--preset--${ type }--${ kebab( preset.slug ) }: ${
					preset[ field ]
				};`
		)
	);
}

function customLines( node, path = [] ) {
	return Object.entries( node ).flatMap( ( [ key, value ] ) =>
		typeof value === 'object'
			? customLines( value, [ ...path, kebab( key ) ] )
			: [
					`--wp--custom--${ [ ...path, kebab( key ) ].join(
						'--'
					) }: ${ value };`,
				]
	);
}

function layoutLines( layout = {} ) {
	return [
		[ 'content-size', layout.contentSize ],
		[ 'wide-size', layout.wideSize ],
	]
		.filter( ( [ , value ] ) => value )
		.map(
			( [ name, value ] ) => `--wp--style--global--${ name }: ${ value };`
		);
}

function renderCss( theme ) {
	const lines = [
		...presetLines( theme.settings ),
		...customLines( theme.settings.custom ?? {} ),
		...layoutLines( theme.settings.layout ),
	];
	return [
		`/* Generated from ${ SOURCE } by scripts/sync-tokens.mjs. Do not edit; run \`pnpm tokens\`. */`,
		'',
		':root {',
		...lines.map( ( line ) => `  ${ line }` ),
		'}',
		'',
	].join( '\n' );
}

// Static oklch(L% C H) to 8-bit sRGB, the conversion CSS Color 4 defines.
function oklchToRgb( value ) {
	const match = /^oklch\(\s*([\d.]+)%\s+([\d.]+)\s+([\d.]+)\s*\)$/.exec( value );
	if ( ! match ) {
		return null;
	}
	const [ lightness, chroma, hue ] = match.slice( 1 ).map( Number );
	const l = lightness / 100;
	const a = chroma * Math.cos( ( hue * Math.PI ) / 180 );
	const b = chroma * Math.sin( ( hue * Math.PI ) / 180 );
	const lms = [
		l + 0.3963377774 * a + 0.2158037573 * b,
		l - 0.1055613458 * a - 0.0638541728 * b,
		l - 0.0894841775 * a - 1.291485548 * b,
	].map( ( v ) => v ** 3 );
	return [
		[ 4.0767416621, -3.3077115913, 0.2309699292 ],
		[ -1.2684380046, 2.6097574011, -0.3413193965 ],
		[ -0.0041960863, -0.7034186147, 1.707614701 ],
	].map( ( row ) => {
		const linear = row.reduce( ( sum, k, i ) => sum + k * lms[ i ], 0 );
		const encoded =
			linear <= 0.0031308
				? 12.92 * linear
				: 1.055 * Math.max( linear, 0 ) ** ( 1 / 2.4 ) - 0.055;
		return Math.round( Math.min( 1, Math.max( 0, encoded ) ) * 255 );
	} );
}

const camel = ( slug ) => slug.replace( /-([a-z])/g, ( _, c ) => c.toUpperCase() );

// The editor keeps the hex palette; the front end paints settings.custom.scheme. They must agree.
function schemeProblems( theme ) {
	const scheme = theme.settings.custom?.scheme ?? {};
	const problems = [];
	for ( const { slug, color } of theme.settings.color.palette ) {
		const light = scheme.light?.[ camel( slug ) ];
		const rgb = light && oklchToRgb( light );
		const hex = color.match( /[0-9a-f]{2}/gi ).map( ( h ) => parseInt( h, 16 ) );
		if ( ! rgb ) {
			problems.push( `scheme.light.${ camel( slug ) } is missing or not static oklch()` );
		} else if ( rgb.some( ( v, i ) => Math.abs( v - hex[ i ] ) > 1 ) ) {
			problems.push( `scheme.light.${ camel( slug ) } ${ light } does not render ${ color }` );
		}
		if ( ! oklchToRgb( scheme.dark?.[ camel( slug ) ] ?? '' ) ) {
			problems.push( `scheme.dark.${ camel( slug ) } is missing or not static oklch()` );
		}
	}
	for ( const wash of Object.keys( theme.settings.custom.color?.categoryWash ?? {} ) ) {
		if ( ! scheme.dark?.categoryWash?.[ wash ] ) {
			problems.push( `scheme.dark.categoryWash.${ wash } is missing` );
		}
	}
	for ( const key of [ 'band', 'bandText', 'bandMuted', 'bandAccent', 'syntax.string', 'scrim', 'shadow.sm', 'shadow.md' ] ) {
		if ( ! key.split( '.' ).reduce( ( node, k ) => node?.[ k ], scheme.dark ) ) {
			problems.push( `scheme.dark.${ key } is missing` );
		}
	}
	return problems;
}

const source = readFileSync( SOURCE, 'utf8' );
const outputs = new Map( [
	[ COPY, source ],
	[ CSS, renderCss( JSON.parse( source ) ) ],
] );

const problems = schemeProblems( JSON.parse( source ) );
if ( problems.length ) {
	process.stderr.write( `tokens: ${ problems.join( '\ntokens: ' ) }\n` );
	process.exit( 1 );
}

if ( process.argv.includes( '--check' ) ) {
	const stale = [ ...outputs ].filter(
		( [ file, content ] ) =>
			! existsSync( file ) || readFileSync( file, 'utf8' ) !== content
	);
	if ( stale.length ) {
		process.stderr.write(
			`tokens: out of date with ${ SOURCE }: ${ stale
				.map( ( [ file ] ) => file )
				.join( ', ' ) }. Run \`pnpm tokens\`.\n`
		);
		process.exit( 1 );
	}
} else {
	outputs.forEach( ( content, file ) => writeFileSync( file, content ) );
}
