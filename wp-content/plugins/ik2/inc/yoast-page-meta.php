<?php
/**
 * Yoast's SEO fields over REST: https://developer.wordpress.org/reference/functions/register_post_meta/
 *
 * @package IK2\Plugin
 */

declare(strict_types=1);

namespace IK2\Plugin\YoastPageMeta;

use IK2\Plugin\PostTypes\Play;

defined( 'ABSPATH' ) || exit;

const SEO_KEYS = [
	'_yoast_wpseo_focuskw',
	'_yoast_wpseo_title',
	'_yoast_wpseo_metadesc',
];

const SOCIAL_IMAGE_KEYS = [
	'_yoast_wpseo_opengraph-image',
	'_yoast_wpseo_opengraph-image-id',
];

const KEYS_BY_POST_TYPE = [
	'page'         => [ ...SEO_KEYS, ...SOCIAL_IMAGE_KEYS ],
	Play\POST_TYPE => SEO_KEYS,
];

/**
 * Register hooks owned by this module.
 */
function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\\register_meta_fields', 20 );
}

/**
 * Register the keys per post type: https://developer.wordpress.org/reference/functions/register_post_meta/
 */
function register_meta_fields(): void {
	if ( ! class_exists( \WPSEO_Meta::class ) ) {
		return;
	}

	foreach ( KEYS_BY_POST_TYPE as $post_type => $keys ) {
		foreach ( $keys as $key ) {
			register_post_meta(
				$post_type,
				$key,
				[
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => [ \WPSEO_Meta::class, 'sanitize_post_meta' ],
					'auth_callback'     => __NAMESPACE__ . '\\can_edit_entry',
				]
			);
		}
	}
}

/**
 * Needs edit_post: https://developer.wordpress.org/reference/hooks/auth_object_type_meta_meta_key_for_object_subtype/
 *
 * @param bool   $allowed   Unused.
 * @param string $meta_key  Unused.
 * @param int    $object_id Entry ID.
 */
function can_edit_entry( $allowed, $meta_key, $object_id ): bool {
	return current_user_can( 'edit_post', (int) $object_id );
}
