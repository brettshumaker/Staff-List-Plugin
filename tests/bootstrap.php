<?php
/**
 * PHPUnit bootstrap: loads WordPress's test library with Simple Staff List active.
 *
 * @package Simple_Staff_List
 */

$sslp_root = dirname( __DIR__ );

if ( ! file_exists( $sslp_root . '/vendor/autoload.php' ) ) {
	echo 'Run `composer install` first.' . PHP_EOL;
	exit( 1 );
}
require_once $sslp_root . '/vendor/autoload.php';

$sslp_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $sslp_tests_dir ) {
	$sslp_install_dir = getenv( 'WP_TESTS_INSTALL_DIR' ) ? getenv( 'WP_TESTS_INSTALL_DIR' ) : $sslp_root . '/.wp-tests';
	$sslp_tests_dir   = $sslp_install_dir . '/wordpress-tests-lib';
}

if ( ! file_exists( $sslp_tests_dir . '/includes/functions.php' ) ) {
	echo "The WordPress test library isn't in $sslp_tests_dir. Run `composer test:install` first." . PHP_EOL;
	exit( 1 );
}

define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );

// Root of the plugin as it's deployed.
define( 'SSLP_TESTS_PLUGIN_DIR', $sslp_root . '/trunk' );
define( 'SSLP_TESTS_DIR', __DIR__ );

require_once $sslp_tests_dir . '/includes/functions.php';

// Load the plugin the way WordPress does for an active plugin.
tests_add_filter(
	'muplugins_loaded',
	function () {
		require SSLP_TESTS_PLUGIN_DIR . '/simple-staff-list.php';
	}
);

require $sslp_tests_dir . '/includes/bootstrap.php';

// A real site has run the activation hook, which stores the default template, tags and CSS.
// Activation runs once here, outside any test's transaction, so every test starts from a
// freshly activated plugin.
activate_simple_staff_list();

require_once __DIR__ . '/phpunit/includes/class-sslp-unit-test-case.php';

unset( $sslp_root, $sslp_tests_dir, $sslp_install_dir );
