import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import {
	chmodSync,
	copyFileSync,
	cpSync,
	existsSync,
	mkdirSync,
	mkdtempSync,
	readFileSync,
	rmSync,
	writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { delimiter, dirname, join } from 'node:path';
import test, { after } from 'node:test';
import { fileURLToPath } from 'node:url';

const ROOT = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const PR_URL = 'https://example.test/pull/1';
const BRANCH = 'release-v1-2-4';

const scratch = mkdtempSync( join( tmpdir(), 'release-' ) );
after( () => rmSync( scratch, { recursive: true, force: true } ) );

const GH_STUB = `#!/usr/bin/env node
const { appendFileSync } = require( 'node:fs' );
const args = process.argv.slice( 2 );
appendFileSync( process.env.GH_LOG, JSON.stringify( args ) + '\\n' );
const command = args.slice( 0, 2 ).join( ' ' );
if ( command === process.env.GH_FAIL ) {
	process.stderr.write( 'stubbed failure' );
	process.exit( 1 );
}
const replies = {
	'auth status': '',
	'run list': process.env.GH_QUALITY,
	'pr create': '${ PR_URL }',
	'release create': '',
	'repo view': 'https://example.test',
};
if ( ! ( command in replies ) ) {
	process.stderr.write( 'unexpected gh ' + command );
	process.exit( 1 );
}
console.log( replies[ command ] );
`;

const bin = join( scratch, 'bin' );
mkdirSync( bin );
writeFileSync( join( bin, 'gh' ), GH_STUB );
chmodSync( join( bin, 'gh' ), 0o755 );

const env = {
	...process.env,
	PATH: bin + delimiter + process.env.PATH,
	GIT_CONFIG_GLOBAL: '/dev/null',
	GIT_CONFIG_NOSYSTEM: '1',
	GIT_AUTHOR_NAME: 'Test',
	GIT_AUTHOR_EMAIL: 'test@example.test',
	GIT_COMMITTER_NAME: 'Test',
	GIT_COMMITTER_EMAIL: 'test@example.test',
};
for ( const key of [ 'GIT_DIR', 'GIT_WORK_TREE', 'GIT_INDEX_FILE' ] ) {
	delete env[ key ];
}

function git( cwd, ...args ) {
	return execFileSync( 'git', args, {
		cwd,
		env,
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
}

function packageJson( version ) {
	return `{\n\t"name": "fixture",\n\t"version": "${ version }"\n}\n`;
}

let fixtureCount = 0;

function fixtureAt( base ) {
	return {
		base,
		remote: join( base, 'remote.git' ),
		clone: join( base, 'clone' ),
		ghLog: join( base, 'gh.log' ),
	};
}

function copyOf( template ) {
	const fx = fixtureAt( join( scratch, `fixture-${ fixtureCount++ }` ) );
	cpSync( template.base, fx.base, { recursive: true } );
	return fx;
}

function buildInitial() {
	const base = join( scratch, 'initial' );
	const remote = join( base, 'remote.git' );
	const clone = join( base, 'clone' );
	mkdirSync( base );
	git( base, 'init', '--quiet', '--bare', '-b', 'main', remote );
	git( base, 'clone', '--quiet', remote, clone );
	git( clone, 'remote', 'set-url', 'origin', '../remote.git' );
	git( clone, 'switch', '--quiet', '-C', 'main' );
	mkdirSync( join( clone, 'scripts' ) );
	copyFileSync(
		join( ROOT, 'scripts', 'release.mjs' ),
		join( clone, 'scripts', 'release.mjs' )
	);
	writeFileSync( join( clone, 'package.json' ), packageJson( '1.2.3' ) );
	git( clone, 'add', 'package.json', 'scripts' );
	git( clone, 'commit', '--quiet', '-m', 'feat: start' );
	git( clone, 'tag', '-a', 'v1.2.3', '-m', 'v1.2.3' );
	git( clone, 'push', '--quiet', '-u', 'origin', 'main', 'v1.2.3' );

	const hook = join( remote, 'hooks', 'pre-receive' );
	writeFileSync( hook, '#!/bin/sh\ncat >> ../pushes\n' );
	chmodSync( hook, 0o755 );
	return fixtureAt( base );
}

function release( fx, args, { quality = 'success', ghFail = '' } = {} ) {
	return spawnSync(
		process.execPath,
		[ join( 'scripts', 'release.mjs' ), ...args ],
		{
			cwd: fx.clone,
			encoding: 'utf8',
			env: {
				...env,
				GH_LOG: fx.ghLog,
				GH_QUALITY: quality,
				GH_FAIL: ghFail,
			},
		}
	);
}

function ghCalls( fx, command ) {
	if ( ! existsSync( fx.ghLog ) ) {
		return [];
	}
	return readFileSync( fx.ghLog, 'utf8' )
		.trim()
		.split( '\n' )
		.map( ( line ) => JSON.parse( line ) )
		.filter( ( args ) => args.slice( 0, 2 ).join( ' ' ) === command );
}

function pushedRefs( fx ) {
	const log = join( fx.base, 'pushes' );
	if ( ! existsSync( log ) ) {
		return [];
	}
	return readFileSync( log, 'utf8' )
		.trim()
		.split( '\n' )
		.map( ( line ) => line.split( ' ' )[ 2 ] );
}

function refs( cwd ) {
	return git( cwd, 'for-each-ref', '--format=%(refname) %(objectname)' );
}

function mergeOnRemote( fx, branch ) {
	const tree = git( fx.remote, 'rev-parse', `${ branch }^{tree}` );
	const merge = git(
		fx.remote,
		'commit-tree',
		tree,
		'-p',
		'main',
		'-p',
		branch,
		'-m',
		'Merge pull request #1'
	);
	git( fx.remote, 'update-ref', 'refs/heads/main', merge );
	git( fx.remote, 'update-ref', '-d', `refs/heads/${ branch }` );
	return merge;
}

const initial = buildInitial();
const fixture = () => copyOf( initial );

function buildMerged() {
	const fx = fixture();
	const prepared = release( fx, [ 'patch' ] );
	assert.equal( prepared.status, 0, prepared.stderr );
	const merge = mergeOnRemote( fx, BRANCH );
	git( fx.clone, 'pull', '--quiet', '--ff-only' );
	rmSync( join( fx.base, 'pushes' ) );
	return { ...fx, merge };
}

const merged = buildMerged();
const mergedFixture = () => ( { ...copyOf( merged ), merge: merged.merge } );

function assertRefused( fx, args, message, options ) {
	const before = [ refs( fx.remote ), git( fx.clone, 'tag' ) ];
	const result = release( fx, args, options );
	assert.equal( result.status, 1, result.stdout );
	assert.match( result.stderr, message );
	assert.deepEqual( [ refs( fx.remote ), git( fx.clone, 'tag' ) ], before );
	assert.deepEqual( pushedRefs( fx ), [] );
	assert.deepEqual( ghCalls( fx, 'release create' ), [] );
}

test( 'preparing pushes one bump commit on a branch and opens a PR', () => {
	const fx = fixture();
	const main = git( fx.remote, 'rev-parse', 'main' );
	const result = release( fx, [ 'patch' ] );

	assert.equal( result.status, 0, result.stderr );
	assert.match( result.stdout, /pnpm release tag 1\.2\.4/ );
	assert.ok( result.stdout.includes( PR_URL ) );
	assert.deepEqual( pushedRefs( fx ), [ `refs/heads/${ BRANCH }` ] );
	assert.equal( git( fx.remote, 'rev-parse', 'main' ), main );
	assert.equal( git( fx.remote, 'rev-parse', `${ BRANCH }^` ), main );
	assert.equal(
		git( fx.remote, 'diff', '--name-only', 'main', BRANCH ),
		'package.json'
	);
	assert.equal(
		git( fx.remote, 'show', `${ BRANCH }:package.json` ),
		packageJson( '1.2.4' ).trim()
	);
	assert.equal(
		git( fx.remote, 'log', '-1', '--format=%s', BRANCH ),
		'chore(release): v1.2.4'
	);
	assert.equal( git( fx.remote, 'tag' ), 'v1.2.3' );
	assert.deepEqual( ghCalls( fx, 'release create' ), [] );

	const [ prArgs ] = ghCalls( fx, 'pr create' );
	assert.equal( prArgs[ prArgs.indexOf( '--base' ) + 1 ], 'main' );
	assert.equal( prArgs[ prArgs.indexOf( '--head' ) + 1 ], BRANCH );
	assert.equal( git( fx.clone, 'branch', '--show-current' ), 'main' );
	assert.equal( git( fx.clone, 'branch', '--list', BRANCH ), '' );
	assert.equal( git( fx.clone, 'status', '--porcelain' ), '' );
} );

test( 'tagging pushes only the tag, on the merged commit', () => {
	const fx = mergedFixture();
	const result = release( fx, [ 'tag', '1.2.4' ] );

	assert.equal( result.status, 0, result.stderr );
	assert.deepEqual( pushedRefs( fx ), [ 'refs/tags/v1.2.4' ] );
	assert.equal( git( fx.remote, 'rev-parse', 'v1.2.4^{}' ), fx.merge );
	assert.equal( git( fx.remote, 'rev-parse', 'main' ), fx.merge );
	assert.deepEqual( ghCalls( fx, 'release create' ), [
		[
			'release',
			'create',
			'v1.2.4',
			'--verify-tag',
			'--generate-notes',
			'--title',
			'v1.2.4',
		],
	] );
	const qualityArgs = ghCalls( fx, 'run list' ).at( -1 );
	assert.equal(
		qualityArgs[ qualityArgs.indexOf( '--commit' ) + 1 ],
		fx.merge
	);
} );

test( 'dry runs change nothing', () => {
	const fx = fixture();
	const before = [ refs( fx.remote ), refs( fx.clone ) ];
	const prepare = release( fx, [ 'minor', '--dry-run' ] );
	assert.equal( prepare.status, 0, prepare.stderr );
	assert.match( prepare.stdout, /release-v1-3-0 bumping 1\.2\.3 -> 1\.3\.0/ );
	assert.deepEqual( [ refs( fx.remote ), refs( fx.clone ) ], before );
	assert.deepEqual( ghCalls( fx, 'pr create' ), [] );

	const mergedFx = mergedFixture();
	const mergedBefore = [ refs( mergedFx.remote ), refs( mergedFx.clone ) ];
	const tag = release( mergedFx, [ 'tag', '1.2.4', '--dry-run' ] );
	assert.equal( tag.status, 0, tag.stderr );
	assert.match( tag.stdout, /would tag [0-9a-f]+ as v1\.2\.4/ );
	assert.deepEqual(
		[ refs( mergedFx.remote ), refs( mergedFx.clone ) ],
		mergedBefore
	);
	assert.deepEqual( ghCalls( mergedFx, 'release create' ), [] );
} );

for ( const [ step, args, setup ] of [
	[ 'prepare', [ 'patch' ], fixture ],
	[ 'tag', [ 'tag', '1.2.4' ], mergedFixture ],
] ) {
	test( `${ step } refuses off main`, () => {
		const fx = setup();
		git( fx.clone, 'switch', '--quiet', '-c', 'other' );
		assertRefused( fx, args, /Switch to main/ );
	} );

	test( `${ step } refuses a dirty tree`, () => {
		const fx = setup();
		writeFileSync( join( fx.clone, 'stray.txt' ), 'x' );
		assertRefused( fx, args, /not clean/ );
	} );

	test( `${ step } refuses when local main is ahead or behind`, () => {
		const fx = setup();
		git( fx.clone, 'commit', '--quiet', '--allow-empty', '-m', 'fix: x' );
		assertRefused( fx, args, /differs from origin\/main/ );
		git( fx.clone, 'reset', '--quiet', '--hard', 'HEAD~1' );
		const ahead = git(
			fx.remote,
			'commit-tree',
			'main^{tree}',
			'-p',
			'main',
			'-m',
			'fix: y'
		);
		git( fx.remote, 'update-ref', 'refs/heads/main', ahead );
		assertRefused( fx, args, /differs from origin\/main/ );
	} );

	test( `${ step } refuses a tag that exists only on the remote`, () => {
		const fx = setup();
		git( fx.remote, 'tag', 'v1.2.4', 'main' );
		const before = refs( fx.remote );
		const result = release( fx, args );
		assert.equal( result.status, 1 );
		assert.match( result.stderr, /tag v1\.2\.4 already exists/ );
		assert.equal( refs( fx.remote ), before );
	} );

	for ( const quality of [ 'failure', 'pending', 'none' ] ) {
		test( `${ step } refuses when Quality is ${ quality }`, () => {
			assertRefused( setup(), args, new RegExp( `"${ quality }"` ), {
				quality,
			} );
		} );
	}
}

test( 'prepare refuses a version that is not newer', () => {
	const fx = fixture();
	assertRefused( fx, [ '1.2.3' ], /not newer than the current/ );
	assertRefused( fx, [ '1.1.9' ], /not newer than the current/ );
} );

test( 'prepare refuses while its branch is still on origin', () => {
	const fx = fixture();
	git( fx.remote, 'branch', BRANCH, 'main' );
	assertRefused( fx, [ 'patch' ], /already on origin/ );
} );

test( 'tag refuses before the bump PR is merged', () => {
	assertRefused(
		fixture(),
		[ 'tag', '1.2.4' ],
		/package\.json on main is 1\.2\.3, not 1\.2\.4/
	);
} );

test( 'tag refuses a version older than one already released', () => {
	const fx = mergedFixture();
	git( fx.clone, 'tag', 'v1.10.0' );
	assertRefused(
		fx,
		[ 'tag', '1.2.4' ],
		/not newer than the released 1\.10/
	);
} );

test( 'unknown arguments are refused', () => {
	const fx = fixture();
	for ( const args of [
		[],
		[ 'tag' ],
		[ 'tag', 'patch' ],
		[ 'huge' ],
		[ 'patch', 'extra' ],
	] ) {
		assertRefused( fx, args, /usage:/ );
	}
	assertRefused( fx, [ 'patch', '--dryrun' ], /Unknown option/ );
} );

test( 'a rejected push leaves the clone ready to retry', () => {
	const reject = '#!/bin/sh\nexit 1\n';
	const fx = fixture();
	const hook = join( fx.remote, 'hooks', 'pre-receive' );
	writeFileSync( hook, reject );
	assertRefused( fx, [ 'patch' ], /git push/ );
	assert.equal( git( fx.clone, 'branch', '--show-current' ), 'main' );
	assert.equal( git( fx.clone, 'branch', '--list', BRANCH ), '' );
	assert.equal( git( fx.clone, 'status', '--porcelain' ), '' );

	const mergedFx = mergedFixture();
	writeFileSync( join( mergedFx.remote, 'hooks', 'pre-receive' ), reject );
	assertRefused( mergedFx, [ 'tag', '1.2.4' ], /git push/ );
} );

test( 'a failed GitHub release reports the command to rerun', () => {
	const fx = mergedFixture();
	const result = release( fx, [ 'tag', '1.2.4' ], {
		ghFail: 'release create',
	} );
	assert.equal( result.status, 1 );
	assert.match(
		result.stderr,
		/gh release create v1\.2\.4 --verify-tag --generate-notes --title v1\.2\.4/
	);
	assert.equal( git( fx.remote, 'rev-parse', 'v1.2.4^{}' ), fx.merge );
} );
