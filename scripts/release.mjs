#!/usr/bin/env node
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { parseArgs } from 'node:util';

const PACKAGE_FILE = 'package.json';
const SEMVER = /^(\d+)\.(\d+)\.(\d+)$/;
const USAGE = `usage:
  pnpm release <patch|minor|major|X.Y.Z> [--dry-run]   open the version bump PR
  pnpm release tag <X.Y.Z> [--dry-run]                 tag the merged bump, which deploys`;

function run( cmd, args ) {
	try {
		return execFileSync( cmd, args, {
			encoding: 'utf8',
			stdio: [ 'ignore', 'pipe', 'pipe' ],
		} ).trim();
	} catch ( error ) {
		fail( `\`${ cmd } ${ args.join( ' ' ) }\` failed:\n${ error.stderr }` );
	}
}

function fail( message ) {
	throw new Error( message );
}

function nextVersion( current, bump ) {
	if ( SEMVER.test( bump ) ) {
		return bump;
	}
	if ( ! [ 'major', 'minor', 'patch' ].includes( bump ) ) {
		fail( USAGE );
	}
	const [ , major, minor, patch ] = current.match( SEMVER ).map( Number );
	const bumped = {
		major: `${ major + 1 }.0.0`,
		minor: `${ major }.${ minor + 1 }.0`,
		patch: `${ major }.${ minor }.${ patch + 1 }`,
	};
	return bumped[ bump ];
}

function isNewer( candidate, current ) {
	const a = candidate.match( SEMVER ).slice( 1 ).map( Number );
	const b = current.match( SEMVER ).slice( 1 ).map( Number );
	for ( let i = 0; i < 3; i++ ) {
		if ( a[ i ] !== b[ i ] ) {
			return a[ i ] > b[ i ];
		}
	}
	return false;
}

function headVersion() {
	return JSON.parse( run( 'git', [ 'show', `HEAD:${ PACKAGE_FILE }` ] ) )
		.version;
}

function shortHead() {
	return run( 'git', [ 'rev-parse', '--short', 'HEAD' ] );
}

function assertOnCurrentMain() {
	if ( run( 'git', [ 'branch', '--show-current' ] ) !== 'main' ) {
		fail( 'releases are cut from main. Switch to main first.' );
	}
	if ( run( 'git', [ 'status', '--porcelain' ] ) !== '' ) {
		fail( 'working tree is not clean. Commit your changes first.' );
	}
	run( 'gh', [ 'auth', 'status' ] );
	run( 'git', [ 'fetch', '--quiet', '--tags', 'origin', 'main' ] );
	if (
		run( 'git', [ 'rev-parse', 'HEAD' ] ) !==
		run( 'git', [ 'rev-parse', 'origin/main' ] )
	) {
		fail(
			'local main differs from origin/main. Run `git pull --ff-only` first.'
		);
	}
}

function assertTagIsNew( tag ) {
	if ( run( 'git', [ 'tag', '--list', tag ] ) !== '' ) {
		fail( `tag ${ tag } already exists.` );
	}
}

function assertNewerThanReleased( version ) {
	const released = run( 'git', [ 'tag', '--list', 'v*' ] )
		.split( '\n' )
		.map( ( tag ) => tag.slice( 1 ) )
		.filter( ( name ) => SEMVER.test( name ) );
	const blocker = released.find( ( name ) => ! isNewer( version, name ) );
	if ( blocker ) {
		fail( `${ version } is not newer than the released ${ blocker }.` );
	}
}

// Refuse to ship a commit that failed the lint gates on CI.
function assertQualityPassed() {
	const sha = run( 'git', [ 'rev-parse', 'HEAD' ] );
	const conclusion = run( 'gh', [
		'run',
		'list',
		'--workflow',
		'Quality',
		'--commit',
		sha,
		'--limit',
		'1',
		'--json',
		'status,conclusion',
		'--jq',
		'.[0] | if . == null then "none" elif .status != "completed" then "pending" else .conclusion end',
	] );
	if ( conclusion === 'success' ) {
		return;
	}
	fail(
		`Quality workflow for HEAD is "${ conclusion }". It must pass before a release.`
	);
}

function writeVersion( version ) {
	const source = readFileSync( PACKAGE_FILE, 'utf8' );
	// Regex instead of JSON round-trip so the file's tab indentation survives.
	writeFileSync(
		PACKAGE_FILE,
		source.replace( /"version": "[^"]+"/, `"version": "${ version }"` )
	);
}

function openReleasePr( bump, dryRun ) {
	const current = headVersion();
	const version = nextVersion( current, bump );
	const tag = `v${ version }`;
	const branch = `release-${ tag.replaceAll( '.', '-' ) }`;
	const title = `chore(release): ${ tag }`;

	if ( ! isNewer( version, current ) ) {
		fail( `${ version } is not newer than the current ${ current }.` );
	}
	assertOnCurrentMain();
	assertTagIsNew( tag );
	if ( run( 'git', [ 'ls-remote', 'origin', `refs/heads/${ branch }` ] ) ) {
		fail(
			`branch ${ branch } is already on origin. Use its PR, or delete the branch to start over.`
		);
	}
	assertQualityPassed();

	if ( dryRun ) {
		process.stdout.write(
			`dry run: would open a PR from ${ branch } bumping ${ current } -> ${ version } on ${ shortHead() }\n`
		);
		return;
	}

	run( 'git', [ 'switch', '--quiet', '--create', branch ] );
	try {
		writeVersion( version );
		run( 'git', [ 'add', PACKAGE_FILE ] );
		run( 'git', [ 'commit', '-m', title ] );
		run( 'git', [
			'push',
			'--no-follow-tags',
			'origin',
			`refs/heads/${ branch }:refs/heads/${ branch }`,
		] );
	} finally {
		run( 'git', [ 'switch', '--quiet', '--discard-changes', 'main' ] );
		run( 'git', [ 'branch', '--quiet', '-D', branch ] );
	}
	const url = run( 'gh', [
		'pr',
		'create',
		'--base',
		'main',
		'--head',
		branch,
		'--title',
		title,
		'--body',
		`Bumps \`${ PACKAGE_FILE }\` from ${ current } to ${ version }.\n\nMerging this does not release or deploy. After Quality passes on main, run \`pnpm release tag ${ version }\`.`,
	] );
	process.stdout.write(
		`Opened ${ url }\n` +
			`After it is merged and Quality passes on main: git pull --ff-only && pnpm release tag ${ version }\n`
	);
}

function tagRelease( version, dryRun ) {
	if ( ! SEMVER.test( version ) ) {
		fail( USAGE );
	}
	const tag = `v${ version }`;

	assertOnCurrentMain();
	assertTagIsNew( tag );
	const committed = headVersion();
	if ( committed !== version ) {
		fail(
			`${ PACKAGE_FILE } on main is ${ committed }, not ${ version }. Merge the release PR first.`
		);
	}
	assertNewerThanReleased( version );
	assertQualityPassed();

	if ( dryRun ) {
		process.stdout.write(
			`dry run: would tag ${ shortHead() } as ${ tag } and release it\n`
		);
		return;
	}

	run( 'git', [ 'tag', '-a', tag, '-m', tag ] );
	try {
		run( 'git', [
			'push',
			'--no-follow-tags',
			'origin',
			`refs/tags/${ tag }`,
		] );
	} catch ( error ) {
		run( 'git', [ 'tag', '-d', tag ] );
		throw error;
	}
	run( 'gh', [
		'release',
		'create',
		tag,
		'--verify-tag',
		'--generate-notes',
		'--title',
		tag,
	] );

	const repo = run( 'gh', [
		'repo',
		'view',
		'--json',
		'url',
		'--jq',
		'.url',
	] );
	process.stdout.write(
		`Released ${ tag }.\n` +
			`Images build and Dokploy redeploys from: ${ repo }/actions/workflows/build.yml\n`
	);
}

function main() {
	const { values, positionals } = parseArgs( {
		allowPositionals: true,
		options: { 'dry-run': { type: 'boolean', default: false } },
	} );
	const dryRun = values[ 'dry-run' ];

	if ( positionals.length === 2 && positionals[ 0 ] === 'tag' ) {
		tagRelease( positionals[ 1 ], dryRun );
	} else if ( positionals.length === 1 ) {
		openReleasePr( positionals[ 0 ], dryRun );
	} else {
		fail( USAGE );
	}
}

try {
	main();
} catch ( error ) {
	process.stderr.write( `release: ${ error.message }\n` );
	process.exitCode = 1;
}
