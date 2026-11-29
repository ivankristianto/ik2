<?php
/**
 * Light and dark on the front end: the color-scheme meta.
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
 * Declare both schemes.
 */
function print_head(): void {
	// Tells the browser the page draws its own dark theme, so it paints a dark
	// canvas from the first frame and Safari's adaptive dark mode leaves it alone.
	echo '<meta name="color-scheme" content="light dark">' . "\n";
}
