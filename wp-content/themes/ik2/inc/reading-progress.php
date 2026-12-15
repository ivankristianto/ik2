<?php
/**
 * Reading progress line: a body class that lets the single-article CSS draw it on long, public posts.
 *
 * PHPUnit loads this file to test is_eligible(), so there is no ABSPATH guard.
 *
 * @package IK2
 */

declare(strict_types=1);

namespace IK2\Theme\ReadingProgress;

use IK2\Theme\ReadingTime;

const BODY_CLASS = 'ik-has-reading-progress';

const MIN_MINUTES = 5;

/**
 * Register hooks owned by this module.
 */
function bootstrap(): void {
	add_filter( 'body_class', __NAMESPACE__ . '\\add_body_class' );
}

/**
 * Whether a post qualifies for the line.
 *
 * @param string $post_type      Post type.
 * @param string $status         Post status.
 * @param bool   $needs_password Whether the content is still behind a password form.
 * @param int    $minutes        Reading time from ReadingTime\minutes(); 0 means no estimate.
 */
function is_eligible( string $post_type, string $status, bool $needs_password, int $minutes ): bool {
	return 'post' === $post_type
		&& 'publish' === $status
		&& ! $needs_password
		&& $minutes >= MIN_MINUTES;
}

/**
 * Add the eligibility class on single posts that pass is_eligible().
 *
 * @param array<int,string> $classes Body classes.
 * @return array<int,string>
 */
function add_body_class( array $classes ): array {
	if ( ! is_singular( 'post' ) ) {
		return $classes;
	}

	$post_id = (int) get_queried_object_id();

	if ( is_eligible(
		(string) get_post_type( $post_id ),
		(string) get_post_status( $post_id ),
		post_password_required( $post_id ),
		ReadingTime\minutes( $post_id )
	) ) {
		$classes[] = BODY_CLASS;
	}

	return $classes;
}
