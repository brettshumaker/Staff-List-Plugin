<?php
/**
 * The plugin loads, and hooks everything where it should.
 *
 * The hook list is part of the back-compat contract: themes and plugins remove or re-prioritize
 * these callbacks, so a refactor (such as dropping the loader class) must keep them the same.
 *
 * @package Simple_Staff_List
 */

/**
 * Plugin bootstrap tests.
 *
 * @group bootstrap
 */
class SSLP_Test_Plugin_Loaded extends SSLP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertSame( trailingslashit( SSLP_TESTS_PLUGIN_DIR ), STAFFLIST_PATH );
		$this->assertTrue( defined( 'STAFFLIST_URI' ) );
	}

	public function test_post_type_is_registered() {
		$this->assertTrue( post_type_exists( 'staff-member' ) );
	}

	public function test_group_taxonomy_is_registered_for_staff_members() {
		$this->assertTrue( taxonomy_exists( 'staff-member-group' ) );
		$this->assertContains( 'staff-member', get_taxonomy( 'staff-member-group' )->object_type );
	}

	public function test_shortcode_is_registered() {
		$this->assertTrue( shortcode_exists( 'simple-staff-list' ) );
	}

	public function test_activation_stored_the_default_template() {
		$this->assertStringContainsString( '[staff_loop]', get_option( '_staff_listing_default_html' ) );
		$this->assertSame( get_option( '_staff_listing_default_html' ), get_option( '_staff_listing_custom_html' ) );
	}

	public function test_plugin_name_and_version() {
		$plugin = new SimpleStaffList\Plugin();

		$this->assertSame( 'simple-staff-list', $plugin->get_plugin_name() );
		$this->assertSame( $this->plugin_version(), $plugin->get_version() );
	}

	public function test_version_matches_the_plugin_header_and_readme() {
		$header = get_file_data( SSLP_TESTS_PLUGIN_DIR . '/simple-staff-list.php', array( 'Version' => 'Version' ) );
		$readme = get_file_data( SSLP_TESTS_PLUGIN_DIR . '/README.txt', array( 'Stable' => 'Stable tag' ) );
		$plugin = new SimpleStaffList\Plugin();

		$this->assertSame( $header['Version'], $plugin->get_version(), 'SimpleStaffList\Plugin::$version' );
		$this->assertSame( $header['Version'], $readme['Stable'], 'README.txt Stable tag' );
	}

	public function test_minimum_versions_match_the_plugin_header_and_readme() {
		$fields = array(
			'php' => 'Requires PHP',
			'wp'  => 'Requires at least',
		);
		$header = get_file_data( SSLP_TESTS_PLUGIN_DIR . '/simple-staff-list.php', $fields );
		$readme = get_file_data( SSLP_TESTS_PLUGIN_DIR . '/README.txt', $fields );

		$this->assertSame( '7.4', $readme['php'], 'README.txt Requires PHP' );
		$this->assertSame( '6.5', $readme['wp'], 'README.txt Requires at least' );
		$this->assertSame( $readme, $header, 'Plugin header minimums match README.txt' );
	}

	public function test_php_compatibility_check_uses_the_minimum_php_version() {
		$readme  = get_file_data( SSLP_TESTS_PLUGIN_DIR . '/README.txt', array( 'php' => 'Requires PHP' ) );
		$ruleset = file_get_contents( dirname( SSLP_TESTS_PLUGIN_DIR ) . '/phpcs-compat.xml.dist' );

		$this->assertStringContainsString( '<config name="testVersion" value="' . $readme['php'] . '-"/>', $ruleset );
	}

	/**
	 * PHPCompatibility 9.x stops at PHP 7.4, so the compatibility job also runs `php -l` on the minimum PHP.
	 */
	public function test_ci_compatibility_job_lints_on_the_minimum_php_version() {
		$readme   = get_file_data( SSLP_TESTS_PLUGIN_DIR . '/README.txt', array( 'php' => 'Requires PHP' ) );
		$workflow = file_get_contents( dirname( SSLP_TESTS_PLUGIN_DIR ) . '/.github/workflows/tests.yml' );

		$this->assertSame( 1, preg_match( '/^  php-compatibility:\n(.*?)(?=^  \S)/ms', $workflow, $job ), 'php-compatibility job' );
		$this->assertStringContainsString( "php-version: '" . $readme['php'] . "'", $job[1] );
		$this->assertStringContainsString( "find trunk -name '*.php' -print0 | xargs -0 -n1 php -l", $job[1] );
	}

	public function test_phpstan_uses_the_minimum_php_version() {
		$readme = get_file_data( SSLP_TESTS_PLUGIN_DIR . '/README.txt', array( 'php' => 'Requires PHP' ) );
		$config = file_get_contents( dirname( SSLP_TESTS_PLUGIN_DIR ) . '/phpstan.neon.dist' );
		list( $major, $minor ) = explode( '.', $readme['php'] );

		$this->assertMatchesRegularExpression( '/^\s*phpVersion: ' . ( $major * 10000 + $minor * 100 ) . '$/m', $config );
	}

	public function test_ci_tests_the_oldest_supported_wordpress_on_the_oldest_php() {
		$readme   = get_file_data(
			SSLP_TESTS_PLUGIN_DIR . '/README.txt',
			array(
				'php' => 'Requires PHP',
				'wp'  => 'Requires at least',
			)
		);
		$workflow = file_get_contents( dirname( SSLP_TESTS_PLUGIN_DIR ) . '/.github/workflows/tests.yml' );

		$this->assertMatchesRegularExpression(
			"/- php: '" . preg_quote( $readme['php'], '/' ) . "'\n\s+wp: '" . preg_quote( $readme['wp'], '/' ) . "'\n/",
			$workflow
		);
	}

	/**
	 * Every hook the plugin adds with an object method, in the order it adds them.
	 *
	 * Themes and plugins remove or re-prioritize these by hook name, method and priority, and
	 * find the object with `instanceof` and the pre-3.0 class name, so those (and the accepted
	 * arguments) must not change.
	 *
	 * @return array Hook name, pre-3.0 class name (the 3.0 name for classes added in 3.0), method, priority, accepted arguments.
	 */
	public function data_hooks() {
		return array(
			// Admin filters.
			array( 'default_hidden_meta_boxes', 'Simple_Staff_List_Admin', 'hide_meta_boxes', 10, 2 ),
			array( 'enter_title_here', 'Simple_Staff_List_Admin', 'staff_member_change_title', 10, 1 ),
			array( 'manage_staff-member_posts_columns', 'Simple_Staff_List_Admin', 'staff_member_custom_columns', 10, 1 ),
			// Translations.
			array( 'plugins_loaded', 'Simple_Staff_List_I18n', 'load_plugin_textdomain', 10, 1 ),
			// Upgrades.
			array( 'admin_init', 'Simple_Staff_List_Upgrader', 'maybe_upgrade', 10, 1 ),
			// Settings (3.0; no pre-3.0 class name).
			array( 'admin_init', 'SimpleStaffList\Settings', 'sync_legacy_options', 10, 1 ),
			array( 'added_option', 'SimpleStaffList\Settings', 'mirror_added_option', 10, 2 ),
			array( 'updated_option', 'SimpleStaffList\Settings', 'mirror_updated_option', 10, 3 ),
			array( 'deleted_option', 'SimpleStaffList\Settings', 'mirror_deleted_option', 10, 1 ),
			// Admin actions.
			array( 'admin_enqueue_scripts', 'Simple_Staff_List_Admin', 'enqueue_styles', 10, 1 ),
			array( 'admin_enqueue_scripts', 'Simple_Staff_List_Admin', 'enqueue_scripts', 10, 1 ),
			array( 'admin_menu', 'Simple_Staff_List_Admin', 'register_menu', 10, 1 ),
			array( 'wp_ajax_sslp_flush_rewrite_rules', 'Simple_Staff_List_Admin', 'ajax_flush_rewrite_rules', 20, 1 ),
			array( 'after_setup_theme', 'Simple_Staff_List_Admin', 'add_featured_image_support', 10, 1 ),
			array( 'do_meta_boxes', 'Simple_Staff_List_Admin', 'staff_member_add_meta_boxes', 10, 1 ),
			array( 'manage_staff-member_posts_custom_column', 'Simple_Staff_List_Admin', 'staff_member_display_custom_columns', 10, 1 ),
			array( 'save_post', 'Simple_Staff_List_Admin', 'save_staff_member_details', 10, 1 ),
			array( 'wp_ajax_staff_member_update_post_order', 'Simple_Staff_List_Admin', 'update_staff_member_order', 10, 1 ),
			array( 'wp_ajax_staff_member_export', 'Simple_Staff_List_Admin', 'staff_member_export', 10, 1 ),
			// Public.
			array( 'wp_enqueue_scripts', 'Simple_Staff_List_Public', 'enqueue_styles', 10, 1 ),
			array( 'init', 'Simple_Staff_List_Public', 'staff_member_init', 10, 1 ),
			array( 'init', 'Simple_Staff_List_Public', 'maybe_flush_rewrite_rules', 20, 1 ),
		);
	}

	/**
	 * @dataProvider data_hooks
	 *
	 * @param string $hook          Hook name.
	 * @param string $class         Pre-3.0 class name of the hooked object.
	 * @param string $method        Method.
	 * @param int    $priority      Priority.
	 * @param int    $accepted_args Accepted arguments.
	 */
	public function test_hook_is_registered( $hook, $class, $method, $priority, $accepted_args ) {
		$found = array();
		foreach ( $this->plugin_callbacks() as $callback ) {
			if ( $hook === $callback['hook'] && $callback['object'] instanceof $class && $method === $callback['method'] ) {
				$found[] = array( $callback['priority'], $callback['accepted_args'] );
			}
		}

		$this->assertSame( array( array( $priority, $accepted_args ) ), $found, "$class::$method on $hook" );
	}

	/**
	 * The plugin adds no other method callbacks, and adds these in the same order within a hook.
	 */
	public function test_no_other_hooks_are_added() {
		$this->assertSame( $this->expected_callbacks_by_hook(), $this->callbacks_by_hook( $this->plugin_callbacks() ) );
	}

	/**
	 * Plugin::run() adds exactly the listed hooks, each once.
	 */
	public function test_run_adds_exactly_these_hooks() {
		global $wp_filter, $shortcode_tags;

		// The test case restores the hooks afterwards; the shortcode is restored here.
		$saved_shortcodes = $shortcode_tags;
		$wp_filter        = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$plugin = new SimpleStaffList\Plugin();
		$plugin->run();
		$added = $this->plugin_callbacks();

		$shortcode_tags = $saved_shortcodes; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertSame( $this->expected_callbacks_by_hook(), $this->callbacks_by_hook( $added ) );
	}

	public function test_template_hooks_keep_their_function_callbacks() {
		$expected = array(
			array( 'sslp_before_single_staff_member', 'sslp_output_content_wrapper', 10 ),
			array( 'sslp_after_single_staff_member', 'sslp_output_content_wrapper_end', 10 ),
			array( 'sslp_single_staff_member_header', 'sslp_get_single_staff_member_image', 10 ),
			array( 'sslp_single_staff_member_header', 'sslp_get_single_staff_member_name', 15 ),
			array( 'sslp_single_staff_member_header', 'sslp_get_single_staff_member_meta', 20 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_position', 10 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_email', 15 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_phone', 20 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_facebook', 25 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_twitter', 30 ),
			array( 'sslp_single_staff_member_content', 'sslp_get_single_staff_member_bio', 10 ),
		);

		foreach ( $expected as list( $hook, $function, $priority ) ) {
			$this->assertSame( $priority, has_action( $hook, $function ), "$function on $hook" );
		}
	}

	/**
	 * Every method callback on any hook whose object is one of the plugin's classes.
	 *
	 * @return array[] Each with hook, object, class, method, priority and accepted_args, in hook order.
	 */
	private function plugin_callbacks() {
		global $wp_filter;

		$found = array();
		foreach ( $wp_filter as $hook => $wp_hook ) {
			foreach ( $wp_hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$function = $callback['function'];
					if ( is_array( $function ) && is_object( $function[0] ) && 0 === strpos( get_class( $function[0] ), 'SimpleStaffList\\' ) ) {
						$found[] = array(
							'hook'          => (string) $hook,
							'object'        => $function[0],
							'class'         => get_class( $function[0] ),
							'method'        => $function[1],
							'priority'      => $priority,
							'accepted_args' => $callback['accepted_args'],
						);
					}
				}
			}
		}

		return $found;
	}

	/**
	 * Group callbacks as "Class::method priority accepted_args" strings by hook, in the order they run.
	 *
	 * @param array[] $callbacks From plugin_callbacks().
	 *
	 * @return array
	 */
	private function callbacks_by_hook( $callbacks ) {
		$by_hook = array();
		foreach ( $callbacks as $callback ) {
			$by_hook[ $callback['hook'] ][] = $callback['class'] . '::' . $callback['method'] . ' ' . $callback['priority'] . ' ' . $callback['accepted_args'];
		}
		ksort( $by_hook );

		return $by_hook;
	}

	/**
	 * The expected callbacks from data_hooks(), grouped like callbacks_by_hook().
	 *
	 * @return array
	 */
	private function expected_callbacks_by_hook() {
		$expected = array();
		foreach ( $this->data_hooks() as $order => list( $hook, $old_class, $method, $priority, $accepted_args ) ) {
			// The class the old name is an alias of.
			$class      = ( new ReflectionClass( $old_class ) )->getName();
			$expected[] = compact( 'hook', 'class', 'method', 'priority', 'accepted_args', 'order' );
		}

		// WordPress runs a hook's callbacks by priority, then in the order they were added.
		// usort() isn't stable before PHP 8, so break ties by the order in data_hooks().
		usort(
			$expected,
			function ( $a, $b ) {
				return $a['priority'] === $b['priority'] ? $a['order'] - $b['order'] : $a['priority'] - $b['priority'];
			}
		);

		return $this->callbacks_by_hook( $expected );
	}

	public function test_template_include_filter_is_registered() {
		$this->assertSame( 10, has_filter( 'template_include', 'sslp_template_include' ) );
	}
}
