<?php
/**
 * Server render for ik2/lab-tool: the current lab entry's tool in a sandboxed, cross-origin iframe.
 *
 * The tool renders untrusted input, so it stays on the lab origin and gets no top navigation.
 * Links inside it open new tabs (allow-popups), which must not inherit the sandbox.
 *
 * @package IK2\Plugin
 * @var array<string,mixed> $attributes
 * @var string              $content
 * @var WP_Block            $block
 */

declare(strict_types=1);

use IK2\Plugin\PostTypes\Lab;
use IK2\Plugin\PostTypes\Play;

defined( 'ABSPATH' ) || exit;

$ik2_lab_id = (int) ( $block->context['postId'] ?? get_the_ID() );

$ik2_type = (string) get_post_type( $ik2_lab_id );

if ( $ik2_lab_id <= 0 || ! isset( Lab\FRAME_ORIGINS[ $ik2_type ] ) ) {
	return;
}

$ik2_tool = Lab\get_tool_data( $ik2_lab_id );

if ( '' === $ik2_tool['url'] ) {
	return;
}

wp_enqueue_script( Lab\VIEW_HANDLE );

$ik2_is_game = Play\POST_TYPE === $ik2_type;
$ik2_attrs   = [
	'class'           => 'ik-lab-tool',
	'data-lab-origin' => Lab\frame_origin( $ik2_type ),
	'style'           => sprintf( '--ik-lab-tool-height:%dpx;--ik-lab-tool-height-narrow:%dpx', $ik2_tool['min_height'], $ik2_tool['narrow_height'] ),
];

if ( $ik2_is_game ) {
	$ik2_attrs['data-resize-message'] = 'ik2-play:resize';
}

$ik2_wrapper = get_block_wrapper_attributes( $ik2_attrs );

$ik2_frame_title = $ik2_is_game
	/* translators: %s: game title. */
	? sprintf( __( '%s, playable game', 'ik2' ), get_the_title( $ik2_lab_id ) )
	/* translators: %s: lab entry title. */
	: sprintf( __( '%s, interactive tool', 'ik2' ), get_the_title( $ik2_lab_id ) );
?>
<div <?php echo $ik2_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by get_block_wrapper_attributes(). ?>>
	<div class="ik-lab-tool__sheet">
		<div class="ik-lab-tool__bar">
			<span class="ik-lab-tool__address"><?php echo esc_html( Lab\Rules\display_address( $ik2_tool['url'] ) ); ?></span>
			<?php if ( ! $ik2_is_game ) : ?>
			<span class="ik-lab-tool__status"><?php esc_html_e( 'loading', 'ik2' ); ?></span>
			<?php endif; ?>
			<span class="ik-lab-tool__links">
				<?php if ( '' !== $ik2_tool['source'] ) : ?>
					<a href="<?php echo esc_url( $ik2_tool['source'] ); ?>" rel="noopener"><?php esc_html_e( 'source', 'ik2' ); ?> <span aria-hidden="true">&nearr;</span></a>
				<?php endif; ?>
				<a href="<?php echo esc_url( $ik2_tool['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'new tab', 'ik2' ); ?> <span aria-hidden="true">&nearr;</span></a>
			</span>
		</div>
		<iframe
			class="ik-lab-tool__frame"
			src="<?php echo esc_url( $ik2_tool['url'] ); ?>"
			title="<?php echo esc_attr( $ik2_frame_title ); ?>"
			loading="lazy"
			sandbox="allow-scripts allow-forms allow-same-origin allow-downloads allow-popups allow-popups-to-escape-sandbox"
			allow="clipboard-write"
			referrerpolicy="strict-origin-when-cross-origin"></iframe>
		<?php if ( ! $ik2_is_game ) : ?>
		<p class="ik-lab-tool__note"><?php esc_html_e( 'The tool did not load. Try it in a new tab, or read on: the write-up below does not need it.', 'ik2' ); ?></p>
		<?php endif; ?>
	</div>
</div>
