<?php
/**
 * PHPUnit bootstrap file.
 *
 * @package BeAPI\RevisionRotation
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! $_tests_dir ) {
	$_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
}

if ( ! $_tests_dir || ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	echo 'Could not find the WordPress test library. Run the tests through wp-env: npm run test:php' . PHP_EOL;
	exit( 1 );
}

if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
	define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );
}

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__ ) . '/revision-rotation.php';
	}
);

require $_tests_dir . '/includes/bootstrap.php';
