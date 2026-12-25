<?php
/**
 * Plugin bootstrap orchestrator. Delegates to each module's bootstrap() and
 * wires the activation/deactivation lifecycle hooks.
 *
 * @package IK2\Plugin
 */

declare(strict_types=1);

namespace IK2\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Boot every plugin module and register lifecycle hooks.
 */
function bootstrap(): void {
	Setup\bootstrap();
	Assets\bootstrap();
	Blocks\bootstrap();
	CloudflarePurge\bootstrap();
	CodeHighlight\bootstrap();
	DeferredAnalytics\bootstrap();
	LegacyRedirects\bootstrap();
	LlmsTxt\bootstrap();
	YoastPageMeta\bootstrap();
	CLI\bootstrap();
	Corpus\bootstrap();
	PostTypes\Project\bootstrap();
	PostTypes\Lab\bootstrap();
	PostTypes\Play\bootstrap();
	PostTypes\TalkMeta\bootstrap();
	Activity\bootstrap();
	Csp\bootstrap();
	Email\bootstrap();

	register_activation_hook( PLUGIN_FILE, __NAMESPACE__ . '\\on_activate' );
	register_deactivation_hook( PLUGIN_FILE, __NAMESPACE__ . '\\on_deactivate' );
}

/**
 * Activation hook: register CPTs and flush rewrite rules.
 */
function on_activate(): void {
	PostTypes\Project\register();
	PostTypes\Lab\register();
	PostTypes\Play\register();
	flush_rewrite_rules();
}

/**
 * Deactivation hook: flush rewrite rules to remove plugin-owned routes.
 */
function on_deactivate(): void {
	Activity\unschedule_refresh();
	flush_rewrite_rules();
}
