<?php
/**
 * The staff-member post type, the staff-member-group taxonomy and the public stylesheets.
 *
 * @package Simple_Staff_List
 */

/**
 * Post type and taxonomy tests.
 *
 * @group post-type
 */
class SSLP_Test_Post_Type extends SSLP_UnitTestCase {

	public function tear_down() {
		parent::tear_down();
		// Register them again with the (rolled back) default options and no test filters.
		$this->get_public()->staff_member_init();
		wp_dequeue_style( 'simple-staff-list' );
		wp_dequeue_style( 'staff-list-custom-css' );
		wp_deregister_style( 'staff-list-custom-css' );
	}

	/**
	 * Register the post type again, as on the next page load.
	 *
	 * @return WP_Post_Type
	 */
	private function reregister() {
		$this->get_public()->staff_member_init();
		return get_post_type_object( 'staff-member' );
	}

	public function test_post_type_settings() {
		$post_type = $this->reregister();

		$this->assertTrue( $post_type->public );
		$this->assertFalse( $post_type->exclude_from_search );
		$this->assertTrue( $post_type->publicly_queryable );
		$this->assertTrue( $post_type->show_ui );
		$this->assertTrue( $post_type->show_in_menu );
		$this->assertSame( 'staff-member', $post_type->query_var );
		$this->assertSame( 'page', $post_type->capability_type );
		$this->assertTrue( $post_type->has_archive );
		$this->assertFalse( $post_type->hierarchical );
		$this->assertSame( 100, $post_type->menu_position );
		$this->assertSame( 'dashicons-groups', $post_type->menu_icon );
		$this->assertSame( 'staff-members', $post_type->rewrite['slug'] );
		$this->assertFalse( $post_type->rewrite['with_front'] );
		$this->assertFalse( $post_type->show_in_rest );
		$this->assertTrue( post_type_supports( 'staff-member', 'title' ) );
		$this->assertTrue( post_type_supports( 'staff-member', 'thumbnail' ) );
		$this->assertTrue( post_type_supports( 'staff-member', 'excerpt' ) );
		$this->assertFalse( post_type_supports( 'staff-member', 'editor' ) );
	}

	public function test_labels() {
		$labels = $this->reregister()->labels;

		$this->assertSame( 'Staff Members', $labels->name );
		$this->assertSame( 'Staff Member', $labels->singular_name );
		$this->assertSame( 'Add New Staff Member', $labels->add_new_item );
		$this->assertSame( 'All Staff Members', $labels->all_items );
		$this->assertSame( 'Staff Members', $labels->menu_name );
		$this->assertSame( 'Staff Photo', $labels->featured_image );
		$this->assertSame( 'Set Staff Photo', $labels->set_featured_image );
	}

	public function test_custom_slug_and_names_from_the_options_page() {
		update_option( '_staff_listing_custom_slug', 'our-team' );
		update_option( '_staff_listing_custom_name_singular', 'Team <b>Member</b>' );
		update_option( '_staff_listing_custom_name_plural', 'Team & Friends' );

		$post_type = $this->reregister();

		$this->assertSame( 'our-team', $post_type->rewrite['slug'] );
		$this->assertSame( 'Team &lt;b&gt;Member&lt;/b&gt;', $post_type->labels->singular_name );
		$this->assertSame( 'Team &amp; Friends', $post_type->labels->name );
	}

	public function test_empty_custom_options_fall_back_to_the_defaults() {
		update_option( '_staff_listing_custom_slug', '' );
		update_option( '_staff_listing_custom_name_singular', '' );
		delete_option( '_staff_listing_custom_name_plural' );

		$post_type = $this->reregister();

		$this->assertSame( 'staff-members', $post_type->rewrite['slug'] );
		$this->assertSame( 'Staff Member', $post_type->labels->singular_name );
		$this->assertSame( 'Staff Members', $post_type->labels->name );
	}

	public function test_archive_can_be_turned_off() {
		add_filter( 'sslp_enable_staff_member_archive', '__return_false' );

		$this->assertFalse( $this->reregister()->has_archive );
	}

	public function test_staff_members_can_be_left_out_of_search() {
		add_filter( 'sslp_exclude_staff_member_from_search', '__return_true' );

		$this->assertTrue( $this->reregister()->exclude_from_search );
	}

	public function test_staff_members_appear_in_search() {
		$jane = $this->create_staff_member( array( 'name' => 'Zebediah Unique' ) );

		$this->go_to( home_url( '/?s=Zebediah' ) );

		$this->assertSame( array( $jane ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_staff_member_archive_and_single_urls() {
		$this->use_pretty_permalinks();
		$jane = $this->create_staff_member( array( 'name' => 'Jane Doe' ) );

		$this->assertSame( 'http://example.org/staff-members/', get_post_type_archive_link( 'staff-member' ) );
		$this->assertSame( 'http://example.org/staff-members/jane-doe/', get_permalink( $jane ) );

		$this->go_to( get_permalink( $jane ) );
		$this->assertTrue( is_singular( 'staff-member' ) );

		$this->go_to( get_post_type_archive_link( 'staff-member' ) );
		$this->assertTrue( is_post_type_archive( 'staff-member' ) );
	}

	public function test_group_taxonomy_settings() {
		$taxonomy = get_taxonomy( 'staff-member-group' );

		$this->assertSame( array( 'staff-member' ), $taxonomy->object_type );
		$this->assertTrue( $taxonomy->hierarchical );
		$this->assertTrue( $taxonomy->show_ui );
		$this->assertSame( 'staff-member-group', $taxonomy->query_var );
		$this->assertSame( 'group', $taxonomy->rewrite['slug'] );
		$this->assertSame( 'Groups', $taxonomy->labels->name );
		$this->assertSame( 'Group', $taxonomy->labels->singular_name );
		$this->assertSame( 'Add New Group', $taxonomy->labels->add_new_item );
	}

	public function test_group_archive_url() {
		$this->use_pretty_permalinks();
		$term_id = $this->get_or_create_group( 'Leadership' );

		$this->assertSame( 'http://example.org/group/leadership/', get_term_link( $term_id, 'staff-member-group' ) );
	}

	/*
	 * Front-end stylesheets.
	 */

	public function test_public_stylesheet_is_always_loaded() {
		update_option( '_staff_listing_write_external_css', 'no' );

		$this->get_public()->enqueue_styles();

		$this->assertTrue( wp_style_is( 'simple-staff-list' ) );
		$this->assertStringEndsWith( '/public/css/simple-staff-list-public.css', wp_styles()->registered['simple-staff-list']->src );
		$this->assertSame( $this->plugin_version(), wp_styles()->registered['simple-staff-list']->ver );
		$this->assertFalse( wp_style_is( 'staff-list-custom-css' ) );
	}

	public function test_theme_css_file_is_loaded_when_external_css_is_on() {
		update_option( '_staff_listing_write_external_css', 'yes' );

		$this->get_public()->enqueue_styles();

		$this->assertTrue( wp_style_is( 'staff-list-custom-css' ) );
		$this->assertSame( get_stylesheet_directory_uri() . '/simple-staff-list-custom.css', wp_styles()->registered['staff-list-custom-css']->src );
	}

	public function test_theme_css_file_is_not_loaded_for_other_option_values() {
		update_option( '_staff_listing_write_external_css', 'on' );

		$this->get_public()->enqueue_styles();

		$this->assertFalse( wp_style_is( 'staff-list-custom-css' ) );
	}
}
