<?php
/**
 * WordPress integration test configuration for local wp-env.
 *
 * @package BeAPI\RevisionRotation
 */

$database_defaults = array(
	'DB_NAME'     => 'wordpress',
	'DB_USER'     => 'root',
	'DB_PASSWORD' => 'password',
	'DB_HOST'     => 'mysql',
);

foreach ( $database_defaults as $constant => $default ) {
	$value = getenv( 'WORDPRESS_' . $constant );
	define( $constant, false !== $value && '' !== $value ? $value : $default );
}

define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Revision Rotation tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'ABSPATH', '/var/www/html/' );
