<?php
/**
 * Light and dark on the front end: the color-scheme meta and the theme switch's head script.
 *
 * @package IK2
 */

declare(strict_types=1);

namespace IK2\Theme\ColorScheme;

defined( 'ABSPATH' ) || exit;

/**
 * Register hooks owned by this module.
 */
function bootstrap(): void {
	add_action( 'wp_head', __NAMESPACE__ . '\\print_head', 1 );
}

/**
 * Declare both schemes and restore a pinned theme before first paint.
 */
function print_head(): void {
	// Tells the browser the page draws its own dark theme, so it paints a dark
	// canvas from the first frame and Safari's adaptive dark mode leaves it alone.
	echo '<meta name="color-scheme" content="light dark">' . "\n";

	$script = file_get_contents( get_theme_file_path( 'assets/js/theme-switch.js' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( is_string( $script ) && $script !== '' ) {
		// Printed through core so the CSP module's wp_inline_script_attributes filter adds the nonce.
		wp_print_inline_script_tag( $script, [ 'id' => 'ik2-theme-switch' ] );
	}
}
