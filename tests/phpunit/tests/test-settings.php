<?php
/**
 * Settings (sslp_settings), the 3.0 upgrade and the output switch.
 *
 * @package Simple_Staff_List
 */

use SimpleStaffList\Settings;

/**
 * Settings, upgrade and output switch tests.
 *
 * @group settings
 * @group lifecycle
 */
class SSLP_Test_Settings extends SSLP_UnitTestCase {

	/**
	 * Every option 2.2.8 stores, other than the flush flag.
	 *
	 * @var string[]
	 */
	private static $legacy_options = array(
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
		'_simple_staff_list_version',
	);

	/**
	 * A saved template with quotes, an apostrophe and a backslash.
	 */
	const TEMPLATE = "[staff_loop]<div class=\"card\" data-team='a'>[staff-name-formatted]<span>C:\\Staff</span>[staff-email-link]</div>[/staff_loop]";

	/**
	 * Saved CSS with quotes and a CSS escape.
	 */
	const CSS = '.staff-member-name:before { content: "\201C"; } .card { color: #333; }';

	/**
	 * The theme file used for external CSS.
	 *
	 * @var string
	 */
	private $css_file;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->css_file = get_stylesheet_directory() . '/simple-staff-list-custom.css';
		$this->remove_css_file();
	}

	public function tear_down() {
		$this->remove_css_file();
		$_GET = array();
		parent::tear_down();
	}

	private function remove_css_file() {
		if ( file_exists( $this->css_file ) ) {
			unlink( $this->css_file );
		}
	}

	/*
	 * Helpers.
	 */

	/**
	 * Put the database in the state 2.2.8 leaves it in: the options exactly as 2.2.8 stores
	 * them (the template, CSS and names slashed, as the admin pages save $_POST), a stored
	 * version, staff members, and no sslp_settings.
	 *
	 * @param string|false $css_mode The external CSS option: 'yes', 'no', or false for a site
	 *                               from before 2.2.7 that never saved it.
	 */
	private function use_2_2_8_database( $css_mode = 'no' ) {
		$this->use_pretty_permalinks();

		update_option( '_staff_listing_custom_html', wp_slash( self::TEMPLATE ) );
		update_option( '_staff_listing_custom_css', wp_slash( self::CSS ) );
		update_option( '_staff_listing_custom_slug', 'our-team' );
		update_option( '_staff_listing_custom_name_plural', wp_slash( 'Our "Team"' ) );
		update_option( '_staff_listing_custom_name_singular', wp_slash( "O'Member" ) );
		if ( false === $css_mode ) {
			delete_option( '_staff_listing_write_external_css' );
		} else {
			update_option( '_staff_listing_write_external_css', $css_mode );
		}
		if ( 'yes' === $css_mode ) {
			file_put_contents( $this->css_file, self::CSS );
		}
		update_option( '_simple_staff_list_version', '2.2.8' );

		$this->create_staff_member(
			array(
				'name'       => 'Jane Doe',
				'position'   => 'Executive Director',
				'email'      => 'jane@example.com',
				'bio'        => 'Jane leads the team.',
				'groups'     => array( 'Leadership' ),
				'menu_order' => 0,
			)
		);
		$this->create_staff_member(
			array(
				'name'       => "Sean O'Brien",
				'position'   => 'Support "Lead"',
				'email'      => 'sean@example.com',
				'menu_order' => 1,
			)
		);

		// 2.2.8 has no sslp_settings. (The plugin copied the options above into it as they were saved.)
		delete_option( Settings::OPTION );
	}

	/**
	 * Everything the settings affect: the shortcode, the CSS the front end loads, the post
	 * type labels and slug, and the Options and Templates pages.
	 *
	 * @return array
	 */
	private function capture_output() {
		$public = $this->get_public();
		$public->staff_member_init();
		$post_type = get_post_type_object( 'staff-member' );

		$GLOBALS['wp_styles'] = null;
		$public->enqueue_styles();

		// The admin sidebar is loaded with require_once, so it's only in the first page rendered.
		$without_sidebar = function ( $html ) {
			return preg_replace( '#<div class="sslp-sidebar sslp-column last">.*$#s', '', $html );
		};

		return array(
			'shortcode'       => $this->decode_antispambot( $this->render_shortcode() ),
			'shortcode-group' => $this->decode_antispambot( $this->render_shortcode( 'group="Leadership"' ) ),
			'external-css'    => wp_style_is( 'staff-list-custom-css' ),
			'labels'          => (array) $post_type->labels,
			'rewrite'         => $post_type->rewrite,
			'options-page'    => $without_sidebar( $this->render_admin_page( 'options' ) ),
			'templates-page'  => $without_sidebar( $this->render_admin_page( 'template' ) ),
		);
	}

	/**
	 * The raw values of every option 2.2.8 stores.
	 *
	 * @return array
	 */
	private function legacy_option_values() {
		$values = array();
		foreach ( self::$legacy_options as $option ) {
			$values[ $option ] = get_option( $option );
		}

		return $values;
	}

	/**
	 * Run the upgrade as the 3.0 release will.
	 */
	private function upgrade_to_3_0() {
		( new Simple_Staff_List_Upgrader( '3.0.0' ) )->maybe_upgrade();
	}

	/**
	 * Change an option's stored value directly, as 2.2.x does after a rollback (this plugin's
	 * code isn't loaded, so nothing is copied into sslp_settings).
	 *
	 * @param string      $option Option name.
	 * @param string|null $value  New value, or null to delete the option.
	 */
	private function change_option_outside_the_plugin( $option, $value ) {
		global $wpdb;

		if ( null === $value ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $option ) );
		} else {
			$wpdb->update( $wpdb->options, array( 'option_value' => $value ), array( 'option_name' => $option ) );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Delete everything the plugin stores, as on a site that never had the plugin.
	 */
	private function use_empty_database() {
		foreach ( self::$legacy_options as $option ) {
			delete_option( $option );
		}
		delete_option( '_staff_listing_flush_rewrite_rules_flag' );
		delete_option( Settings::OPTION );
	}

	private function post_options_form( $fields ) {
		$_POST                       = wp_slash( $fields );
		$_POST['staff-list-options'] = wp_create_nonce( 'staff-member-options' );
		$_REQUEST                    = $_POST;
	}

	/*
	 * Upgrading from 2.2.8.
	 */

	public function data_css_modes() {
		return array(
			'inline CSS'                    => array( 'no' ),
			'external CSS'                  => array( 'yes' ),
			'CSS option never saved (<2.2.7)' => array( false ),
		);
	}

	/**
	 * @dataProvider data_css_modes
	 *
	 * @param string|false $css_mode External CSS option.
	 */
	public function test_upgrade_from_2_2_8_keeps_the_output_identical( $css_mode ) {
		$this->use_2_2_8_database( $css_mode );
		$before = $this->capture_output();

		$this->upgrade_to_3_0();

		$this->assertSame( $before, $this->capture_output() );
	}

	public function test_without_sslp_settings_the_saved_settings_are_used() {
		$this->use_2_2_8_database();

		$output = $this->capture_output();

		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertStringContainsString( '<div class="card" data-team=\'a\'><h3 class="staff-member-name">Jane Doe</h3><span>C:\\Staff</span>', $output['shortcode'] );
		$this->assertStringStartsWith( '<style>' . self::CSS . '</style>', $output['shortcode'] );
		// Unslashed for the labels too (2.2.x used the stored value there: 'Our \\&quot;Team\\&quot;').
		$this->assertSame( 'Our &quot;Team&quot;', $output['labels']['name'] );
		$this->assertStringContainsString( 'name="staff-listing-name-plural" value="Our &quot;Team&quot;"', $output['options-page'] );
		$this->assertSame( 'our-team', $output['rewrite']['slug'] );
		$this->assertStringContainsString( 'name="staff-listing-slug" value="our-team"', $output['options-page'] );
		$this->assertStringContainsString( esc_textarea( self::TEMPLATE ), $output['templates-page'] );
		$this->assertStringContainsString( esc_textarea( self::CSS ), $output['templates-page'] );
		$this->assertSame( Settings::OUTPUT_CLASSIC, Settings::output() );
	}

	public function test_upgrade_from_2_2_8_keeps_the_old_options() {
		$this->use_2_2_8_database();
		$before = $this->legacy_option_values();

		$this->upgrade_to_3_0();

		$after = $this->legacy_option_values();
		$this->assertSame( '3.0.0', $after['_simple_staff_list_version'] );
		unset( $before['_simple_staff_list_version'], $after['_simple_staff_list_version'] );
		$this->assertSame( $before, $after );
	}

	public function test_upgrade_from_2_2_8_stores_the_settings_and_the_classic_output() {
		$this->use_2_2_8_database();

		$this->upgrade_to_3_0();

		$this->assertSame(
			array(
				'slug'          => 'our-team',
				'name_singular' => "O'Member",
				'name_plural'   => 'Our "Team"',
				'template'      => self::TEMPLATE,
				'css'           => self::CSS,
				'css_output'    => 'inline',
				'output'        => 'classic',
			),
			get_option( Settings::OPTION )
		);
		$this->assertSame( Settings::OUTPUT_CLASSIC, Settings::output() );
	}

	public function test_upgrade_leaves_out_settings_that_were_never_saved() {
		$this->use_2_2_8_database( false );

		$this->upgrade_to_3_0();

		$this->assertArrayNotHasKey( 'css_output', get_option( Settings::OPTION ) );
	}

	public function test_upgrade_is_idempotent() {
		$this->use_2_2_8_database();
		$this->upgrade_to_3_0();
		$settings = get_option( Settings::OPTION );
		$options  = $this->legacy_option_values();
		$output   = $this->capture_output();

		// Run the steps again, as if the stored version had gone back.
		update_option( '_simple_staff_list_version', '2.2.8' );
		$this->upgrade_to_3_0();

		$this->assertSame( $settings, get_option( Settings::OPTION ) );
		$this->assertSame( $options, $this->legacy_option_values() );
		$this->assertSame( $output, $this->capture_output() );
	}

	public function test_upgrade_keeps_an_output_mode_already_chosen() {
		$this->use_2_2_8_database();
		Settings::set_output( Settings::OUTPUT_UPDATED );
		update_option( '_simple_staff_list_version', '2.2.8' );

		$this->upgrade_to_3_0();

		$this->assertSame( Settings::OUTPUT_UPDATED, Settings::output() );
	}

	public function test_upgrade_replaces_an_invalid_output_mode_with_classic() {
		$this->use_2_2_8_database();
		update_option( Settings::OPTION, array( 'output' => 'Updated' ) );

		$this->upgrade_to_3_0();

		$this->assertSame( 'classic', get_option( Settings::OPTION )['output'] );
	}

	public function test_3_0_step_waits_for_the_3_0_release() {
		$this->use_2_2_8_database();
		update_option( '_simple_staff_list_version', '2.2.7' );

		( new Simple_Staff_List_Upgrader( '2.2.8' ) )->maybe_upgrade();

		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertSame( '2.2.8', get_option( '_simple_staff_list_version' ) );
	}

	public function data_3_0_release_versions() {
		return array(
			'3.0'   => array( '3.0' ),
			'3.0.0' => array( '3.0.0' ),
			'3.1'   => array( '3.1' ),
		);
	}

	/**
	 * @dataProvider data_3_0_release_versions
	 *
	 * @param string $version Plugin version.
	 */
	public function test_3_0_step_runs_however_the_release_is_numbered( $version ) {
		$this->use_2_2_8_database();

		( new Simple_Staff_List_Upgrader( $version ) )->maybe_upgrade();

		$this->assertSame( Settings::OUTPUT_CLASSIC, get_option( Settings::OPTION )['output'] );
	}

	/*
	 * New and existing installs.
	 */

	public function test_new_install_gets_the_updated_output() {
		$this->use_empty_database();

		activate_simple_staff_list();
		$this->upgrade_to_3_0();

		$this->assertSame( Settings::OUTPUT_UPDATED, Settings::output() );
	}

	public function test_new_install_copies_the_default_settings() {
		$this->use_empty_database();

		activate_simple_staff_list();

		$settings = get_option( Settings::OPTION );
		$this->assertSame( get_option( '_staff_listing_default_html' ), $settings['template'] );
		$this->assertSame( 'inline', $settings['css_output'] );
		$this->assertSame( 'staff-members', $settings['slug'] );
	}

	public function data_signs_of_an_existing_site() {
		return array(
			'default template'      => array( 'default_html' ),
			'stored plugin version' => array( 'version' ),
			'sslp_settings'         => array( 'settings' ),
			'a staff member'        => array( 'post-publish' ),
			'a draft staff member'  => array( 'post-draft' ),
			'a trashed staff member' => array( 'post-trash' ),
		);
	}

	/**
	 * @dataProvider data_signs_of_an_existing_site
	 *
	 * @param string $sign What the site has left from earlier use of the plugin.
	 */
	public function test_activation_on_an_existing_site_gives_the_classic_output( $sign ) {
		$this->use_empty_database();
		switch ( $sign ) {
			case 'default_html':
				update_option( '_staff_listing_default_html', '[staff_loop][/staff_loop]' );
				break;
			case 'version':
				update_option( '_simple_staff_list_version', '2.2.8' );
				break;
			case 'settings':
				update_option( Settings::OPTION, array() );
				break;
			default:
				self::factory()->post->create(
					array(
						'post_type'   => 'staff-member',
						'post_status' => substr( $sign, 5 ),
					)
				);
		}

		activate_simple_staff_list();

		$this->assertSame( 'classic', get_option( Settings::OPTION )['output'] );
	}

	public function test_activation_on_an_existing_site_without_a_mode_gives_classic() {
		update_option( Settings::OPTION, array() );

		activate_simple_staff_list();

		$this->assertSame( 'classic', get_option( Settings::OPTION )['output'] );
	}

	public function test_reactivation_keeps_the_chosen_output_mode() {
		Settings::set_output( Settings::OUTPUT_UPDATED );

		activate_simple_staff_list();

		$this->assertSame( Settings::OUTPUT_UPDATED, Settings::output() );
	}

	public function test_activation_recreates_old_options_that_only_sslp_settings_still_has() {
		// 3.0, rolled back to 2.2.x, deleted there (2.2.x's uninstall leaves sslp_settings), then
		// installed again: the old options are recreated with the defaults, as on 2.2.x.
		$this->use_2_2_8_database();
		$this->upgrade_to_3_0();
		$settings = get_option( Settings::OPTION );
		foreach ( Settings::LEGACY_OPTIONS as $option ) {
			$this->change_option_outside_the_plugin( $option, null );
		}

		activate_simple_staff_list();

		$this->assertSame( get_option( '_staff_listing_default_html' ), get_option( '_staff_listing_custom_html' ) );
		$this->assertSame( get_option( '_staff_listing_default_css' ), get_option( '_staff_listing_custom_css' ) );
		$this->assertSame( 'staff-members', get_option( '_staff_listing_custom_slug' ) );
		$this->assertSame( 'Staff Member', get_option( '_staff_listing_custom_name_singular' ) );
		$this->assertSame( 'Staff Members', get_option( '_staff_listing_custom_name_plural' ) );
		$this->assertNotSame( $settings['template'], get_option( Settings::OPTION )['template'] );
		foreach ( Settings::LEGACY_OPTIONS as $key => $option ) {
			if ( false !== get_option( $option ) ) {
				$this->assertSame( Settings::from_legacy( $key, get_option( $option ) ), get_option( Settings::OPTION )[ $key ], $key );
			}
		}
		$this->assertSame( Settings::OUTPUT_CLASSIC, Settings::output() );
	}

	/*
	 * Missing or invalid output mode.
	 */

	public function data_stored_settings_without_a_valid_mode() {
		return array(
			'no option'         => array( null ),
			'not an array'      => array( 'updated' ),
			'no output key'     => array( array( 'slug' => 'team' ) ),
			'empty'             => array( array( 'output' => '' ) ),
			'wrong case'        => array( array( 'output' => 'Updated' ) ),
			'unknown value'     => array( array( 'output' => 'modern' ) ),
			'not a string'      => array( array( 'output' => array( 'updated' ) ) ),
			'true'              => array( array( 'output' => true ) ),
		);
	}

	/**
	 * @dataProvider data_stored_settings_without_a_valid_mode
	 *
	 * @param mixed $stored sslp_settings value, or null for none.
	 */
	public function test_a_missing_or_invalid_mode_means_classic( $stored ) {
		if ( null === $stored ) {
			delete_option( Settings::OPTION );
		} else {
			update_option( Settings::OPTION, $stored );
		}

		$this->assertSame( Settings::OUTPUT_CLASSIC, Settings::output() );
		$this->assertFalse( Settings::has_output() );
	}

	public function test_only_the_two_modes_can_be_stored() {
		Settings::set_output( Settings::OUTPUT_UPDATED );

		$this->assertFalse( Settings::set_output( 'Classic' ) );
		$this->assertFalse( Settings::set_output( '' ) );
		$this->assertSame( Settings::OUTPUT_UPDATED, Settings::output() );
		$this->assertTrue( Settings::set_output( Settings::OUTPUT_CLASSIC ) );
		$this->assertSame( Settings::OUTPUT_CLASSIC, Settings::output() );
	}

	/*
	 * Keeping sslp_settings in step with the old options.
	 */

	public function test_saving_the_options_page_writes_both_copies() {
		$this->post_options_form(
			array(
				'staff-listing-slug'          => 'team',
				'staff-listing-name-plural'   => 'Our "Team"',
				'staff-listing-name-singular' => "O'Member",
			)
		);

		$this->render_admin_page( 'options' );

		$settings = get_option( Settings::OPTION );
		$this->assertSame( 'team', $settings['slug'] );
		$this->assertSame( 'Our "Team"', $settings['name_plural'] );
		$this->assertSame( "O'Member", $settings['name_singular'] );
		// The old options keep the slashed format 2.2.x reads.
		$this->assertSame( 'Our \"Team\"', get_option( '_staff_listing_custom_name_plural' ) );
		$this->assertSame( "O\\'Member", get_option( '_staff_listing_custom_name_singular' ) );
	}

	public function test_saving_the_templates_page_writes_both_copies() {
		$_POST                        = wp_slash(
			array(
				'staff-listing-html' => self::TEMPLATE,
				'staff-listing-css'  => self::CSS,
				'write-external-css' => 'yes',
			)
		);
		$_POST['staff-list-template'] = wp_create_nonce( 'staff-member-template' );
		$_REQUEST                     = $_POST;

		$this->render_admin_page( 'template' );

		$settings = get_option( Settings::OPTION );
		$this->assertSame( wp_slash( self::TEMPLATE ), get_option( '_staff_listing_custom_html' ) );
		$this->assertSame( self::TEMPLATE, $settings['template'] );
		$this->assertSame( self::CSS, $settings['css'] );
		$this->assertSame( 'external', $settings['css_output'] );
	}

	public function data_css_output_values() {
		return array(
			'yes'          => array( 'yes', 'external' ),
			'no'           => array( 'no', 'inline' ),
			'other string' => array( 'on', 'none' ),
			'empty'        => array( '', 'none' ),
		);
	}

	/**
	 * @dataProvider data_css_output_values
	 *
	 * @param string $old      _staff_listing_write_external_css value.
	 * @param string $expected css_output value.
	 */
	public function test_css_output_follows_the_old_option( $old, $expected ) {
		update_option( '_staff_listing_write_external_css', $old );

		$this->assertSame( $expected, get_option( Settings::OPTION )['css_output'] );
	}

	public function test_deleting_an_old_option_removes_its_copy() {
		update_option( '_staff_listing_write_external_css', 'no' );

		delete_option( '_staff_listing_write_external_css' );

		$this->assertArrayNotHasKey( 'css_output', get_option( Settings::OPTION ) );
		$this->assertFalse( Settings::legacy_value( 'css_output' ) );
	}

	public function test_other_options_are_not_copied() {
		update_option( '_staff_listing_default_html', 'x' );
		update_option( 'blogname', 'x' );

		$this->assertEqualsCanonicalizing( array( 'output', 'template', 'css', 'css_output', 'slug', 'name_singular', 'name_plural' ), array_keys( get_option( Settings::OPTION ) ) );
	}

	public function test_the_old_option_wins_when_the_copies_differ() {
		$this->set_template( '[staff_loop]old [staff-name][/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );
		update_option( Settings::OPTION, array_merge( get_option( Settings::OPTION ), array( 'template' => '[staff_loop]new [staff-name][/staff_loop]' ) ) );

		$this->assertStringContainsString( 'old Jane', $this->render_shortcode() );
	}

	public function test_changes_made_on_2_2_x_after_a_rollback_are_used_and_copied() {
		$this->use_2_2_8_database();
		$this->upgrade_to_3_0();

		// Back on 2.2.x, the site saves a new template and turns on external CSS; then it
		// updates to 3.0 again. The stored version is still 3.0.0, so no upgrade step runs.
		$this->change_option_outside_the_plugin( '_staff_listing_custom_html', wp_slash( '[staff_loop]Edited on 2.2.x: [staff-name][/staff_loop]' ) );
		$this->change_option_outside_the_plugin( '_staff_listing_write_external_css', 'yes' );
		$this->upgrade_to_3_0();

		$this->assertStringContainsString( 'Edited on 2.2.x: Jane Doe', $this->render_shortcode() );
		$this->assertStringNotContainsString( '<style>', $this->render_shortcode() );

		( new Settings() )->sync_legacy_options();

		$settings = get_option( Settings::OPTION );
		$this->assertSame( '[staff_loop]Edited on 2.2.x: [staff-name][/staff_loop]', $settings['template'] );
		$this->assertSame( 'external', $settings['css_output'] );
	}

	public function test_sync_does_not_write_when_nothing_changed() {
		$this->use_2_2_8_database();
		$this->upgrade_to_3_0();
		$writes = 0;
		add_action(
			'update_option_' . Settings::OPTION,
			function () use ( &$writes ) {
				$writes++;
			}
		);

		( new Settings() )->sync_legacy_options();

		$this->assertSame( 0, $writes );
	}

	public function test_an_old_option_missing_outside_the_plugin_falls_back_to_sslp_settings() {
		$this->use_2_2_8_database();
		$this->upgrade_to_3_0();
		$before = $this->capture_output();

		foreach ( Settings::LEGACY_OPTIONS as $option ) {
			$this->change_option_outside_the_plugin( $option, null );
		}

		$this->assertSame( wp_slash( self::TEMPLATE ), Settings::legacy_value( 'template' ) );
		$this->assertSame( 'no', Settings::legacy_value( 'css_output' ) );
		$this->assertSame( "O\\'Member", Settings::legacy_value( 'name_singular' ) );
		$this->assertSame( $before, $this->capture_output() );
	}

	public function test_legacy_value_of_a_setting_saved_nowhere_is_false() {
		delete_option( '_staff_listing_custom_html' );

		$this->assertFalse( Settings::legacy_value( 'template' ) );
		$this->assertFalse( Settings::legacy_value( 'not-a-setting' ) );
	}

	/*
	 * Options page: the output switch.
	 */

	/**
	 * Count the output switch's checkboxes in the page.
	 *
	 * @param string $html Page.
	 * @return int
	 */
	private function count_switches( $html ) {
		return substr_count( $html, 'type="checkbox" name="staff-listing-output"' );
	}

	public function test_classic_site_sees_the_panel_with_the_switch() {
		Settings::set_output( Settings::OUTPUT_CLASSIC );

		$html = $this->render_admin_page( 'options' );

		$this->assertStringContainsString( '<section class="sslp-output-panel" aria-labelledby="sslp-output-panel-title">', $html );
		$this->assertSame( 1, $this->count_switches( $html ) );
		$this->assertMatchesRegularExpression( '#<section class="sslp-output-panel".*id="staff-listing-output".*</section>#s', $html );
		$this->assertStringContainsString( '<input type="hidden" name="staff-listing-output" value="classic"><label for="staff-listing-output"><input type="checkbox" name="staff-listing-output" id="staff-listing-output" value="updated" aria-describedby="staff-listing-output-help"> Use the updated design</label>', $html );
		$this->assertStringContainsString( 'Hide this message', $html );
	}

	public function test_updated_site_sees_the_switch_in_the_settings_and_no_panel() {
		Settings::set_output( Settings::OUTPUT_UPDATED );

		$html = $this->render_admin_page( 'options' );

		$this->assertStringNotContainsString( 'sslp-output-panel', $html );
		$this->assertSame( 1, $this->count_switches( $html ) );
		$this->assertStringContainsString( 'value="updated" aria-describedby="staff-listing-output-help" checked=\'checked\'>', $html );
		$this->assertMatchesRegularExpression( '#id="staff-listing-field-name-singular".*id="staff-listing-field-output".*type="submit"#s', $html );
	}

	public function test_a_site_without_a_stored_mode_is_shown_as_classic() {
		delete_option( Settings::OPTION );

		$html = $this->render_admin_page( 'options' );

		$this->assertStringContainsString( 'sslp-output-panel', $html );
		$this->assertStringNotContainsString( "checked='checked'", $html );
	}

	/**
	 * Save the settings used for the "before 3.0" page fixtures.
	 */
	private function use_fixture_settings() {
		update_option( '_staff_listing_custom_slug', 'team' );
		update_option( '_staff_listing_custom_name_plural', wp_slash( 'Our "Team"' ) );
		update_option( '_staff_listing_custom_name_singular', wp_slash( "O'Member" ) );
		update_option( '_staff_listing_custom_html', wp_slash( "[staff_loop]<div class=\"card\">C:\\Staff [staff-name]</div>[/staff_loop]" ) );
		update_option( '_staff_listing_custom_css', wp_slash( '.a:before { content: "\201C"; }' ) );
		update_option( '_staff_listing_write_external_css', 'no' );
	}

	/**
	 * Make a rendered admin page comparable with a fixture: no nonce or referer values, no sidebar.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	private function normalize_page( $html ) {
		$html = preg_replace( '#(name="staff-list-(?:options|template)" value=")[0-9a-f]{10}"#', '$1NONCE"', $html );
		// The referer field holds the request URI, which earlier tests can leave set.
		$html = preg_replace( '#(name="_wp_http_referer" value=")[^"]*"#', '$1"', $html );

		return preg_replace( '#<div class="sslp-sidebar sslp-column last">.*$#s', '', $html );
	}

	/**
	 * The fixtures are the pages as rendered by the code before this change, with the same
	 * settings (tests/phpunit/fixtures/settings/).
	 *
	 * @param string $name Fixture name.
	 * @return string
	 */
	private function page_fixture( $name ) {
		return file_get_contents( SSLP_TESTS_DIR . "/phpunit/fixtures/settings/$name-page-before-3.0.html" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	public function test_options_page_is_unchanged_apart_from_the_switch() {
		$this->use_fixture_settings();
		Settings::set_output( Settings::OUTPUT_UPDATED );

		$html = $this->normalize_page( $this->render_admin_page( 'options' ) );

		// The switch is the only addition: after the existing fields, before the Save button.
		$switch = '#<fieldset id="staff-listing-field-output" class="sslp-fieldset sslp-output-field">.*?</fieldset>(?=<p><input type="submit")#s';
		$this->assertSame( 1, preg_match( $switch, $html ) );
		$this->assertSame( $this->page_fixture( 'options' ), preg_replace( $switch, '', $html ) );
	}

	public function test_options_page_with_the_panel_is_unchanged_apart_from_the_panel() {
		$this->use_fixture_settings();
		Settings::set_output( Settings::OUTPUT_CLASSIC );

		$html = $this->normalize_page( $this->render_admin_page( 'options' ) );

		// The panel is the only addition: at the top of the form.
		$panel = '#(?<=<form method="post" action="">)<section class="sslp-output-panel".*?</section>#s';
		$this->assertSame( 1, preg_match( $panel, $html ) );
		$this->assertSame( $this->page_fixture( 'options' ), preg_replace( $panel, '', $html ) );
	}

	public function test_templates_page_is_unchanged() {
		$this->use_fixture_settings();

		$this->assertSame( $this->page_fixture( 'template' ), $this->normalize_page( $this->render_admin_page( 'template' ) ) );
	}

	public function test_templates_page_is_unchanged_without_sslp_settings() {
		$this->use_fixture_settings();
		delete_option( Settings::OPTION );

		$this->assertSame( $this->page_fixture( 'template' ), $this->normalize_page( $this->render_admin_page( 'template' ) ) );
	}

	public function data_posted_modes() {
		return array(
			'box checked'           => array( 'updated', 'classic', 'updated' ),
			'box unchecked'         => array( 'classic', 'updated', 'classic' ),
			'invalid keeps classic' => array( 'Updated', 'classic', 'classic' ),
			'invalid keeps updated' => array( 'modern', 'updated', 'updated' ),
			'missing keeps updated' => array( null, 'updated', 'updated' ),
			'missing keeps classic' => array( null, 'classic', 'classic' ),
			'array keeps the mode'  => array( array( 'updated' ), 'classic', 'classic' ),
		);
	}

	/**
	 * @dataProvider data_posted_modes
	 *
	 * @param mixed  $posted   Posted value, or null for none. The form sends 'classic' from the
	 *                         hidden field, then 'updated' if the box is checked (PHP keeps the last).
	 * @param string $current  Mode before saving.
	 * @param string $expected Mode after saving.
	 */
	public function test_options_page_saves_the_output_mode( $posted, $current, $expected ) {
		Settings::set_output( $current );
		$fields = array( 'staff-listing-slug' => 'team' );
		if ( null !== $posted ) {
			$fields['staff-listing-output'] = $posted;
		}
		$this->post_options_form( $fields );

		$this->render_admin_page( 'options' );

		$this->assertSame( $expected, Settings::output() );
		$this->assertSame( 'team', get_option( '_staff_listing_custom_slug' ) );
	}

	public function test_options_page_shows_the_saved_mode_right_after_saving() {
		Settings::set_output( Settings::OUTPUT_CLASSIC );
		$this->post_options_form( array( 'staff-listing-output' => 'updated' ) );

		$html = $this->render_admin_page( 'options' );

		$this->assertStringNotContainsString( 'sslp-output-panel', $html );
		$this->assertStringContainsString( "checked='checked'", $html );
	}

	public function test_options_page_does_not_save_the_mode_without_a_valid_nonce() {
		Settings::set_output( Settings::OUTPUT_CLASSIC );
		$_POST    = array(
			'staff-listing-output' => 'updated',
			'staff-list-options'   => 'invalid',
		);
		$_REQUEST = $_POST;

		try {
			$this->render_admin_page( 'options' );
			$this->fail( 'Expected wp_die().' );
		} catch ( WPDieException $e ) {
			$this->assertSame( Settings::OUTPUT_CLASSIC, Settings::output() );
		}
	}

	/*
	 * Hiding the panel.
	 */

	/**
	 * Follow the panel's "Hide this message" link: run the Options page's load handler.
	 *
	 * @param string $nonce Nonce in the link.
	 * @param array  $args  Query arguments; the link's by default.
	 * @return string|null Where the handler redirected to, or null if it didn't.
	 */
	private function follow_hide_link( $nonce, $args = null ) {
		$_GET     = null === $args ? array(
			'sslp-hide-output-panel' => '1',
			'_wpnonce'               => $nonce,
		) : $args;
		$_REQUEST = $_GET;

		// Stop at the redirect, before the handler's exit.
		add_filter(
			'wp_redirect',
			function ( $location ) {
				throw new SSLP_Test_Settings_Redirect( $location );
			}
		);

		try {
			$this->get_admin()->handle_hide_output_panel();
		} catch ( SSLP_Test_Settings_Redirect $redirect ) {
			return $redirect->getMessage();
		} finally {
			$_GET     = array();
			$_REQUEST = array();
		}

		return null;
	}

	private function panel_record( $user_id ) {
		return get_user_option( 'sslp_hidden_output_panel', $user_id );
	}

	public function test_hide_handler_runs_when_the_options_page_loads() {
		$admin = $this->get_admin();
		$admin->register_menu();
		$hooks = $this->get_private_property( $admin, 'page_hooks' );

		$this->assertSame( 10, has_action( 'load-' . $hooks[3], array( $admin, 'handle_hide_output_panel' ) ) );
	}

	public function test_hiding_the_panel_redirects_to_the_options_page_without_the_link_arguments() {
		Settings::set_output( Settings::OUTPUT_CLASSIC );

		$location = $this->follow_hide_link( wp_create_nonce( 'sslp-hide-output-panel' ) );

		$this->assertSame( admin_url( 'edit.php?post_type=staff-member&page=staff-member-options' ), $location );
		$this->assertSame( 'try-updated-3.0', $this->panel_record( get_current_user_id() ) );
	}

	public function test_hiding_the_panel_is_per_user_and_moves_the_switch_to_the_settings() {
		Settings::set_output( Settings::OUTPUT_CLASSIC );
		$this->follow_hide_link( wp_create_nonce( 'sslp-hide-output-panel' ) );

		$html = $this->render_admin_page( 'options' );

		$this->assertStringNotContainsString( 'sslp-output-panel', $html );
		$this->assertSame( 1, $this->count_switches( $html ) );
		$this->assertStringContainsString( 'id="staff-listing-field-output"', $html );
		$this->assertSame( Settings::OUTPUT_CLASSIC, Settings::output() );

		// Another user still sees it.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringContainsString( 'sslp-output-panel', $this->render_admin_page( 'options' ) );
	}

	public function test_hiding_the_panel_is_per_site() {
		global $wpdb;

		$this->follow_hide_link( wp_create_nonce( 'sslp-hide-output-panel' ) );

		// Stored as a user option, under this site's table prefix.
		$this->assertSame( 'try-updated-3.0', get_user_meta( get_current_user_id(), $wpdb->get_blog_prefix() . 'sslp_hidden_output_panel', true ) );
		$this->assertSame( '', get_user_meta( get_current_user_id(), 'sslp_hidden_output_panel', true ) );
	}

	public function test_the_hide_link_has_a_valid_nonce() {
		Settings::set_output( Settings::OUTPUT_CLASSIC );

		$html = $this->render_admin_page( 'options' );

		$this->assertSame( 1, preg_match( '#href="([^"]+)">Hide this message#', $html, $m ) );
		wp_parse_str( wp_parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $args );
		$this->assertSame( 'staff-member-options', $args['page'] );
		$this->assertSame( '1', $args['sslp-hide-output-panel'] );
		$this->assertSame( 1, wp_verify_nonce( $args['_wpnonce'], 'sslp-hide-output-panel' ) );
	}

	public function test_hiding_the_panel_needs_a_valid_nonce() {
		Settings::set_output( Settings::OUTPUT_CLASSIC );

		try {
			$this->follow_hide_link( 'invalid' );
			$this->fail( 'Expected wp_die().' );
		} catch ( WPDieException $e ) {
			$this->assertFalse( $this->panel_record( get_current_user_id() ) );
		}
	}

	public function test_hiding_the_panel_needs_the_options_page_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->follow_hide_link( wp_create_nonce( 'sslp-hide-output-panel' ) );

		$this->assertFalse( $this->panel_record( get_current_user_id() ) );
	}

	public function test_the_options_page_without_the_link_arguments_is_left_alone() {
		$this->assertNull( $this->follow_hide_link( '', array( 'page' => 'staff-member-options' ) ) );
		$this->assertFalse( $this->panel_record( get_current_user_id() ) );
	}

	public function test_saving_from_a_url_with_an_expired_hide_link_still_saves() {
		// A tab still on the old hide link's URL: the form posts there.
		$_GET = array(
			'sslp-hide-output-panel' => '1',
			'_wpnonce'               => 'expired',
		);
		$this->post_options_form( array( 'staff-listing-name-plural' => 'Team' ) );
		$_REQUEST = array_merge( $_GET, $_POST );

		$this->render_admin_page( 'options' );

		$this->assertSame( 'Team', get_option( '_staff_listing_custom_name_plural' ) );
	}

	public function test_a_new_panel_shows_again_after_an_older_one_was_hidden() {
		Settings::set_output( Settings::OUTPUT_CLASSIC );
		update_user_option( get_current_user_id(), 'sslp_hidden_output_panel', 'some-older-panel' );

		$this->assertStringContainsString( 'sslp-output-panel', $this->render_admin_page( 'options' ) );
	}

	/*
	 * The toggle script.
	 */

	public function test_toggle_script_loads_on_the_options_page_only() {
		$admin = $this->get_admin();
		$admin->register_menu();
		$hooks = $this->get_private_property( $admin, 'page_hooks' );

		foreach ( array( 0, 1, 2, 4 ) as $page ) {
			$admin->enqueue_scripts( $hooks[ $page ] );
			$this->assertFalse( wp_script_is( 'sslp-output-toggle' ), "Page $page" );
		}

		$admin->enqueue_scripts( $hooks[3] );
		$this->assertTrue( wp_script_is( 'sslp-output-toggle' ) );
		$this->assertTrue( wp_style_is( 'wp-components' ) );
		$this->assertSame( array( 'wp-element', 'wp-components' ), wp_scripts()->registered['sslp-output-toggle']->deps );
		$this->assertTrue( wp_script_is( 'simple-staff-list' ), 'The Options page still gets the admin script.' );
	}

	/*
	 * Uninstall.
	 */

	public function test_uninstall_deletes_the_settings_and_the_hidden_panel_records() {
		global $wpdb;
		Settings::set_output( Settings::OUTPUT_UPDATED );
		update_user_option( get_current_user_id(), 'sslp_hidden_output_panel', 'try-updated-3.0' );
		update_user_meta( get_current_user_id(), 'wp_2_sslp_hidden_output_panel', 'try-updated-3.0' );
		$this->assertNotSame( 'wp_2_', $wpdb->get_blog_prefix() );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'simple-staff-list/simple-staff-list.php' );
		}
		include SSLP_TESTS_PLUGIN_DIR . '/uninstall.php';

		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertFalse( get_user_option( 'sslp_hidden_output_panel', get_current_user_id() ) );
		// Other sites' records stay.
		$this->assertSame( 'try-updated-3.0', get_user_meta( get_current_user_id(), 'wp_2_sslp_hidden_output_panel', true ) );
	}
}

/**
 * Thrown from the wp_redirect filter, to stop at a redirect in tests.
 */
class SSLP_Test_Settings_Redirect extends Exception {}
