<?php
/**
 * Frame rules for lab and play, and the lab's specimen: https://developer.mozilla.org/en-US/docs/Glossary/Origin
 *
 * @package IK2\Plugin
 */

declare(strict_types=1);

namespace IK2\Plugin\PostTypes\Lab\Rules;

const DEFAULT_ORIGIN = 'https://lab.ivankristianto.com';
const PLAY_ORIGIN    = 'https://play.ivankristianto.com';

const DEFAULT_HEIGHT = 480;
const MIN_HEIGHT     = 160;
const MAX_HEIGHT     = 4000;

const SPECIMEN_MAX_LINES  = 4;
const SPECIMEN_LINE_CHARS = 64;

/**
 * An http(s) URL's origin, or '' for a URL we would not frame: https://developer.mozilla.org/en-US/docs/Glossary/Origin
 *
 * @param string $url Absolute URL.
 */
function url_origin( string $url ): string {
	// Userinfo, backslashes and whitespace can disguise the host: https://url.spec.whatwg.org/#url-rendering-simplification.
	if ( 1 !== preg_match( '#^(https?)://([a-z0-9.-]+)(?::(\d{1,5}))?(?:/[^\s\\\\]*)?$#iD', $url, $parts ) ) {
		return '';
	}

	$scheme  = strtolower( $parts[1] );
	$port    = $parts[3] ?? '';
	$default = 'https' === $scheme ? '443' : '80';

	return $scheme . '://' . strtolower( $parts[2] ) . ( '' === $port || $default === $port ? '' : ':' . $port );
}

/**
 * Whether a tool or game URL sits on its section's origin: https://developer.mozilla.org/en-US/docs/Glossary/Origin
 *
 * @param string $url    Tool or game URL from the entry.
 * @param string $origin The section's origin, e.g. https://play.ivankristianto.com.
 */
function is_lab_url( string $url, string $origin ): bool {
	$expected = url_origin( $origin );

	return '' !== $expected && url_origin( $url ) === $expected;
}

/**
 * Starting height in px, clamped so the page does not shift far: https://web.dev/articles/cls
 *
 * @param int $px Requested height.
 */
function clamp_height( int $px ): int {
	if ( $px <= 0 ) {
		return DEFAULT_HEIGHT;
	}

	return max( MIN_HEIGHT, min( MAX_HEIGHT, $px ) );
}

/**
 * The frame bar's address, host and path only: https://url.spec.whatwg.org/#url-rendering-simplification
 *
 * @param string $url Tool or game URL.
 */
function display_address( string $url ): string {
	$address = (string) preg_replace( '#^https?://#i', '', $url );
	$address = (string) preg_replace( '/[?#].*$/', '', $address );

	return rtrim( $address, '/' );
}

/**
 * The specimen field as the lines the index prints: trimmed, blanks dropped, capped in count and length.
 *
 * @param string $raw Field value, one line of sample output per row.
 * @return list<string>
 */
function specimen_lines( string $raw ): array {
	$lines = [];
	$rows  = preg_split( '/\R/u', $raw );

	foreach ( is_array( $rows ) ? $rows : [] as $line ) {
		$line = trim( $line );

		if ( '' !== $line ) {
			$lines[] = mb_substr( $line, 0, SPECIMEN_LINE_CHARS );
		}
	}

	return array_slice( $lines, 0, SPECIMEN_MAX_LINES );
}
