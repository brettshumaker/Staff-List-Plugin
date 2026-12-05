<?php
/**
 * Slash handling: settings with quotes, apostrophes, backslashes and CSS escapes, from 2.2.8
 * databases to 3.0 and back.
 *
 * The fixtures in tests/phpunit/fixtures/slash-handling/ were recorded on 2.2.8 (see
 * tests/phpunit/recorders/). Each holds a database state built by 2.2.8's own code, what 2.2.8
 * stored, and what it showed. They are never regenerated.
 *
 * @package Simple_Staff_List
 */

use SimpleStaffList\Settings;

require_once SSLP_TESTS_DIR . '/phpunit/includes/trait-sslp-slash-states.php';

/**
 * Slash handling tests.
 *
 * @group settings
 * @group slashes
 */
class SSLP_Test_Slash_Handling extends SSLP_UnitTestCase {
	use SSLP_Slash_States;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	/**
	 * The rewrite rules added by post types, from before the test.
	 *
	 * @var array
	 */
	private $extra_rules_top;

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->remove_slash_css_file();
		$this->extra_rules_top = $GLOBALS['wp_rewrite']->extra_rules_top;
	}

	public function tear_down() {
		$this->remove_slash_css_file();

		// Registering the post type with these tests' slugs adds archive rules that stay in
		// $wp_rewrite, and slugs with an entity (&#039;) make rules other tests can't match.
		// Restore the rules, and register the post type again with the default settings.
		$GLOBALS['wp_rewrite']->extra_rules_top = $this->extra_rules_top;
		parent::tear_down();
		$this->get_public()->staff_member_init();
		$GLOBALS['wp_rewrite']->extra_rules_top = $this->extra_rules_top;
	}

	/*
	 * Helpers.
	 */

	public function data_states() {
		$data = array();
		foreach ( array_keys( self::slash_states() ) as $state ) {
			$data[ $state ] = array( $state );
		}

		return $data;
	}

	/**
	 * A state as 2.2.8 recorded it.
	 *
	 * @param string $state State name.
	 * @return array
	 */
	private function fixture( $state ) {
		$fixture = json_decode( file_get_contents( SSLP_TESTS_DIR . "/phpunit/fixtures/slash-handling/$state.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertIsArray( $fixture );

		return $fixture;
	}

	/**
	 * Store old options and the theme file directly, as 2.2.x does (nothing is copied into
	 * sslp_settings).
	 *
	 * @param array $stored 'options' and 'theme_file', as in a fixture.
	 */
	private function store_outside_the_plugin( $stored ) {
		global $wpdb;

		foreach ( $stored['options'] as $option => $value ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $option ) );
			if ( false !== $value ) {
				$wpdb->insert(
					$wpdb->options,
					array(
						'option_name'  => $option,
						'option_value' => maybe_serialize( $value ),
						'autoload'     => 'on',
					)
				);
			}
		}
		wp_cache_flush();

		$this->remove_slash_css_file();
		if ( null !== $stored['theme_file'] ) {
			file_put_contents( $this->slash_css_file(), $stored['theme_file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Put the database in a recorded 2.2.8 state: its options as 2.2.8 stored them, its theme
	 * file, a stored version of 2.2.8, staff members, and no sslp_settings.
	 *
	 * @param string $state State name.
	 */
	private function use_2_2_8_state( $state ) {
		$this->use_pretty_permalinks();
		$this->store_outside_the_plugin( $this->fixture( $state )['stored'] );
		update_option( '_simple_staff_list_version', '2.2.8' );
		delete_option( Settings::OPTION );
		$this->add_slash_staff();
	}

	/**
	 * Run the upgrade as the 3.0 release will.
	 */
	private function upgrade_to_3_0() {
		( new Simple_Staff_List_Upgrader( '3.0.0' ) )->maybe_upgrade();
	}

	/**
	 * What 2.2.8 showed, with the intended changes: the post type names and slug use the
	 * unslashed values (2.2.8 used the stored, slashed ones), and a slug whose staff URLs never
	 * worked is replaced by a working one.
	 *
	 * @param string $state State name.
	 * @return array
	 */
	private function expected_output( $state ) {
		$fixture  = $this->fixture( $state );
		$expected = $fixture['output'];
		$stored   = $fixture['stored']['options'];
		$read     = $fixture['read_by_2_2_8'];

		foreach ( array( '_staff_listing_custom_name_plural', '_staff_listing_custom_name_singular' ) as $option ) {
			foreach ( $expected['labels'] as $label => $value ) {
				if ( is_string( $value ) ) {
					$expected['labels'][ $label ] = str_replace( esc_html( $stored[ $option ] ), esc_html( $read[ $option ] ), $value );
				}
			}
		}
		$expected['rewrite-slug'] = esc_html( $read['_staff_listing_custom_slug'] );

		// The slug URL fix: this slug's staff URLs never worked (its apostrophe became &#039;,
		// whose "#" broke the rewrite rules), so a working slug is used and shown instead.
		if ( "staff's-\"list\"\\dir" === $read['_staff_listing_custom_slug'] ) {
			$expected['rewrite-slug'] = 'staffs-listdir';
			$expected['options-page'] = str_replace(
				'The current URL is: http://example.org/staff&#039;s-&quot;list&quot;\\dir/</p>',
				'The current URL is: http://example.org/staffs-listdir/</p>',
				$expected['options-page'],
				$replaced
			);
			$this->assertSame( 1, $replaced );
		}

		return $expected;
	}

	/**
	 * Check that everything the settings affect matches what 2.2.8 showed (expected_output()).
	 *
	 * The fixtures were recorded on one WordPress version, and WordPress adds post type labels
	 * over time (6.6 added template_name), so only the labels both versions have are compared.
	 *
	 * @param string $state State name.
	 */
	private function assert_output_matches_2_2_8( $state ) {
		$expected = $this->expected_output( $state );
		$actual   = $this->capture_output();

		foreach ( array( 'name', 'singular_name', 'name_admin_bar' ) as $label ) {
			$this->assertArrayHasKey( $label, $actual['labels'] );
			$this->assertArrayHasKey( $label, $expected['labels'] );
		}
		$expected['labels'] = array_intersect_key( $expected['labels'], $actual['labels'] );
		$actual['labels']   = array_intersect_key( $actual['labels'], $expected['labels'] );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Everything the settings affect, with the output switch (3.0's only addition to the Options
	 * page) taken out.
	 *
	 * @return array
	 */
	private function capture_output() {
		$output = $this->capture_slash_output();

		$output['options-page'] = preg_replace(
			array(
				'#(?<=<form method="post" action="">)<section class="sslp-output-panel".*?</section>#s',
				'#<fieldset id="staff-listing-field-output" class="sslp-fieldset sslp-output-field">.*?</fieldset>(?=<p><input type="submit")#s',
			),
			'',
			$output['options-page'],
			1,
			$count
		);
		$this->assertSame( 1, $count, 'The output switch is on the Options page.' );

		return $output;
	}

	/**
	 * The real values 2.2.8 read from a state's text settings, in sslp_settings form.
	 *
	 * @param string $state State name.
	 * @return array
	 */
	private function real_values( $state ) {
		$read   = $this->fixture( $state )['read_by_2_2_8'];
		$values = array();
		foreach ( Settings::TEXT_SETTINGS as $key ) {
			$values[ $key ] = $read[ Settings::LEGACY_OPTIONS[ $key ] ];
		}

		return $values;
	}

	/**
	 * sslp_settings' text settings.
	 *
	 * @return array
	 */
	private function stored_text_settings() {
		$settings = get_option( Settings::OPTION );
		$values   = array();
		foreach ( Settings::TEXT_SETTINGS as $key ) {
			$values[ $key ] = isset( $settings[ $key ] ) ? $settings[ $key ] : null;
		}

		return $values;
	}

	/*
	 * Upgrading a 2.2.8 database.
	 */

	/**
	 * Front-end requests before the upgrade has run on admin_init read the old options.
	 *
	 * @dataProvider data_states
	 *
	 * @param string $state State name.
	 */
	public function test_before_the_upgrade_the_output_matches_2_2_8( $state ) {
		$this->use_2_2_8_state( $state );

		$this->assert_output_matches_2_2_8( $state );
		$this->assertFalse( get_option( Settings::OPTION ) );
	}

	/**
	 * @dataProvider data_states
	 *
	 * @param string $state State name.
	 */
	public function test_after_the_upgrade_the_output_matches_2_2_8( $state ) {
		$this->use_2_2_8_state( $state );

		$this->upgrade_to_3_0();

		$this->assert_output_matches_2_2_8( $state );
	}

	/**
	 * @dataProvider data_states
	 *
	 * @param string $state State name.
	 */
	public function test_the_upgrade_stores_the_values_2_2_8_read( $state ) {
		$this->use_2_2_8_state( $state );

		$this->upgrade_to_3_0();

		$this->assertSame( $this->real_values( $state ), $this->stored_text_settings() );
	}

	/**
	 * @dataProvider data_states
	 *
	 * @param string $state State name.
	 */
	public function test_the_upgrade_leaves_the_old_options_and_the_theme_file_alone( $state ) {
		$this->use_2_2_8_state( $state );

		$this->upgrade_to_3_0();

		$this->assertSame( $this->fixture( $state )['stored'], $this->stored_slash_values() );
	}

	/**
	 * @dataProvider data_states
	 *
	 * @param string $state State name.
	 */
	public function test_settings_are_read_unslashed_before_and_after_the_upgrade( $state ) {
		$this->use_2_2_8_state( $state );
		$expected = $this->real_values( $state );

		$before = array();
		foreach ( Settings::TEXT_SETTINGS as $key ) {
			$before[ $key ] = Settings::get( $key );
		}
		$this->upgrade_to_3_0();
		$after = array();
		foreach ( Settings::TEXT_SETTINGS as $key ) {
			$after[ $key ] = Settings::get( $key );
		}

		$this->assertSame( $expected, $before );
		$this->assertSame( $expected, $after );
	}

	/**
	 * @dataProvider data_states
	 *
	 * @param string $state State name.
	 */
	public function test_the_upgrade_is_idempotent( $state ) {
		$this->use_2_2_8_state( $state );
		$this->upgrade_to_3_0();
		$settings = get_option( Settings::OPTION );
		$stored   = $this->stored_slash_values();

		update_option( '_simple_staff_list_version', '2.2.8' );
		$this->upgrade_to_3_0();
		( new Settings() )->sync_legacy_options();

		$this->assertSame( $settings, get_option( Settings::OPTION ) );
		$this->assertSame( $stored, $this->stored_slash_values() );
		$this->assert_output_matches_2_2_8( $state );
	}

	/**
	 * sslp_settings written by 3.0 code from before this change held the slug and names slashed.
	 */
	public function test_slashed_names_from_earlier_3_0_code_are_unslashed() {
		$this->use_2_2_8_state( 'saved-on-the-forms' );
		$stored = $this->fixture( 'saved-on-the-forms' )['stored']['options'];
		update_option(
			Settings::OPTION,
			array(
				'output'        => 'classic',
				'slug'          => $stored['_staff_listing_custom_slug'],
				'name_singular' => $stored['_staff_listing_custom_name_singular'],
				'name_plural'   => $stored['_staff_listing_custom_name_plural'],
			)
		);

		$this->upgrade_to_3_0();

		$this->assertSame( $this->real_values( 'saved-on-the-forms' ), $this->stored_text_settings() );

		// The admin_init sync does the same where the upgrade already ran.
		update_option( Settings::OPTION, array_merge( get_option( Settings::OPTION ), array( 'name_plural' => $stored['_staff_listing_custom_name_plural'] ) ) );
		( new Settings() )->sync_legacy_options();

		$this->assertSame( $this->real_values( 'saved-on-the-forms' ), $this->stored_text_settings() );
	}

	/*
	 * The same steps on 3.0: the activator, the Templates page and the Options page.
	 */

	/**
	 * The old options get exactly what 2.2.8 stored, so a rollback to 2.2.x reads them as before.
	 *
	 * @dataProvider data_states
	 *
	 * @param string $state State name.
	 */
	public function test_saving_on_3_0_stores_what_2_2_8_stored( $state ) {
		$this->use_pretty_permalinks();
		foreach ( self::slash_states()[ $state ] as $step ) {
			$this->run_slash_step( $step );
		}
		$this->add_slash_staff();

		$this->assertSame( $this->fixture( $state )['stored'], $this->stored_slash_values() );
		$this->assertSame( $this->real_values( $state ), $this->stored_text_settings() );
		$this->assert_output_matches_2_2_8( $state );
	}

	/**
	 * After a rollback, 2.2.x reads each old option with stripslashes_deep(), and gets the value
	 * typed into the form.
	 */
	public function test_values_saved_on_3_0_read_back_on_2_2_x_as_typed() {
		$template = "[staff_loop]<p class=\"x\">It's C:\\new \\\\ \\' \\\"</p>[/staff_loop]";
		$css      = '.a:before { content: "\\201C" \'\\\'\' "\\\\"; }';
		$names    = array(
			'staff-listing-slug'          => "o'team\\x",
			'staff-listing-name-singular' => "O'Member \"Lead\" \\ \\'",
			'staff-listing-name-plural'   => 'Our "Team" \\\\',
		);

		$this->post_slash_form(
			'template',
			array(
				'staff-listing-html' => $template,
				'staff-listing-css'  => $css,
			),
			false
		);
		$this->post_slash_form( 'options', $names, false );

		$typed = array(
			'_staff_listing_custom_html'          => $template,
			'_staff_listing_custom_css'           => $css,
			'_staff_listing_custom_slug'          => $names['staff-listing-slug'],
			'_staff_listing_custom_name_singular' => $names['staff-listing-name-singular'],
			'_staff_listing_custom_name_plural'   => $names['staff-listing-name-plural'],
		);
		foreach ( $typed as $option => $value ) {
			$this->assertSame( $value, stripslashes_deep( get_option( $option ) ), $option );
			$key = array_search( $option, Settings::LEGACY_OPTIONS, true );
			$this->assertSame( $value, Settings::get( $key ), $key );
			$this->assertSame( $value, get_option( Settings::OPTION )[ $key ], $key );
		}
	}

	/**
	 * For users without unfiltered_html, 2.2.8 stored addslashes( wp_kses_post( stripslashes( $_POST ) ) ).
	 * How kses rewrites quoted attributes depends on the WordPress version, so this is compared
	 * with that formula on the running version rather than with a recording.
	 */
	public function test_a_template_saved_without_unfiltered_html_is_filtered_unslashed() {
		$template = "[staff_loop]<div class=\"card\" data-team='a \"b\"' title=\"O'Neil \\ x\">It's [staff-name]</div><script>alert('x')</script>[/staff_loop]";

		$this->post_slash_form( 'template', array( 'staff-listing-html' => $template ), true );

		$this->assertSame( wp_slash( wp_kses_post( $template ) ), get_option( '_staff_listing_custom_html' ) );
		$this->assertSame( wp_kses_post( $template ), get_option( Settings::OPTION )['template'] );
		$this->assertStringNotContainsString( '<script>', get_option( Settings::OPTION )['template'] );
	}

	/**
	 * Saving the pages again without changes keeps every value: nothing gains or loses a slash.
	 * (The activator's defaults are stored unslashed; saved through a page they're stored
	 * slashed, as 2.2.8 does, which reads the same.)
	 *
	 * @dataProvider data_states
	 *
	 * @param string $state State name.
	 */
	public function test_saving_the_pages_unchanged_keeps_every_value( $state ) {
		$this->use_2_2_8_state( $state );
		$this->upgrade_to_3_0();
		$stored   = $this->stored_slash_values();
		$settings = get_option( Settings::OPTION );

		$options_page   = $this->render_admin_page( 'options' );
		$templates_page = $this->render_admin_page( 'template' );
		$this->post_slash_form(
			'options',
			array(
				'staff-listing-slug'          => $this->field_value( $options_page, 'staff-listing-slug' ),
				'staff-listing-name-singular' => $this->field_value( $options_page, 'staff-listing-name-singular' ),
				'staff-listing-name-plural'   => $this->field_value( $options_page, 'staff-listing-name-plural' ),
			),
			false
		);
		$template_fields = array(
			'staff-listing-html' => $this->textarea_value( $templates_page, 'staff-listing-html' ),
			'staff-listing-css'  => $this->textarea_value( $templates_page, 'staff-listing-css' ),
		);
		if ( 'yes' === $stored['options']['_staff_listing_write_external_css'] ) {
			$template_fields['write-external-css'] = 'yes';
		}
		$this->post_slash_form( 'template', $template_fields, false );

		$after = $this->stored_slash_values();
		$this->assertSame( $stored['theme_file'], $after['theme_file'] );
		$this->assertSame( stripslashes_deep( $stored['options'] ), stripslashes_deep( $after['options'] ) );
		foreach ( Settings::TEXT_SETTINGS as $key ) {
			$this->assertSame( wp_slash( Settings::get( $key ) ), $after['options'][ Settings::LEGACY_OPTIONS[ $key ] ], $key );
		}
		$this->assertSame( $settings, get_option( Settings::OPTION ) );
	}

	/**
	 * A text field's value, as the browser would send it.
	 *
	 * @param string $html Page.
	 * @param string $name Field name.
	 * @return string
	 */
	private function field_value( $html, $name ) {
		$this->assertSame( 1, preg_match( '#<input type="text" name="' . $name . '" value="([^"]*)"#', $html, $match ), $name );

		return html_entity_decode( $match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * A textarea's value, as the browser would send it.
	 *
	 * @param string $html Page.
	 * @param string $name Field name.
	 * @return string
	 */
	private function textarea_value( $html, $name ) {
		$this->assertSame( 1, preg_match( '#<textarea[^>]* name="' . $name . '"[^>]*>(.*?)</textarea>#s', $html, $match ), $name );

		return html_entity_decode( $match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/*
	 * Rolling back to 2.2.x and updating again.
	 */

	public function test_changes_made_on_2_2_x_are_read_unslashed_after_updating_again() {
		$this->use_2_2_8_state( 'saved-on-the-forms' );
		$this->upgrade_to_3_0();

		// Back on 2.2.x, the site saves other settings (stored by 2.2.8 in another recorded
		// state), then updates to 3.0 again. The stored version is still 3.0.0, so no upgrade
		// step runs; the old options are read until admin_init copies them.
		$this->store_outside_the_plugin( $this->fixture( 'saved-with-external-css' )['stored'] );
		$this->upgrade_to_3_0();

		$this->assertSame( $this->real_values( 'saved-with-external-css' ), array_map( array( Settings::class, 'get' ), array_combine( Settings::TEXT_SETTINGS, Settings::TEXT_SETTINGS ) ) );
		$this->assert_output_matches_2_2_8( 'saved-with-external-css' );

		( new Settings() )->sync_legacy_options();

		$this->assertSame( $this->real_values( 'saved-with-external-css' ), $this->stored_text_settings() );
		$this->assertSame( 'external', get_option( Settings::OPTION )['css_output'] );
		$this->assertSame( $this->fixture( 'saved-with-external-css' )['stored'], $this->stored_slash_values() );
	}

	/*
	 * The fix: names and the slug with quotes or apostrophes showed a stray backslash.
	 */

	public function test_post_type_names_and_slug_have_no_stray_backslashes() {
		$this->post_slash_form(
			'options',
			array(
				'staff-listing-slug'          => "o'team",
				'staff-listing-name-singular' => "O'Member",
				'staff-listing-name-plural'   => 'Our "Team"',
			),
			false
		);

		$this->get_public()->staff_member_init();
		$labels = get_post_type_object( 'staff-member' )->labels;

		$this->assertSame( 'Our &quot;Team&quot;', $labels->name );
		$this->assertSame( 'O&#039;Member', $labels->singular_name );
		$this->assertSame( 'O&#039;Member', $labels->name_admin_bar );
		// The slug's own URLs can't work (see test-slug-urls.php), so a working slug is used.
		$this->assertSame( 'oteam', get_post_type_object( 'staff-member' )->rewrite['slug'] );
	}

	public function test_the_archive_title_has_no_stray_backslashes() {
		update_option( '_staff_listing_custom_slug', 'our-team' );
		update_option( '_staff_listing_custom_name_plural', wp_slash( "Our Team's \"Best\"" ) );
		$this->use_pretty_permalinks();
		$this->add_slash_staff();

		$this->go_to( get_post_type_archive_link( 'staff-member' ) );

		$this->assertTrue( is_post_type_archive( 'staff-member' ) );
		$this->assertSame( 'Our Team&#039;s &quot;Best&quot;', post_type_archive_title( '', false ) );
	}

	/*
	 * Settings::get() and Settings::save().
	 */

	public function test_save_writes_the_old_option_slashed_and_sslp_settings_unslashed() {
		$this->assertTrue( Settings::save( 'name_plural', 'Our "Team" \\ ' ) );

		$this->assertSame( 'Our \\"Team\\" \\\\ ', get_option( '_staff_listing_custom_name_plural' ) );
		$this->assertSame( 'Our "Team" \\ ', get_option( Settings::OPTION )['name_plural'] );
		$this->assertSame( 'Our "Team" \\ ', Settings::get( 'name_plural' ) );
		$this->assertSame( 'Our \\"Team\\" \\\\ ', Settings::legacy_value( 'name_plural' ) );
	}

	public function test_save_only_takes_text_settings() {
		$this->assertFalse( Settings::save( 'css_output', 'yes' ) );
		$this->assertFalse( Settings::save( 'output', 'updated' ) );
		$this->assertNotSame( 'yes', get_option( '_staff_listing_write_external_css' ) );
	}

	public function test_save_stores_false_as_an_empty_string_as_before() {
		Settings::save( 'css', false );

		$this->assertSame( '', get_option( '_staff_listing_custom_css' ) );
	}

	public function test_get_falls_back_to_sslp_settings_and_then_false() {
		Settings::save( 'name_singular', "O'Member \\" );
		$this->change_option_outside_the_plugin( '_staff_listing_custom_name_singular' );

		$this->assertSame( "O'Member \\", Settings::get( 'name_singular' ) );
		$this->assertSame( "O\\'Member \\\\", Settings::legacy_value( 'name_singular' ) );

		$settings = get_option( Settings::OPTION );
		unset( $settings['name_singular'] );
		update_option( Settings::OPTION, $settings );

		$this->assertFalse( Settings::get( 'name_singular' ) );
		$this->assertFalse( Settings::get( 'not-a-setting' ) );
	}

	/**
	 * Delete an option directly, as 2.2.x's code would (nothing is copied into sslp_settings).
	 *
	 * @param string $option Option name.
	 */
	private function change_option_outside_the_plugin( $option ) {
		global $wpdb;

		$wpdb->delete( $wpdb->options, array( 'option_name' => $option ) );
		wp_cache_flush();
	}
}
