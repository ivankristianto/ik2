<?php
/**
 * Render for ik2/play-archive: https://developer.wordpress.org/block-editor/reference-guides/block-api/block-metadata/#render
 *
 * @package IK2
 */

declare(strict_types=1);

use IK2\Plugin\PostTypes\Play;

defined( 'ABSPATH' ) || exit;

$ik2_games = defined( 'IK2\\Plugin\\PostTypes\\Play\\POST_TYPE' )
	? get_posts(
		[
			'post_type'              => Play\POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => 100,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'update_post_term_cache' => false,
		]
	)
	: [];
?>
<div <?php echo get_block_wrapper_attributes( [ 'class' => 'ik-play' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( empty( $ik2_games ) ) : ?>
		<p class="ik-lab-ledger__empty"><?php esc_html_e( 'Nothing here yet.', 'ik2' ); ?></p>
	<?php else : ?>
		<ul class="ik-play__tiles">
			<?php foreach ( $ik2_games as $ik2_game ) : ?>
				<li class="ik-play-tile">
					<?php
					echo get_the_post_thumbnail(
						$ik2_game,
						'large',
						[
							'class' => 'ik-play-tile__picture',
							'alt'   => '',
							'sizes' => '(min-width: 80em) 26rem, (min-width: 56.25em) 33vw, (min-width: 40em) 50vw, 100vw',
						]
					);
					?>
					<div class="ik-play-tile__text">
						<h2 class="ik-play-tile__name"><a href="<?php echo esc_url( (string) get_permalink( $ik2_game ) ); ?>"><?php echo esc_html( get_the_title( $ik2_game ) ); ?></a></h2>
						<?php if ( has_excerpt( $ik2_game ) ) : ?>
							<p class="ik-play-tile__blurb"><?php echo esc_html( get_the_excerpt( $ik2_game ) ); ?></p>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
