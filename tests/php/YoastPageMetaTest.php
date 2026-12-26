<?php

declare(strict_types=1);

namespace IK2\Plugin\YoastPageMeta {
	function register_post_meta( string $post_type, string $key, array $args ): void {
		\IK2\Tests\YoastPageMetaTest::$registered[ $post_type ][ $key ] = $args;
	}

	function current_user_can( string $capability, int $object_id ): bool {
		return 'edit_post' === $capability && \IK2\Tests\YoastPageMetaTest::EDITABLE_ID === $object_id;
	}
}

namespace {
	if ( ! class_exists( 'WPSEO_Meta' ) ) {
		class WPSEO_Meta {}
	}
}

namespace IK2\Tests {

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;

	use function IK2\Plugin\YoastPageMeta\register_meta_fields;

	final class YoastPageMetaTest extends TestCase {

		public const EDITABLE_ID = 7;

		/** @var array<string, array<string, array<string, mixed>>> */
		public static array $registered = [];

		public static function setUpBeforeClass(): void {
			self::$registered = [];
			register_meta_fields();
		}

		/**
		 * @return array<string, array{string}>
		 */
		public static function post_types(): array {
			return [
				'pages' => [ 'page' ],
				'games' => [ 'play' ],
			];
		}

		public function test_games_get_the_seo_fields_and_only_pages_get_the_social_image(): void {
			$seo = [ '_yoast_wpseo_focuskw', '_yoast_wpseo_title', '_yoast_wpseo_metadesc' ];

			self::assertSame( [ 'page', 'play' ], array_keys( self::$registered ) );
			self::assertSame( $seo, array_keys( self::$registered['play'] ) );
			self::assertSame(
				[ ...$seo, '_yoast_wpseo_opengraph-image', '_yoast_wpseo_opengraph-image-id' ],
				array_keys( self::$registered['page'] )
			);
		}

		#[DataProvider( 'post_types' )]
		public function test_the_seo_fields_are_in_rest_for_users_who_can_edit_the_entry( string $post_type ): void {
			foreach ( [ '_yoast_wpseo_focuskw', '_yoast_wpseo_title', '_yoast_wpseo_metadesc' ] as $key ) {
				$args = self::$registered[ $post_type ][ $key ];

				self::assertTrue( $args['show_in_rest'] );
				self::assertTrue( $args['auth_callback']( false, $key, self::EDITABLE_ID ) );
				self::assertFalse( $args['auth_callback']( true, $key, self::EDITABLE_ID + 1 ) );
			}
		}
	}
}
