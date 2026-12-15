<?php
/**
 * Front-end asset enqueues.
 *
 * The theme's CSS is split for delivery:
 *
 *  - `build/critical.css` is inlined into <head> on every page — the site
 *    chrome (reset, type, layout, header navigation, footer) that first paint
 *    always needs. Inlining removes a render-blocking request from the
 *    critical path, which is the dominant LCP cost on the home page.
 *  - Block styles ship with their blocks (`block.json` `style`) and load only
 *    when the block is on the page. Render-blocking WordPress *core* block
 *    sheets get the same critical-path treatment as the theme's own CSS: the
 *    header `wp-block-navigation` sheet is inlined everywhere, and the
 *    `wp-block-image` sheet is inlined on the front page (see
 *    optimise_core_block_style_delivery()).
 *  - Per-template section styles (`build/section-*.css`) are enqueued only on
 *    the templates that use them (see section_slugs_for_request()), and
 *    inlined on the front page, single posts, project pages and article archives.
 *  - The command palette (JS and CSS) is not enqueued at all: `build/index.js`
 *    is a tiny loader that `import()`s the palette chunk, stylesheet included,
 *    on first use.
 *  - The image lightbox follows the same pattern on single posts and project pages only:
 *    `build/lightbox-loader.js` marks enlargeable images and `import()`s the
 *    lightbox chunk when one is opened.
 *
 * @package IK2
 */

declare(strict_types=1);

namespace IK2\Theme\Assets;

defined( 'ABSPATH' ) || exit;

const HERO_PORTRAIT       = 'assets/images/ivan-portrait.webp';
const HERO_PORTRAIT_SMALL = 'assets/images/ivan-portrait-340.webp';
const HERO_PORTRAIT_SIZES = '(max-width: 640px) 218px, (max-width: 900px) 278px, 338px';
const ARTICLE_COLUMN_PX   = 960;
const ARTICLE_WIDE_PX     = 1200;

// Posts, project pages and lab entries share the article template styles, lightbox and image sizing.
const ARTICLE_POST_TYPES = [ 'post', 'project', 'lab' ];

/**
 * Responsive `srcset` for the home hero portrait: a 340px variant for 1x /
 * small viewports plus the 500px original for high-DPI. Shared by the preload
 * `<link>` and the render filter so the preloaded candidate always matches the
 * one the browser selects from the rendered `<img>`. The returned value is
 * unescaped; callers escape it for their output context (`esc_attr`).
 *
 * @return string
 */
function hero_portrait_srcset(): string {
	return sprintf(
		'%s 340w, %s 500w',
		get_theme_file_uri( HERO_PORTRAIT_SMALL ),
		get_theme_file_uri( HERO_PORTRAIT )
	);
}

/**
 * Register hooks owned by this module.
 */
function bootstrap(): void {
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_frontend_scripts' );
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_frontend_styles' );
	add_action( 'wp_head', __NAMESPACE__ . '\\preload_hero_portrait', 1 );
	add_action( 'wp_head', __NAMESPACE__ . '\\preload_article_featured_image', 1 );
	add_filter( 'style_loader_tag', __NAMESPACE__ . '\\optimise_core_block_style_delivery', 10, 3 );
	add_filter( 'get_site_icon_url', __NAMESPACE__ . '\\fallback_site_icon_url' );
	add_filter( 'wp_content_img_tag', __NAMESPACE__ . '\\prioritize_hero_portrait' );
	add_filter( 'wp_get_loading_optimization_attributes', __NAMESPACE__ . '\\defer_article_content_images', 10, 4 );
	add_filter( 'wp_calculate_image_sizes', __NAMESPACE__ . '\\cap_article_image_sizes', 10, 2 );
	add_filter( 'wp_get_attachment_image_attributes', __NAMESPACE__ . '\\size_article_featured_image', 10, 2 );
	add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\enqueue_block_editor_previews' );
}

/**
 * Enqueue the theme's front-end JS bundle.
 *
 * Dashicons (~62KB) is only loaded when the admin bar is showing. The theme's
 * own markup uses inline SVG and Lucide for iconography, so anonymous visitors
 * (nearly all traffic) never need the dashicons font sheet. Logged-in users
 * still get it for the admin bar's icons.
 */
function enqueue_frontend_scripts(): void {
	$build_dir = __DIR__ . '/../build';
	$build_uri = get_theme_file_uri( 'build' );

	if ( is_admin_bar_showing() ) {
		wp_enqueue_style( 'dashicons' );
	}

	if ( file_exists( $build_dir . '/index.js' ) ) {
		wp_enqueue_script(
			'ik2',
			$build_uri . '/index.js',
			[],
			(string) filemtime( $build_dir . '/index.js' ),
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
	}

	if ( is_singular( ARTICLE_POST_TYPES ) && file_exists( $build_dir . '/lightbox-loader.js' ) ) {
		wp_enqueue_script(
			'ik2-lightbox',
			$build_uri . '/lightbox-loader.js',
			[],
			(string) filemtime( $build_dir . '/lightbox-loader.js' ),
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
	}
}

/**
 * Inline the critical CSS and enqueue the per-template section styles.
 */
function enqueue_frontend_styles(): void {
	$build_dir = __DIR__ . '/../build';
	$build_uri = get_theme_file_uri( 'build' );

	// Critical CSS — inlined via a src-less handle so it prints in the normal
	// styles position (after core block styles) and keeps the cascade intact.
	$inline = read_build_css( $build_dir . '/critical.css' );

	// The front page, single posts, project pages and the article archives (where
	// search visitors land, usually on a cold cache) inline their section styles
	// alongside the critical CSS. That leaves them with no render-blocking theme
	// stylesheet at all, so first paint doesn't wait on a VeryHigh-priority CSS
	// request. Other templates keep their section styles as cacheable external files.
	$section_slugs   = section_slugs_for_request();
	$inline_sections = is_front_page() || is_singular( ARTICLE_POST_TYPES ) || $section_slugs === [ 'articles' ];

	if ( $inline_sections ) {
		foreach ( $section_slugs as $slug ) {
			$inline .= read_build_css( $build_dir . "/section-{$slug}.css" );
		}
	}

	if ( $inline !== '' ) {
		wp_register_style( 'ik2-critical', false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'ik2-critical' );
		wp_add_inline_style( 'ik2-critical', $inline );
	}

	// Per-template section styles (external, cacheable). Depend on the critical
	// handle so they layer on top of it in source order.
	if ( ! $inline_sections ) {
		foreach ( $section_slugs as $slug ) {
			$path = $build_dir . "/section-{$slug}.css";
			if ( ! file_exists( $path ) ) {
				continue;
			}
			wp_enqueue_style(
				"ik2-section-{$slug}",
				$build_uri . "/section-{$slug}.css",
				[ 'ik2-critical' ],
				(string) filemtime( $path )
			);
		}
	}
}

/**
 * Read a built CSS file for inlining. Returns an empty string when the file is
 * missing so callers can concatenate safely.
 *
 * @param string $path Absolute path to a built CSS file.
 * @return string
 */
function read_build_css( string $path ): string {
	if ( ! file_exists( $path ) ) {
		return '';
	}

	$css = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

	return is_string( $css ) ? $css : '';
}

/**
 * The section stylesheet slugs the current request needs.
 *
 * Section styles cover template/pattern compositions that aren't theme blocks
 * (theme blocks ship their own styles).
 *
 * @return array<int,string>
 */
function section_slugs_for_request(): array {
	if ( is_front_page() ) {
		return [ 'home' ];
	}

	if ( is_singular( ARTICLE_POST_TYPES ) ) {
		return [ 'single' ];
	}

	if ( is_page( 'about' ) ) {
		return [ 'about' ];
	}

	if ( is_page( 'contact' ) ) {
		return [ 'contact' ];
	}

	if ( is_page( 'resume' ) ) {
		return [ 'resume' ];
	}

	if ( is_page( 'speaking' ) ) {
		return [ 'speaking' ];
	}

	// The Articles page plus every post archive (category, tag, author, date,
	// search, blog index) renders the article-card grid.
	if ( is_page( 'articles' ) || is_home() || is_archive() || is_search() ) {
		return [ 'articles' ];
	}

	// page.html reuses the article layout. The resolved template is set before wp_enqueue_scripts runs.
	if ( is_page() && get_stylesheet() . '//page' === ( $GLOBALS['_wp_current_template_id'] ?? '' ) ) {
		return [ 'single' ];
	}

	return [];
}

/**
 * Preload the home hero portrait so the browser discovers the LCP image
 * immediately instead of after the render-blocking CSS. The `imagesrcset` /
 * `imagesizes` attributes mirror the responsive `<img>` emitted by
 * `prioritize_hero_portrait()`, so the browser preloads the exact candidate it
 * will render (the 340px variant on the frame's real display sizes, the 500px
 * original for high-DPI) rather than always fetching the full-size file. `href`
 * stays as the fallback for engines that ignore `imagesrcset`.
 */
function preload_hero_portrait(): void {
	if ( ! is_front_page() ) {
		return;
	}

	printf(
		'<link rel="preload" as="image" imagesrcset="%s" imagesizes="%s" href="%s" type="image/webp" fetchpriority="high">' . "\n",
		esc_attr( hero_portrait_srcset() ),
		esc_attr( HERO_PORTRAIT_SIZES ),
		esc_url( get_theme_file_uri( HERO_PORTRAIT ) )
	);
}

/**
 * Keep render-blocking WordPress core block stylesheets off the critical path:
 *
 *  - `wp-block-navigation` is header chrome, above the fold on every page, so
 *    its sheet is inlined into <head> — the browser applies it during first
 *    paint without a separate blocking request.
 *  - `wp-block-image` is inlined on the front page only, where the hero
 *    portrait is the LCP element and the sheet would otherwise be the last
 *    render-blocking request on that page.
 *
 * Both fall back to the original <link> tag if anything is missing, so a core
 * change to how these handles register can only cost the optimisation, never
 * the styles themselves.
 *
 * @param string $html   The <link> tag HTML.
 * @param string $handle Stylesheet handle.
 * @param string $href   Stylesheet URL.
 * @return string
 */
function optimise_core_block_style_delivery( string $html, string $handle, string $href ): string {
	// `wp-block-image` is only on the front page (the hero portrait frame),
	// where it is the one remaining render-blocking sheet. Inline it there so
	// the LCP page ships no blocking stylesheet at all; elsewhere the external
	// file stays cacheable.
	$inline = 'wp-block-navigation' === $handle
		|| ( 'wp-block-image' === $handle && is_front_page() );

	if ( $inline ) {
		$css = read_registered_style_css( $handle, $href );

		if ( $css !== '' ) {
			// Mirror the id the <link> would have carried ({handle}-css), which is
			// distinct from core's own {handle}-inline-css additional-styles block.
			return sprintf( "<style id='%s-css'>%s</style>\n", esc_attr( $handle ), $css );
		}
	}

	return $html;
}

/**
 * Read the on-disk CSS for a registered stylesheet handle so it can be inlined.
 *
 * Prefers the absolute `path` core records for block styles; falls back to
 * mapping the enqueued URL onto ABSPATH. Returns an empty string when neither
 * resolves to a readable file so callers keep the external <link>.
 *
 * @param string $handle Stylesheet handle.
 * @param string $href   Stylesheet URL as enqueued.
 * @return string
 */
function read_registered_style_css( string $handle, string $href ): string {
	$styles = wp_styles();
	$path   = $styles->get_data( $handle, 'path' );

	if ( ! is_string( $path ) || $path === '' ) {
		$url_path = (string) wp_parse_url( $href, PHP_URL_PATH );
		$path     = $url_path !== '' ? ABSPATH . ltrim( $url_path, '/' ) : '';
	}

	return read_build_css( $path );
}

/**
 * Mark the home hero portrait as the LCP image and make it responsive.
 *
 * The portrait is the largest above-the-fold element on the front page, so it
 * should be fetched eagerly at high priority instead of at default priority,
 * and it should not overload 1x / small viewports with the full-size file.
 * The frame renders at ~338px (desktop), 278px (≤900px) and 218px (≤640px), so
 * a 340px variant covers those at 1x while the 500px original serves high-DPI.
 * Explicit dimensions keep the layout stable. Doing this at render time (rather
 * than baking attributes into the image block markup) keeps the block valid in
 * the editor and applies to the stored page content without a re-save. Runs on
 * the last filter in `wp_filter_content_tags()`, so it overrides any
 * `loading="lazy"` core assigned to the tag.
 *
 * @param string $image The full `<img>` tag HTML.
 * @return string
 */
function prioritize_hero_portrait( string $image ): string {
	if ( ! is_front_page() || ! str_contains( $image, 'ivan-portrait' ) ) {
		return $image;
	}

	// Drop anything core may have added so our attributes are deterministic.
	$image = preg_replace( '/\s(?:loading|fetchpriority|width|height|srcset|sizes)="[^"]*"/', '', $image );

	$attrs = sprintf(
		'fetchpriority="high" loading="eager" width="500" height="479" srcset="%s" sizes="%s" ',
		esc_attr( hero_portrait_srcset() ),
		esc_attr( HERO_PORTRAIT_SIZES )
	);

	return str_replace( '<img ', '<img ' . $attrs, $image );
}

/**
 * Lazy-load images inside single-post content and drop their fetch priority.
 *
 * Article pages paint a paragraph as their largest element, so core's eager
 * first images only compete with it. The featured image keeps core's handling.
 *
 * @param array<string, string>|false $loading_attrs Loading optimization attributes.
 * @param string                      $tag_name      HTML tag name.
 * @param array<string, mixed>        $attr          Tag attributes.
 * @param string                      $context       Context the image is rendered in.
 * @return array<string, string>|false
 */
function defer_article_content_images( $loading_attrs, string $tag_name, array $attr, string $context ) {
	if ( 'img' !== $tag_name || 'the_content' !== $context || ! is_singular( ARTICLE_POST_TYPES ) || ! is_array( $loading_attrs ) ) {
		return $loading_attrs;
	}

	unset( $loading_attrs['fetchpriority'] );
	$loading_attrs['loading'] = 'lazy';

	return $loading_attrs;
}

/**
 * Cap `sizes` on single posts at the 960px article column for images wider than it.
 *
 * @param string|false      $sizes Value core computed for the `sizes` attribute.
 * @param array<int>|string $size  Requested size: a [width, height] pair or a size name.
 * @return string|false
 */
function cap_article_image_sizes( $sizes, $size ) {
	if ( ! is_singular( ARTICLE_POST_TYPES ) || ! is_array( $size ) || (int) ( $size[0] ?? 0 ) <= ARTICLE_COLUMN_PX ) {
		return $sizes;
	}

	return sprintf( '(max-width: %1$dpx) 100vw, %1$dpx', ARTICLE_COLUMN_PX );
}

/**
 * Size the single-post featured image for its 1200px wide alignment.
 *
 * @param array<string, string> $attr       Attributes for the image markup.
 * @param \WP_Post              $attachment Image attachment post.
 * @return array<string, string>
 */
function size_article_featured_image( array $attr, \WP_Post $attachment ): array {
	if ( ! is_singular( ARTICLE_POST_TYPES ) || get_post_thumbnail_id() !== $attachment->ID || empty( $attr['sizes'] ) ) {
		return $attr;
	}

	$attr['sizes'] = article_featured_image_sizes();

	return $attr;
}

/**
 * `sizes` for the featured image, shared by the `<img>` and its preload.
 */
function article_featured_image_sizes(): string {
	// Below full width the image is the viewport less the root padding,
	// clamp(1.5rem, 5vw, 2rem) a side. 3rem is the smallest total, so the pick is never too small.
	return sprintf( '(max-width: %1$dpx) calc(100vw - 3rem), %2$dpx', ARTICLE_WIDE_PX + 64, ARTICLE_WIDE_PX );
}

/**
 * Preload the single-post featured image, the article's LCP element.
 *
 * The `<img>` sits after ~100KB of inlined CSS, so the preload scanner finds it
 * late on slow connections. Mirrors the `large` size single.html renders.
 */
function preload_article_featured_image(): void {
	if ( ! is_singular( ARTICLE_POST_TYPES ) || ! has_post_thumbnail() ) {
		return;
	}

	$id  = (int) get_post_thumbnail_id();
	$src = wp_get_attachment_image_src( $id, 'large' );

	if ( ! $src ) {
		return;
	}

	$srcset = wp_get_attachment_image_srcset( $id, 'large' );

	if ( $srcset ) {
		printf(
			'<link rel="preload" as="image" imagesrcset="%s" imagesizes="%s" href="%s" fetchpriority="high">' . "\n",
			esc_attr( $srcset ),
			esc_attr( article_featured_image_sizes() ),
			esc_url( $src[0] )
		);
		return;
	}

	printf( '<link rel="preload" as="image" href="%s" fetchpriority="high">' . "\n", esc_url( $src[0] ) );
}

/**
 * Theme-bundled favicon. Wired as the WP "Site Icon" so it drives
 * `<link rel=icon>`, `<link rel=apple-touch-icon>`, and the admin
 * chrome. An uploaded Site Icon (Settings → General) still wins.
 *
 * @param string $url Site icon URL resolved by core.
 */
function fallback_site_icon_url( string $url ): string {
	return $url === '' ? get_theme_file_uri( 'assets/favicon/favicon.svg' ) : $url;
}

/**
 * Enqueue the shared editor previews script so server-rendered theme blocks
 * have a `ServerSideRender`-backed edit component in the site editor.
 */
function enqueue_block_editor_previews(): void {
	$script_path = __DIR__ . '/../assets/js/block-editor-previews.js';
	$asset_path  = __DIR__ . '/../assets/js/block-editor-previews.asset.php';

	if ( ! file_exists( $script_path ) ) {
		return;
	}

	$asset = file_exists( $asset_path )
		? require $asset_path
		: [
			'dependencies' => [],
			'version'      => (string) filemtime( $script_path ),
		];

	wp_enqueue_script(
		'ik2-block-editor-previews',
		get_theme_file_uri( 'assets/js/block-editor-previews.js' ),
		$asset['dependencies'] ?? [],
		$asset['version'] ?? (string) filemtime( $script_path ),
		true
	);
}
