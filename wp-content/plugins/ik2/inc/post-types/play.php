<?php
/**
 * Play post type, a page per game: https://developer.wordpress.org/reference/functions/register_post_type/
 *
 * @package IK2\Plugin
 */

declare(strict_types=1);

namespace IK2\Plugin\PostTypes\Play;

defined( 'ABSPATH' ) || exit;

const POST_TYPE = 'play';

const SCHEMA_VERSION = 1;

/**
 * Hook the post type on init: https://developer.wordpress.org/reference/functions/register_post_type/
 */
function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\\register' );
	add_action( 'init', __NAMESPACE__ . '\\maybe_upgrade', 20 );
}

/**
 * Public at /play/<slug>/: https://developer.wordpress.org/reference/functions/register_post_type/#parameters
 */
function register(): void {
	register_post_type(
		POST_TYPE,
		[
			'labels'              => [
				'name'                  => _x( 'Play', 'post type general name', 'ik2' ),
				'singular_name'         => _x( 'Game', 'post type singular name', 'ik2' ),
				'menu_name'             => _x( 'Play', 'admin menu', 'ik2' ),
				'name_admin_bar'        => _x( 'Game', 'add new on admin bar', 'ik2' ),
				'add_new'               => __( 'Add New', 'ik2' ),
				'add_new_item'          => __( 'Add New Game', 'ik2' ),
				'new_item'              => __( 'New Game', 'ik2' ),
				'edit_item'             => __( 'Edit Game', 'ik2' ),
				'view_item'             => __( 'View Game', 'ik2' ),
				'view_items'            => __( 'View Games', 'ik2' ),
				'all_items'             => __( 'All Games', 'ik2' ),
				'search_items'          => __( 'Search Games', 'ik2' ),
				'not_found'             => __( 'No games found.', 'ik2' ),
				'not_found_in_trash'    => __( 'No games found in Trash.', 'ik2' ),
				'featured_image'        => __( 'Game picture', 'ik2' ),
				'set_featured_image'    => __( 'Set game picture', 'ik2' ),
				'remove_featured_image' => __( 'Remove game picture', 'ik2' ),
				'use_featured_image'    => __( 'Use as game picture', 'ik2' ),
			],
			'public'              => true,
			'show_in_rest'        => true,
			'menu_position'       => 22,
			'menu_icon'           => 'dashicons-games',
			'has_archive'         => false,
			'rewrite'             => [
				'slug'       => 'play',
				'with_front' => false,
			],
			'exclude_from_search' => true,
			'show_in_nav_menus'   => false,
			'supports'            => [
				'title',
				'editor',
				'excerpt',
				'thumbnail',
				'revisions',
				'author',
				'custom-fields',
			],
		]
	);
}

/**
 * Add the rules once per version: https://developer.wordpress.org/reference/functions/flush_rewrite_rules/
 */
function maybe_upgrade(): void {
	if ( (int) get_option( 'ik2_play_schema_version', 0 ) >= SCHEMA_VERSION ) {
		return;
	}

	if ( class_exists( 'WPSEO_Options' ) && \WPSEO_Options::get( 'noindex-' . POST_TYPE, false ) ) {
		\WPSEO_Options::set( 'noindex-' . POST_TYPE, false );
	}

	flush_rewrite_rules( false );
	update_option( 'ik2_play_schema_version', SCHEMA_VERSION );
}
