<?php
/**
 * PHPUnit bootstrap: pure modules only, no WordPress.
 *
 * @package IK2\Tests
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/plugins/ik2/inc/corpus/text.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/plugins/ik2/inc/corpus/batch.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/plugins/ik2/inc/activity/rules.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/plugins/ik2/inc/csp/rules.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/plugins/ik2/inc/email/rules.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/plugins/ik2/inc/post-types/lab-rules.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/plugins/ik2/inc/post-types/play.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/plugins/ik2/inc/yoast-page-meta.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/themes/ik2/inc/heading-anchors.php';
require_once dirname( __DIR__, 2 ) . '/wp-content/themes/ik2/inc/reading-progress.php';
