<?php
/**
 * Opt-in seasonal styles from ik2-brand v0.6.1.
 *
 * @package IK2
 */

declare(strict_types=1);

namespace IK2\Theme\SeasonPreview;

defined( 'ABSPATH' ) || exit;

/** Register request-scoped seasonal hooks. */
function bootstrap(): void {
	add_action( 'send_headers', __NAMESPACE__ . '\\prevent_shared_caching' );
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue' );
	add_filter( 'language_attributes', __NAMESPACE__ . '\\add_season_attribute' );
}

/** Resolve the requested preset on supported routes. */
function selected_season(): string {
	if ( is_feed() || ( ! is_front_page() && ! is_singular( 'post' ) ) ) {
		return '';
	}

	return match ( filter_input( INPUT_GET, 'season' ) ) {
		'christmas' => 'christmas',
		'new-year'  => 'new-year',
		default     => '',
	};
}

/** Keep seasonal HTML out of shared and browser caches. */
function prevent_shared_caching(): void {
	if ( selected_season() !== '' ) {
		nocache_headers();
	}
}

/** Load the seasonal styles for an active preview. */
function enqueue(): void {
	if ( selected_season() === '' ) {
		return;
	}

	$stylesheet = 'assets/css/season-preview.css';
	wp_enqueue_style(
		'ik2-season-preview',
		get_theme_file_uri( $stylesheet ),
		[],
		(string) filemtime( get_theme_file_path( $stylesheet ) )
	);
}

/**
 * Add the season to the document for this request.
 *
 * @param string $attributes Existing attributes on the document element.
 */
function add_season_attribute( string $attributes ): string {
	$season = selected_season();

	return $season === '' ? $attributes : $attributes . ' data-season="' . esc_attr( $season ) . '"';
}
