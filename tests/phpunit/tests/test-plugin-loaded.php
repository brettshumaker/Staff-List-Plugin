<?php
/**
 * The plugin loads and registers what it should.
 *
 * @package Simple_Staff_List
 */

/**
 * Plugin bootstrap tests.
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
}
