<?php
/**
 * The autoloader and the old class names.
 *
 * Before 3.0 every class had a global Simple_Staff_List_* name. Themes and plugins can use
 * those names (for example `instanceof Simple_Staff_List_Public` when removing a hook), so
 * each stays as an alias of the class in the SimpleStaffList namespace that replaced it.
 *
 * @package Simple_Staff_List
 */

/**
 * Autoloader and class alias tests.
 *
 * @group bootstrap
 */
class SSLP_Test_Structure extends SSLP_UnitTestCase {

	/**
	 * Old class name => class that replaced it.
	 *
	 * @return array
	 */
	public function data_class_aliases() {
		return array(
			'Simple_Staff_List'             => array( 'Simple_Staff_List', 'SimpleStaffList\Plugin' ),
			'Simple_Staff_List_Activator'   => array( 'Simple_Staff_List_Activator', 'SimpleStaffList\Activator' ),
			'Simple_Staff_List_Deactivator' => array( 'Simple_Staff_List_Deactivator', 'SimpleStaffList\Deactivator' ),
			'Simple_Staff_List_I18n'        => array( 'Simple_Staff_List_I18n', 'SimpleStaffList\I18n' ),
			'Simple_Staff_List_Admin'       => array( 'Simple_Staff_List_Admin', 'SimpleStaffList\Admin' ),
			'Simple_Staff_List_Upgrader'    => array( 'Simple_Staff_List_Upgrader', 'SimpleStaffList\Upgrader' ),
			'Simple_Staff_List_Public'      => array( 'Simple_Staff_List_Public', 'SimpleStaffList\Frontend' ),
		);
	}

	/**
	 * @dataProvider data_class_aliases
	 *
	 * @param string $old_name Pre-3.0 class name.
	 * @param string $new_name Namespaced class.
	 */
	public function test_old_class_name_is_an_alias( $old_name, $new_name ) {
		// Loaded with the plugin, without needing the autoloader.
		$this->assertTrue( class_exists( $old_name, false ), "$old_name exists" );

		$reflection = new ReflectionClass( $old_name );
		$this->assertSame( $new_name, $reflection->getName() );
	}

	public function test_objects_created_with_old_names_are_the_new_classes() {
		$admin  = new Simple_Staff_List_Admin( 'simple-staff-list', '1.0' );
		$public = new Simple_Staff_List_Public( 'simple-staff-list', '1.0' );

		$this->assertInstanceOf( 'SimpleStaffList\Admin', $admin );
		$this->assertInstanceOf( 'SimpleStaffList\Frontend', $public );
	}

	public function test_hooked_objects_match_old_class_names() {
		$this->assertInstanceOf( 'Simple_Staff_List_Admin', $this->get_admin() );
		$this->assertInstanceOf( 'Simple_Staff_List_Public', $this->get_public() );
	}

	public function test_old_static_calls_still_work() {
		delete_option( '_staff_listing_custom_slug' );

		Simple_Staff_List_Activator::activate();

		$this->assertSame( 'staff-members', get_option( '_staff_listing_custom_slug' ) );
	}

	public function test_autoloader_is_registered() {
		$this->assertContains( array( 'SimpleStaffList\Autoloader', 'load' ), spl_autoload_functions() );
	}

	public function test_autoloader_maps_classes_to_src_by_psr4() {
		$src = SSLP_TESTS_PLUGIN_DIR . '/src/';

		$this->assertSame( $src . 'Plugin.php', SimpleStaffList\Autoloader::file_for( 'SimpleStaffList\Plugin' ) );
		$this->assertSame( $src . 'Plugin.php', SimpleStaffList\Autoloader::file_for( '\SimpleStaffList\Plugin' ) );
		$this->assertSame( $src . 'Admin/Settings.php', SimpleStaffList\Autoloader::file_for( 'SimpleStaffList\Admin\Settings' ) );
	}

	public function test_autoloader_ignores_other_namespaces() {
		$this->assertSame( '', SimpleStaffList\Autoloader::file_for( 'Simple_Staff_List_Admin' ) );
		$this->assertSame( '', SimpleStaffList\Autoloader::file_for( 'SimpleStaffListExtra\Plugin' ) );
		$this->assertSame( '', SimpleStaffList\Autoloader::file_for( 'Other\SimpleStaffList\Plugin' ) );
		$this->assertSame( '', SimpleStaffList\Autoloader::file_for( 'SimpleStaffList\..\..\uninstall' ) );
		$this->assertSame( '', SimpleStaffList\Autoloader::file_for( 'SimpleStaffList/../uninstall' ) );
	}

	public function test_autoloader_skips_missing_classes_quietly() {
		// Would raise a warning (an error under PHPUnit) if it tried to require a missing file.
		$this->assertFalse( class_exists( 'SimpleStaffList\DoesNotExist' ) );
	}

	/**
	 * Every class file in src/ is in the namespace, at the path the autoloader expects.
	 */
	public function test_every_src_class_loads_from_its_psr4_path() {
		$files = glob( SSLP_TESTS_PLUGIN_DIR . '/src/*.php' );
		$this->assertNotEmpty( $files );

		foreach ( $files as $file ) {
			$name = basename( $file, '.php' );
			if ( 'index' === $name ) {
				continue;
			}

			$class = 'SimpleStaffList\\' . $name;
			$this->assertTrue( class_exists( $class ), "$class loads" );

			$reflection = new ReflectionClass( $class );
			$this->assertSame( realpath( $file ), realpath( $reflection->getFileName() ) );
		}
	}

	/*
	 * Moving the classes into src/ must not move anything they point to.
	 */

	public function test_asset_urls_are_unchanged() {
		// Before 3.0 these were built with plugin_dir_url( __FILE__ ) from admin/ and public/.
		$admin_dir_url  = plugin_dir_url( SSLP_TESTS_PLUGIN_DIR . '/admin/class-simple-staff-list-admin.php' );
		$public_dir_url = plugin_dir_url( SSLP_TESTS_PLUGIN_DIR . '/public/class-simple-staff-list-public.php' );

		$admin = $this->get_admin();
		$admin->register_menu();
		$hooks = $this->get_private_property( $admin, 'page_hooks' );
		$admin->enqueue_styles( $hooks[0] );
		$admin->enqueue_scripts( $hooks[0] );
		$this->get_public()->enqueue_styles();

		$this->assertSame( $admin_dir_url . 'css/simple-staff-list-admin.css', wp_styles()->registered['simple-staff-list']->src );
		$this->assertSame( $admin_dir_url . 'js/simple-staff-list-admin.js', wp_scripts()->registered['simple-staff-list']->src );

		wp_deregister_style( 'simple-staff-list' );
		$this->get_public()->enqueue_styles();
		$this->assertSame( $public_dir_url . 'css/simple-staff-list-public.css', wp_styles()->registered['simple-staff-list']->src );
	}

	public function test_translations_path_is_unchanged() {
		global $wp_textdomain_registry;

		// Before 3.0 this was dirname( dirname( plugin_basename( __FILE__ ) ) ) from includes/.
		$rel_path = dirname( dirname( plugin_basename( SSLP_TESTS_PLUGIN_DIR . '/includes/class-simple-staff-list-i18n.php' ) ) ) . '/languages/';

		$i18n = new SimpleStaffList\I18n();
		$i18n->set_domain( 'simple-staff-list' );
		$i18n->load_plugin_textdomain();

		// load_plugin_textdomain() stores the folder here (and, before WordPress 6.7, also loads the file).
		$custom_paths = $this->get_private_property( $wp_textdomain_registry, 'custom_paths' );
		$this->assertSame( WP_PLUGIN_DIR . '/' . trim( $rel_path, '/' ), $custom_paths['simple-staff-list'] );
	}

	public function test_template_paths_are_unchanged() {
		$this->assertSame( SSLP_TESTS_PLUGIN_DIR . '/public/templates/single-staff-member.php', untrailingslashit( STAFFLIST_PATH ) . '/public/templates/single-staff-member.php' );
		$this->go_to( get_permalink( $this->create_staff_member() ) );
		$this->assertSame( STAFFLIST_PATH . 'public/templates/single-staff-member.php', sslp_template_include( 'index.php' ) );
	}
}
