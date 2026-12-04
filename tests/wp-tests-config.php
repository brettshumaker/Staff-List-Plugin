<?php
/**
 * WordPress test configuration.
 *
 * Read by the WordPress test library (see WP_TESTS_CONFIG_FILE_PATH in tests/bootstrap.php).
 * Each value can be overridden with an environment variable; the defaults match the local
 * setup in tests/README.md.
 *
 * The test database is emptied on every run. Never point it at a database you care about.
 *
 * @package Simple_Staff_List
 */

$sslp_tests_install_dir = getenv( 'WP_TESTS_INSTALL_DIR' ) ? getenv( 'WP_TESTS_INSTALL_DIR' ) : dirname( __DIR__ ) . '/.wp-tests';

define( 'ABSPATH', rtrim( getenv( 'WP_CORE_DIR' ) ? getenv( 'WP_CORE_DIR' ) : $sslp_tests_install_dir . '/wordpress', '/' ) . '/' );

define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

define( 'DB_NAME', getenv( 'WP_TESTS_DB_NAME' ) ? getenv( 'WP_TESTS_DB_NAME' ) : 'wordpress_test' );
define( 'DB_USER', getenv( 'WP_TESTS_DB_USER' ) ? getenv( 'WP_TESTS_DB_USER' ) : 'wp_tests' );
define( 'DB_PASSWORD', false !== getenv( 'WP_TESTS_DB_PASS' ) ? getenv( 'WP_TESTS_DB_PASS' ) : 'wp_tests' );
define( 'DB_HOST', getenv( 'WP_TESTS_DB_HOST' ) ? getenv( 'WP_TESTS_DB_HOST' ) : '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'AUTH_KEY', 'sslp-tests' );
define( 'SECURE_AUTH_KEY', 'sslp-tests' );
define( 'LOGGED_IN_KEY', 'sslp-tests' );
define( 'NONCE_KEY', 'sslp-tests' );
define( 'AUTH_SALT', 'sslp-tests' );
define( 'SECURE_AUTH_SALT', 'sslp-tests' );
define( 'LOGGED_IN_SALT', 'sslp-tests' );
define( 'NONCE_SALT', 'sslp-tests' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );

// Run WordPress's installer with the same PHP that runs the tests.
define( 'WP_PHP_BINARY', PHP_BINARY );

define( 'WPLANG', '' );

unset( $sslp_tests_install_dir );
