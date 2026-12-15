<?php
/**
 * Tests for which posts get the reading progress line.
 *
 * @package IK2\Tests
 */

declare(strict_types=1);

namespace IK2\Tests;

use PHPUnit\Framework\TestCase;

use function IK2\Theme\ReadingProgress\is_eligible;

final class ReadingProgressTest extends TestCase {

	public function test_long_public_post_is_eligible(): void {
		self::assertTrue( is_eligible( 'post', 'publish', false, 12 ) );
	}

	public function test_cutoff_is_five_minutes_inclusive(): void {
		self::assertFalse( is_eligible( 'post', 'publish', false, 4 ) );
		self::assertTrue( is_eligible( 'post', 'publish', false, 5 ) );
	}

	public function test_missing_estimate_is_not_eligible(): void {
		self::assertFalse( is_eligible( 'post', 'publish', false, 0 ) );
	}

	public function test_other_post_types_are_not_eligible(): void {
		self::assertFalse( is_eligible( 'page', 'publish', false, 12 ) );
		self::assertFalse( is_eligible( 'project', 'publish', false, 12 ) );
	}

	public function test_non_public_posts_are_not_eligible(): void {
		self::assertFalse( is_eligible( 'post', 'draft', false, 12 ) );
		self::assertFalse( is_eligible( 'post', 'private', false, 12 ) );
		self::assertFalse( is_eligible( 'post', 'publish', true, 12 ) );
	}
}
