<?php
/**
 * Lab post type, and the frame it shares with play: https://developer.wordpress.org/reference/functions/register_post_type/
 *
 * @package IK2\Plugin
 */

declare(strict_types=1);

namespace IK2\Plugin\PostTypes\Lab;

use IK2\Plugin\PostTypes\Play;

use function IK2\Plugin\CodeHighlight\register_built_script;

defined( 'ABSPATH' ) || exit;

const POST_TYPE = 'lab';

const TOOL_URL_META      = 'lab_tool_url';
const SOURCE_URL_META    = 'lab_source_url';
const MIN_HEIGHT_META    = 'lab_min_height';
const NARROW_HEIGHT_META = 'lab_min_height_narrow';
const SPECIMEN_META      = 'lab_specimen';

const VIEW_HANDLE = 'ik2-lab-tool';

const FRAME_ORIGINS = [
	POST_TYPE      => [
		'setting' => 'IK2_LAB_ORIGIN',
		'default' => Rules\DEFAULT_ORIGIN,
	],
	Play\POST_TYPE => [
		'setting' => 'IK2_PLAY_ORIGIN',
		'default' => Rules\PLAY_ORIGIN,
	],
];

/**
 * Hook the lab and the shared frame: https://developer.wordpress.org/reference/functions/add_action/
 */
function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\\register' );
	add_action( 'init', __NAMESPACE__ . '\\register_meta_fields' );
	add_action( 'init', __NAMESPACE__ . '\\register_view_script' );
	bootstrap_links();
}

/**
 * Register the `lab` post type, public at /lab/<slug>/.
 */
function register(): void {
	register_post_type(
		POST_TYPE,
		[
			'labels'              => [
				'name'                  => _x( 'Lab', 'post type general name', 'ik2' ),
				'singular_name'         => _x( 'Lab entry', 'post type singular name', 'ik2' ),
				'menu_name'             => _x( 'Lab', 'admin menu', 'ik2' ),
				'name_admin_bar'        => _x( 'Lab entry', 'add new on admin bar', 'ik2' ),
				'add_new'               => __( 'Add New', 'ik2' ),
				'add_new_item'          => __( 'Add New Lab Entry', 'ik2' ),
				'new_item'              => __( 'New Lab Entry', 'ik2' ),
				'edit_item'             => __( 'Edit Lab Entry', 'ik2' ),
				'view_item'             => __( 'View Lab Entry', 'ik2' ),
				'view_items'            => __( 'View Lab', 'ik2' ),
				'all_items'             => __( 'All Lab Entries', 'ik2' ),
				'search_items'          => __( 'Search Lab', 'ik2' ),
				'not_found'             => __( 'No lab entries found.', 'ik2' ),
				'not_found_in_trash'    => __( 'No lab entries found in Trash.', 'ik2' ),
				'archives'              => __( 'Lab Archives', 'ik2' ),
				'filter_items_list'     => __( 'Filter lab entries list', 'ik2' ),
				'items_list_navigation' => __( 'Lab entries list navigation', 'ik2' ),
				'items_list'            => __( 'Lab entries list', 'ik2' ),
			],
			'public'              => true,
			'publicly_queryable'  => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_rest'        => true,
			'menu_position'       => 21,
			'menu_icon'           => 'dashicons-hammer',
			// The index is the `lab` page (page-lab.html), the same arrangement as /projects/.
			'has_archive'         => false,
			'rewrite'             => [
				'slug'       => 'lab',
				'with_front' => false,
			],
			'capability_type'     => 'post',
			'hierarchical'        => false,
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
 * Frame meta for lab and play entries, and the lab's specimen: https://developer.wordpress.org/reference/functions/register_post_meta/
 */
function register_meta_fields(): void {
	foreach ( array_keys( FRAME_ORIGINS ) as $post_type ) {
		foreach ( [ TOOL_URL_META, SOURCE_URL_META ] as $key ) {
			register_post_meta(
				$post_type,
				$key,
				[
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => 'esc_url_raw',
					'auth_callback'     => __NAMESPACE__ . '\\can_edit_posts',
				]
			);
		}

		foreach ( [ MIN_HEIGHT_META, NARROW_HEIGHT_META ] as $key ) {
			register_post_meta(
				$post_type,
				$key,
				[
					'type'              => 'integer',
					'single'            => true,
					'default'           => 0,
					'show_in_rest'      => true,
					'sanitize_callback' => 'absint',
					'auth_callback'     => __NAMESPACE__ . '\\can_edit_posts',
				]
			);
		}
	}

	register_post_meta(
		POST_TYPE,
		SPECIMEN_META,
		[
			'type'              => 'string',
			'single'            => true,
			'default'           => '',
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_textarea_field',
			'auth_callback'     => __NAMESPACE__ . '\\can_edit_posts',
		]
	);
}

/**
 * Resize listener for lab and play frames, enqueued by the block: https://developer.wordpress.org/reference/functions/wp_register_script/
 */
function register_view_script(): void {
	register_built_script( VIEW_HANDLE, 'lab-tool', [ 'strategy' => 'defer' ] );
}

/**
 * Auth callback for lab and play meta: https://developer.wordpress.org/reference/functions/register_post_meta/
 */
function can_edit_posts(): bool {
	return current_user_can( 'edit_posts' );
}

/**
 * The one origin a section frames: https://developer.mozilla.org/en-US/docs/Glossary/Origin
 *
 * @param string $post_type Lab or play; anything else gets the lab origin.
 */
function frame_origin( string $post_type ): string {
	[ 'setting' => $setting, 'default' => $default ] = FRAME_ORIGINS[ $post_type ] ?? FRAME_ORIGINS[ POST_TYPE ];

	if ( defined( $setting ) && is_string( constant( $setting ) ) ) {
		return constant( $setting );
	}

	$from_env = getenv( $setting );

	return is_string( $from_env ) && '' !== $from_env ? $from_env : $default;
}

/**
 * An entry's frame; `url` is empty off the section's own origin: https://developer.mozilla.org/en-US/docs/Glossary/Origin
 *
 * @param int $lab_id Lab entry or game id.
 * @return array{url:string, source:string, min_height:int, narrow_height:int}
 */
function get_tool_data( int $lab_id ): array {
	$url    = (string) get_post_meta( $lab_id, TOOL_URL_META, true );
	$height = Rules\clamp_height( (int) get_post_meta( $lab_id, MIN_HEIGHT_META, true ) );
	$narrow = (int) get_post_meta( $lab_id, NARROW_HEIGHT_META, true );

	return [
		'url'           => Rules\is_lab_url( $url, frame_origin( (string) get_post_type( $lab_id ) ) ) ? $url : '',
		'source'        => (string) get_post_meta( $lab_id, SOURCE_URL_META, true ),
		'min_height'    => $height,
		'narrow_height' => $narrow > 0 ? Rules\clamp_height( $narrow ) : $height,
	];
}

/**
 * Lines of sample output for the entry's row on the lab index.
 *
 * @param int $lab_id Lab entry id.
 * @return list<string>
 */
function get_specimen( int $lab_id ): array {
	return Rules\specimen_lines( (string) get_post_meta( $lab_id, SPECIMEN_META, true ) );
}
