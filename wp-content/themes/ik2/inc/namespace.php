<?php
/**
 * Theme bootstrap orchestrator. Delegates to each module's bootstrap().
 *
 * @package IK2
 */

declare(strict_types=1);

namespace IK2\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Boot every theme module by delegating to its own bootstrap().
 */
function bootstrap(): void {
	Setup\bootstrap();
	Assets\bootstrap();
	ColorScheme\bootstrap();
	SeasonPreview\bootstrap();
	Patterns\bootstrap();
	Blocks\bootstrap();
	BlockStyles\bootstrap();
	Navigation\bootstrap();
	Breadcrumbs\bootstrap();
	PageTransitions\bootstrap();
	Emoji\bootstrap();
	ContentFixes\bootstrap();
	PostTags\bootstrap();
	Footnotes\bootstrap();
	HeadingAnchors\bootstrap();
	Seo\bootstrap();
	ReadingTime\bootstrap();
	ReadingProgress\bootstrap();
}
