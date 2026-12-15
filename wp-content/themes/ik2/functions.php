<?php
/**
 * IK2 theme bootstrap. Loads namespaced modules from inc/.
 *
 * @package IK2
 */

declare(strict_types=1);

namespace IK2\Theme;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inc/namespace.php';
require_once __DIR__ . '/inc/setup.php';
require_once __DIR__ . '/inc/assets.php';
require_once __DIR__ . '/inc/color-scheme.php';
require_once __DIR__ . '/inc/season-preview.php';
require_once __DIR__ . '/inc/patterns.php';
require_once __DIR__ . '/inc/blocks.php';
require_once __DIR__ . '/inc/block-styles.php';
require_once __DIR__ . '/inc/navigation.php';
require_once __DIR__ . '/inc/breadcrumbs.php';
require_once __DIR__ . '/inc/page-transitions.php';
require_once __DIR__ . '/inc/emoji.php';
require_once __DIR__ . '/inc/content-fixes.php';
require_once __DIR__ . '/inc/post-tags.php';
require_once __DIR__ . '/inc/class-span-walker.php';
require_once __DIR__ . '/inc/footnotes.php';
require_once __DIR__ . '/inc/heading-anchors.php';
require_once __DIR__ . '/inc/seo.php';
require_once __DIR__ . '/inc/reading-time.php';
require_once __DIR__ . '/inc/reading-progress.php';

bootstrap();
