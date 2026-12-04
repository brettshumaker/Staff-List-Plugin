<?php
/**
 * Activation, upgrades, deactivation and uninstall.
 *
 * @package Simple_Staff_List
 */

/**
 * Plugin lifecycle tests.
 *
 * @group lifecycle
 */
class SSLP_Test_Lifecycle extends SSLP_UnitTestCase {

	/**
	 * Every option the activator writes.
	 *
	 * @var string[]
	 */
	private static $options = array(
		'_staff_listing_default_tags',
		'_staff_listing_default_tag_string',
		'_staff_listing_default_formatted_tags',
		'_staff_listing_default_formatted_tag_string',
		'_staff_listing_default_html',
		'_staff_listing_default_css',
		'_staff_listing_default_slug',
		'_staff_listing_default_name_singular',
		'_staff_listing_default_name_plural',
		'_staff_listing_custom_html',
		'_staff_listing_custom_css',
		'_staff_listing_write_external_css',
		'_staff_listing_custom_slug',
		'_staff_listing_custom_name_singular',
		'_staff_listing_custom_name_plural',
		'_staff_listing_flush_rewrite_rules_flag',
	);

	const DEFAULT_TEMPLATE = "[staff_loop]\n    <img class=\"staff-member-photo\" src=\"[staff-photo-url]\" alt=\"[staff-name] : [staff-position]\">\n    <div class=\"staff-member-info-wrap\">\n        [staff-name-formatted]\n        [staff-position-formatted]\n        [staff-bio-formatted]\n        [staff-email-link]\n    </div>\n[/staff_loop]";

	/**
	 * The theme file used for external CSS.
	 *
	 * @var string
	 */
	private $css_file;

	public function set_up() {
		parent::set_up();
		$this->css_file = get_stylesheet_directory() . '/simple-staff-list-custom.css';
		$this->remove_css_file();
	}

	public function tear_down() {
		$this->remove_css_file();
		$this->remove_dir( $this->export_dir() );
		parent::tear_down();
	}

	private function remove_css_file() {
		if ( file_exists( $this->css_file ) ) {
			unlink( $this->css_file );
		}
	}

	private function delete_all_options() {
		foreach ( self::$options as $option ) {
			delete_option( $option );
		}
	}

	/*
	 * Activation.
	 */

	public function test_new_install_stores_the_defaults() {
		$this->delete_all_options();

		Simple_Staff_List_Activator::activate();

		$tags      = array( '[staff-name]', '[staff-name-slug]', '[staff-photo-url]', '[staff-position]', '[staff-email]', '[staff-phone]', '[staff-bio]', '[staff-facebook]', '[staff-twitter]' );
		$formatted = array( '[staff-name-formatted]', '[staff-position-formatted]', '[staff-photo]', '[staff-email-link]', '[staff-bio-formatted]' );

		$this->assertSame( $tags, get_option( '_staff_listing_default_tags' ) );
		$this->assertSame( implode( ', ', $tags ), get_option( '_staff_listing_default_tag_string' ) );
		$this->assertSame( $formatted, get_option( '_staff_listing_default_formatted_tags' ) );
		$this->assertSame( implode( ', ', $formatted ), get_option( '_staff_listing_default_formatted_tag_string' ) );
		$this->assertSame( self::DEFAULT_TEMPLATE, get_option( '_staff_listing_default_html' ) );
		$this->assertSame( file_get_contents( SSLP_TESTS_DIR . '/phpunit/fixtures/default.css' ), get_option( '_staff_listing_default_css' ) );
		$this->assertSame( 'staff-members', get_option( '_staff_listing_default_slug' ) );
		$this->assertSame( 'Staff Member', get_option( '_staff_listing_default_name_singular' ) );
		$this->assertSame( 'Staff Members', get_option( '_staff_listing_default_name_plural' ) );

		$this->assertSame( self::DEFAULT_TEMPLATE, get_option( '_staff_listing_custom_html' ) );
		$this->assertSame( get_option( '_staff_listing_default_css' ), get_option( '_staff_listing_custom_css' ) );
		$this->assertSame( 'no', get_option( '_staff_listing_write_external_css' ) );
		$this->assertSame( 'staff-members', get_option( '_staff_listing_custom_slug' ) );
		$this->assertSame( 'Staff Member', get_option( '_staff_listing_custom_name_singular' ) );
		$this->assertSame( 'Staff Members', get_option( '_staff_listing_custom_name_plural' ) );
		$this->assertTrue( (bool) get_option( '_staff_listing_flush_rewrite_rules_flag' ) );
	}

	public function test_reactivation_keeps_the_saved_settings() {
		update_option( '_staff_listing_custom_html', 'my template' );
		update_option( '_staff_listing_custom_css', 'my css' );
		update_option( '_staff_listing_write_external_css', 'no' );
		update_option( '_staff_listing_custom_slug', 'team' );
		update_option( '_staff_listing_custom_name_singular', 'Member' );
		update_option( '_staff_listing_custom_name_plural', 'Members' );

		Simple_Staff_List_Activator::activate();

		$this->assertSame( 'my template', get_option( '_staff_listing_custom_html' ) );
		$this->assertSame( 'my css', get_option( '_staff_listing_custom_css' ) );
		$this->assertSame( 'no', get_option( '_staff_listing_write_external_css' ) );
		$this->assertSame( 'team', get_option( '_staff_listing_custom_slug' ) );
		$this->assertSame( 'Member', get_option( '_staff_listing_custom_name_singular' ) );
		$this->assertSame( 'Members', get_option( '_staff_listing_custom_name_plural' ) );
	}

	public function test_reactivation_refreshes_the_defaults() {
		update_option( '_staff_listing_default_html', 'old default' );
		update_option( '_staff_listing_default_slug', 'old-slug' );

		Simple_Staff_List_Activator::activate();

		$this->assertSame( self::DEFAULT_TEMPLATE, get_option( '_staff_listing_default_html' ) );
		$this->assertSame( 'staff-members', get_option( '_staff_listing_default_slug' ) );
	}

	public function test_existing_site_without_the_css_mode_option_keeps_it_unset() {
		// The default template is there, so this is an existing site. It never saved the CSS mode.
		delete_option( '_staff_listing_write_external_css' );

		Simple_Staff_List_Activator::activate();

		$this->assertFalse( get_option( '_staff_listing_write_external_css' ) );
	}

	public function test_empty_settings_are_filled_with_defaults() {
		update_option( '_staff_listing_custom_html', '' );
		update_option( '_staff_listing_custom_css', '' );
		update_option( '_staff_listing_custom_slug', '' );
		update_option( '_staff_listing_custom_name_singular', '' );
		update_option( '_staff_listing_custom_name_plural', '' );

		Simple_Staff_List_Activator::activate();

		$this->assertSame( self::DEFAULT_TEMPLATE, get_option( '_staff_listing_custom_html' ) );
		$this->assertSame( get_option( '_staff_listing_default_css' ), get_option( '_staff_listing_custom_css' ) );
		$this->assertSame( 'staff-members', get_option( '_staff_listing_custom_slug' ) );
		$this->assertSame( 'Staff Member', get_option( '_staff_listing_custom_name_singular' ) );
		$this->assertSame( 'Staff Members', get_option( '_staff_listing_custom_name_plural' ) );
	}

	public function test_external_css_on_takes_the_css_from_the_theme_file() {
		update_option( '_staff_listing_write_external_css', 'yes' );
		update_option( '_staff_listing_custom_css', 'saved {}' );
		file_put_contents( $this->css_file, '.file:before { content: "\201C"; }' );

		Simple_Staff_List_Activator::activate();

		// Stored slashed, the way the Templates page stores it.
		$this->assertSame( addslashes( '.file:before { content: "\201C"; }' ), get_option( '_staff_listing_custom_css' ) );
	}

	public function test_external_css_off_keeps_saved_css_over_the_theme_file() {
		update_option( '_staff_listing_write_external_css', 'no' );
		update_option( '_staff_listing_custom_css', 'saved {}' );
		file_put_contents( $this->css_file, 'file {}' );

		Simple_Staff_List_Activator::activate();

		$this->assertSame( 'saved {}', get_option( '_staff_listing_custom_css' ) );
	}

	public function test_external_css_off_fills_empty_css_from_the_theme_file() {
		update_option( '_staff_listing_write_external_css', 'no' );
		delete_option( '_staff_listing_custom_css' );
		file_put_contents( $this->css_file, 'file {}' );

		Simple_Staff_List_Activator::activate();

		$this->assertSame( 'file {}', get_option( '_staff_listing_custom_css' ) );
	}

	public function test_flush_flag_is_added_once() {
		delete_option( '_staff_listing_flush_rewrite_rules_flag' );

		Simple_Staff_List_Activator::activate();
		$this->assertTrue( (bool) get_option( '_staff_listing_flush_rewrite_rules_flag' ) );

		update_option( '_staff_listing_flush_rewrite_rules_flag', 'kept' );
		Simple_Staff_List_Activator::activate();
		$this->assertSame( 'kept', get_option( '_staff_listing_flush_rewrite_rules_flag' ) );
	}

	public function test_activation_function_runs_the_activator() {
		$this->delete_all_options();

		activate_simple_staff_list();

		$this->assertSame( self::DEFAULT_TEMPLATE, get_option( '_staff_listing_custom_html' ) );
	}

	public function test_flush_flag_flushes_the_rules_once_on_init() {
		$public = $this->get_public();
		update_option( 'rewrite_rules', array( 'sslp-sentinel' => 'index.php' ) );
		update_option( '_staff_listing_flush_rewrite_rules_flag', true );

		$public->maybe_flush_rewrite_rules();

		$this->assertFalse( get_option( '_staff_listing_flush_rewrite_rules_flag' ) );
		$this->assertArrayNotHasKey( 'sslp-sentinel', (array) get_option( 'rewrite_rules' ) );

		update_option( 'rewrite_rules', array( 'sslp-sentinel' => 'index.php' ) );
		$public->maybe_flush_rewrite_rules();
		$this->assertArrayHasKey( 'sslp-sentinel', get_option( 'rewrite_rules' ) );
	}

	/*
	 * Upgrades.
	 */

	private function export_dir() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'sslp';
	}

	private function remove_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( glob( $dir . '/*' ) as $file ) {
			unlink( $file );
		}
		rmdir( $dir );
	}

	/**
	 * Create the folder older versions wrote exports to.
	 *
	 * @param string[] $files File names (contents are "x"), plus an empty index.php.
	 */
	private function make_export_dir( $files ) {
		$dir = $this->export_dir();
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/index.php', '' );
		foreach ( $files as $file ) {
			file_put_contents( $dir . '/' . $file, 'x' );
		}
		return $dir;
	}

	public function test_upgrade_from_before_2_2_6_removes_old_export_files() {
		delete_option( '_simple_staff_list_version' );
		$dir = $this->make_export_dir( array( 'staff-member-export-2020-01-01-1-00.csv', 'staff-member-export-2021-05-05-12-30.csv' ) );

		( new Simple_Staff_List_Upgrader( '2.2.7' ) )->maybe_upgrade();

		$this->assertDirectoryDoesNotExist( $dir );
		$this->assertSame( '2.2.7', get_option( '_simple_staff_list_version' ) );
	}

	public function test_upgrade_keeps_files_the_plugin_did_not_create() {
		delete_option( '_simple_staff_list_version' );
		$dir = $this->make_export_dir( array( 'staff-member-export-2020-01-01-1-00.csv', 'notes.txt', 'export.csv' ) );

		( new Simple_Staff_List_Upgrader( '2.2.7' ) )->maybe_upgrade();

		$this->assertFileDoesNotExist( $dir . '/staff-member-export-2020-01-01-1-00.csv' );
		$this->assertFileDoesNotExist( $dir . '/index.php' );
		$this->assertFileExists( $dir . '/notes.txt' );
		$this->assertFileExists( $dir . '/export.csv' );
	}

	public function test_upgrade_keeps_an_index_php_that_is_not_empty() {
		delete_option( '_simple_staff_list_version' );
		$dir = $this->make_export_dir( array() );
		file_put_contents( $dir . '/index.php', '<?php // Silence.' );

		( new Simple_Staff_List_Upgrader( '2.2.7' ) )->maybe_upgrade();

		$this->assertFileExists( $dir . '/index.php' );
	}

	public function test_upgrade_without_an_export_folder_just_stores_the_version() {
		delete_option( '_simple_staff_list_version' );

		( new Simple_Staff_List_Upgrader( '2.2.7' ) )->maybe_upgrade();

		$this->assertSame( '2.2.7', get_option( '_simple_staff_list_version' ) );
	}

	/**
	 * @dataProvider data_versions_that_skip_the_2_2_6_step
	 *
	 * @param string $stored  Stored version.
	 * @param string $current Plugin version.
	 * @param string $after   Stored version afterwards.
	 */
	public function test_upgrade_steps_only_run_for_older_versions( $stored, $current, $after ) {
		update_option( '_simple_staff_list_version', $stored );
		$dir = $this->make_export_dir( array( 'staff-member-export-2020-01-01-1-00.csv' ) );

		( new Simple_Staff_List_Upgrader( $current ) )->maybe_upgrade();

		$this->assertFileExists( $dir . '/staff-member-export-2020-01-01-1-00.csv' );
		$this->assertSame( $after, get_option( '_simple_staff_list_version' ) );
	}

	public function data_versions_that_skip_the_2_2_6_step() {
		return array(
			'already current'   => array( '2.2.7', '2.2.7', '2.2.7' ),
			'newer than plugin' => array( '3.0', '2.2.7', '3.0' ),
			'from 2.2.6'        => array( '2.2.6', '2.2.7', '2.2.7' ),
		);
	}

	public function test_upgrader_is_hooked_to_admin_init_with_the_plugin_version() {
		global $wp_filter;
		delete_option( '_simple_staff_list_version' );

		$upgrader = null;
		foreach ( $wp_filter['admin_init']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof Simple_Staff_List_Upgrader ) {
					$upgrader = $callback['function'];
				}
			}
		}
		$this->assertSame( 'maybe_upgrade', $upgrader[1] );

		// Firing all of admin_init would run WordPress's own admin_init hooks too.
		call_user_func( $upgrader );

		$this->assertSame( $this->plugin_version(), get_option( '_simple_staff_list_version' ) );
	}

	/*
	 * Deactivation and uninstall.
	 */

	public function test_deactivation_flushes_the_rewrite_rules() {
		update_option( 'rewrite_rules', array( 'sslp-sentinel' => 'index.php' ) );

		deactivate_simple_staff_list();

		$this->assertArrayNotHasKey( 'sslp-sentinel', (array) get_option( 'rewrite_rules' ) );
	}

	public function test_uninstall_deletes_the_settings_but_keeps_staff_members() {
		update_option( '_simple_staff_list_version', '2.2.7' );
		update_option( '_staff_listing_flush_rewrite_rules_flag', true );
		$jane = $this->create_staff_member( array( 'name' => 'Jane', 'position' => 'Director', 'groups' => array( 'Leadership' ) ) );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'simple-staff-list/simple-staff-list.php' );
		}
		include SSLP_TESTS_PLUGIN_DIR . '/uninstall.php';

		foreach ( array_diff( self::$options, array( '_staff_listing_flush_rewrite_rules_flag' ) ) as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertFalse( get_option( '_simple_staff_list_version' ) );

		// Left behind today: the flush flag, and all staff members with their meta and groups.
		$this->assertTrue( (bool) get_option( '_staff_listing_flush_rewrite_rules_flag' ) );
		$this->assertSame( 'staff-member', get_post_type( $jane ) );
		$this->assertSame( 'Director', get_post_meta( $jane, '_staff_member_title', true ) );
		$this->assertTrue( has_term( 'Leadership', 'staff-member-group', $jane ) );
	}
}
