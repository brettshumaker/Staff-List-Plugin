<?php
/**
 * Staff member edit screen, list table, admin menu and admin assets.
 *
 * @package Simple_Staff_List
 */

/**
 * Admin screen tests.
 *
 * @group admin
 */
class SSLP_Test_Admin_Screens extends SSLP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		global $wp_meta_boxes, $submenu, $_registered_pages, $_parent_pages;
		$wp_meta_boxes     = array();
		$submenu           = array();
		$_registered_pages = array();
		$_parent_pages     = array();
		set_current_screen( 'front' );
		wp_dequeue_style( 'simple-staff-list' );
		wp_dequeue_script( 'simple-staff-list' );
		parent::tear_down();
	}

	/**
	 * Run a callback with $post set to a staff member and capture its output.
	 *
	 * @param int      $post_id  Post ID.
	 * @param callable $callback Callback.
	 * @return string
	 */
	private function output_for_post( $post_id, $callback ) {
		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );
		ob_start();
		call_user_func( $callback );
		$output = ob_get_clean();
		wp_reset_postdata();
		return $output;
	}

	/*
	 * Meta boxes.
	 */

	public function test_registers_the_info_and_bio_meta_boxes() {
		global $wp_meta_boxes;

		$this->get_admin()->staff_member_add_meta_boxes();

		$boxes = $wp_meta_boxes['staff-member']['normal']['high'];
		$this->assertSame( array( 'staff-member-info', 'staff-member-bio' ), array_keys( $boxes ) );
		$this->assertSame( 'Staff Member Info', $boxes['staff-member-info']['title'] );
		$this->assertSame( 'Staff Member Bio', $boxes['staff-member-bio']['title'] );
	}

	public function test_info_meta_box_shows_saved_values_escaped() {
		$id    = $this->create_staff_member(
			array(
				'position' => 'Lead "A" <b>',
				'email'    => 'jane@example.com',
				'phone'    => '555-1234',
				'facebook' => 'https://facebook.com/jane',
				'twitter'  => 'jane',
			)
		);
		$admin = $this->get_admin();

		$output = $this->output_for_post( $id, array( $admin, 'staff_member_info_meta_box' ) );

		$this->assertStringContainsString( 'value="Lead &quot;A&quot; &lt;b&gt;"', $output );
		$this->assertMatchesRegularExpression( '#<input type="email"\s+name="_staff_member_email"\s+id="_staff_member_email"\s+placeholder="Staff Member&\#039;s Email"\s+value="jane@example.com"/>#', $output );
		$this->assertMatchesRegularExpression( '#<input type="tel"\s+name="_staff_member_phone"[^>]*value="555-1234"/>#', $output );
		$this->assertMatchesRegularExpression( '#<input type="text"\s+inputmode="url"\s+name="_staff_member_fb"[^>]*value="https://facebook.com/jane"/>#', $output );
		$this->assertMatchesRegularExpression( '#<input type="text"\s+name="_staff_member_tw"[^>]*value="jane"/>#', $output );
	}

	public function test_info_meta_box_for_a_new_staff_member_has_empty_fields() {
		$id    = $this->create_staff_member();
		$admin = $this->get_admin();

		$output = $this->output_for_post( $id, array( $admin, 'staff_member_info_meta_box' ) );

		$this->assertSame( 5, substr_count( $output, 'value=""' ) );
		$this->assertStringContainsString( '<input type="email"', $output );
	}

	public function test_info_meta_box_uses_a_text_field_for_an_invalid_saved_email() {
		$id    = $this->create_staff_member( array( 'email' => 'not-an-email' ) );
		$admin = $this->get_admin();

		$output = $this->output_for_post( $id, array( $admin, 'staff_member_info_meta_box' ) );

		$this->assertMatchesRegularExpression( '#<input type="text"\s+name="_staff_member_email"[^>]*value="not-an-email"/>#', $output );
	}

	public function test_info_meta_box_adds_https_to_an_old_facebook_url_without_a_scheme() {
		$id    = $this->create_staff_member( array( 'facebook' => 'facebook.com/jane' ) );
		$admin = $this->get_admin();

		$output = $this->output_for_post( $id, array( $admin, 'staff_member_info_meta_box' ) );

		$this->assertMatchesRegularExpression( '#name="_staff_member_fb"[^>]*value="https://facebook.com/jane"#', $output );
	}

	public function test_info_meta_box_fires_the_after_fields_action() {
		$id    = $this->create_staff_member();
		$admin = $this->get_admin();
		add_action(
			'sslp_after_staff_member_admin_fields',
			function ( $post_id ) {
				echo '<input name="extra" data-id="' . (int) $post_id . '">';
			}
		);

		$output = $this->output_for_post( $id, array( $admin, 'staff_member_info_meta_box' ) );

		$this->assertMatchesRegularExpression( '#value="[^"]*"/>\s*</label>\s*<input name="extra" data-id="' . $id . '">\s*</div>#', $output );
	}

	public function test_bio_meta_box_has_the_editor_and_the_nonce() {
		$id    = $this->create_staff_member( array( 'bio' => '<p>Hello & welcome</p>' ) );
		$admin = $this->get_admin();

		$output = $this->output_for_post( $id, array( $admin, 'staff_member_bio_meta_box' ) );

		$this->assertMatchesRegularExpression( '#<textarea[^>]*name="_staff_member_bio"[^>]*id="_staff_member_bio"[^>]*>#', $output );
		// Without a browser, WordPress shows the Text editor, which doesn't encode the content
		// (only "</textarea" is). The Visual editor would encode it.
		$this->assertStringContainsString( 'id="_staff_member_bio"><p>Hello & welcome</p></textarea>', $output );
		$this->assertStringContainsString( '<p class="sslp-note">**Note: HTML is allowed.</p>', $output );
		$this->assertMatchesRegularExpression( '#<input type="hidden" id="sslp_add_edit_staff_member_noncename" name="sslp_add_edit_staff_member_noncename" value="([0-9a-f]+)"#', $output );

		preg_match( '#name="sslp_add_edit_staff_member_noncename" value="([0-9a-f]+)"#', $output, $m );
		$this->assertSame( 1, wp_verify_nonce( $m[1], 'sslp_post_nonce' ) );
	}

	public function test_hides_the_excerpt_box_by_default_on_the_staff_member_screen() {
		$admin = $this->get_admin();

		$this->assertSame( array( 'postexcerpt' ), $admin->hide_meta_boxes( array( 'slugdiv', 'trackbacksdiv' ), WP_Screen::get( 'staff-member' ) ) );
		$this->assertSame( array( 'slugdiv' ), $admin->hide_meta_boxes( array( 'slugdiv' ), WP_Screen::get( 'post' ) ) );
	}

	public function test_title_placeholder_on_the_staff_member_screen() {
		$admin = $this->get_admin();

		set_current_screen( 'staff-member' );
		$this->assertSame( 'Staff Name', $admin->staff_member_change_title( 'Add title' ) );

		set_current_screen( 'post' );
		$this->assertSame( 'Add title', $admin->staff_member_change_title( 'Add title' ) );
	}

	public function test_adds_featured_image_support_for_staff_members() {
		$this->get_admin()->add_featured_image_support();

		$this->assertTrue( current_theme_supports( 'post-thumbnails', 'staff-member' ) );
	}

	/*
	 * Staff list table.
	 */

	public function test_list_table_columns() {
		$this->assertSame(
			array(
				'cb'                  => '<input type="checkbox" />',
				'id'                  => 'Staff ID',
				'title'               => 'Name',
				'photo'               => 'Photo',
				'_staff_member_title' => 'Position',
				'_staff_member_email' => 'Email',
				'_staff_member_phone' => 'Phone',
				'_staff_member_bio'   => 'Bio',
			),
			$this->get_admin()->staff_member_custom_columns( array( 'title' => 'Title', 'date' => 'Date' ) )
		);
	}

	public function test_list_table_column_values() {
		$id    = $this->create_staff_member(
			array(
				'position' => 'Lead <b>',
				'email'    => 'jane@example.com',
				'phone'    => '555-1234',
				'bio'      => '<p>One <strong>two</strong> three four five six seven eight nine ten eleven twelve.</p>',
			)
		);
		$admin = $this->get_admin();

		$column = function ( $name ) use ( $id, $admin ) {
			return $this->output_for_post(
				$id,
				function () use ( $admin, $name ) {
					$admin->staff_member_display_custom_columns( $name );
				}
			);
		};

		$this->assertSame( (string) $id, $column( 'id' ) );
		$this->assertSame( '', $column( 'photo' ) );
		$this->assertSame( 'Lead &lt;b&gt;', $column( '_staff_member_title' ) );
		$this->assertSame( '<a href="mailto:jane@example.com">jane@example.com</a>', $column( '_staff_member_email' ) );
		$this->assertSame( '555-1234', $column( '_staff_member_phone' ) );
		$this->assertSame( 'One two three four five six seven eight nine ten &#8230;', $column( '_staff_member_bio' ) );
		$this->assertSame( '', $column( 'unknown' ) );
	}

	public function test_list_table_photo_column() {
		$id    = $this->create_staff_member( array( 'photo' => true ) );
		$admin = $this->get_admin();

		$output = $this->output_for_post(
			$id,
			function () use ( $admin ) {
				$admin->staff_member_display_custom_columns( 'photo' );
			}
		);

		$this->assertMatchesRegularExpression( '#^<img [^>]*src="[^"]*canola[^"]*\.jpg"#', $output );
	}

	public function test_list_table_email_column_for_a_staff_member_without_an_email() {
		$id    = $this->create_staff_member();
		$admin = $this->get_admin();

		$output = $this->output_for_post(
			$id,
			function () use ( $admin ) {
				$admin->staff_member_display_custom_columns( '_staff_member_email' );
			}
		);

		$this->assertSame( '<a href="mailto:"></a>', $output );
	}

	/*
	 * Bio excerpt.
	 */

	/*
	 * The excerpt goes through the_excerpt, so wptexturize() turns the " ..." it adds into &#8230;.
	 */

	public function test_bio_excerpt() {
		$admin = $this->get_admin();
		$bio   = 'One two three four five six seven eight nine ten eleven twelve.';

		$this->assertSame( "<p>One two three &#8230;</p>\n", $admin->get_staff_bio_excerpt( $bio, 3 ) );
		$this->assertSame( "<p>One two three four five six seven eight nine ten eleven twelve.</p>\n", $admin->get_staff_bio_excerpt( $bio, 20 ) );
	}

	public function test_bio_excerpt_strips_markup_and_shortcodes() {
		$admin = $this->get_admin();

		$this->assertSame( "<p>Hello big world &#8230;</p>\n", $admin->get_staff_bio_excerpt( '<p>Hello <strong>big</strong> [gallery ids="1"] world and more</p>', 3 ) );
	}

	public function test_bio_excerpt_with_an_invalid_length_uses_20_words() {
		$admin = $this->get_admin();
		$bio   = implode( ' ', range( 1, 30 ) );

		$expected = "<p>" . implode( ' ', range( 1, 20 ) ) . " &#8230;</p>\n";
		$this->assertSame( $expected, $admin->get_staff_bio_excerpt( $bio, 0 ) );
		$this->assertSame( $expected, $admin->get_staff_bio_excerpt( $bio, '5' ) );
	}

	public function test_bio_excerpt_of_an_empty_bio() {
		$this->assertSame( '', $this->get_admin()->get_staff_bio_excerpt( '', 10 ) );
	}

	/*
	 * Admin menu and assets.
	 */

	public function test_registers_the_admin_pages() {
		global $submenu;
		$admin = $this->get_admin();

		$admin->register_menu();

		$pages = wp_list_pluck( $submenu['edit.php?post_type=staff-member'], 2 );
		$this->assertSame( array( 'staff-member-order', 'staff-member-template', 'staff-member-usage', 'staff-member-options', 'staff-member-export' ), array_values( $pages ) );

		$caps = wp_list_pluck( $submenu['edit.php?post_type=staff-member'], 1 );
		$this->assertSame( array( 'edit_pages', 'edit_pages', 'edit_pages', 'edit_pages', 'export' ), array_values( $caps ) );
	}

	public function test_editors_get_every_page_but_export() {
		global $submenu;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->get_admin()->register_menu();

		$pages = wp_list_pluck( $submenu['edit.php?post_type=staff-member'], 2 );
		$this->assertSame( array( 'staff-member-order', 'staff-member-template', 'staff-member-usage', 'staff-member-options' ), array_values( $pages ) );
	}

	public function test_authors_get_no_pages() {
		global $submenu;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->get_admin()->register_menu();

		$this->assertArrayNotHasKey( 'edit.php?post_type=staff-member', (array) $submenu );
	}

	/**
	 * The hook suffixes register_menu() got back. They depend on the menu title, so read them
	 * rather than hard-coding them.
	 *
	 * @param Simple_Staff_List_Admin $admin Admin instance.
	 * @return string[]
	 */
	private function page_hooks( $admin ) {
		return $this->get_private_property( $admin, 'page_hooks' );
	}

	public function test_admin_styles_load_on_plugin_pages_and_staff_member_screens_only() {
		$admin = $this->get_admin();
		$admin->register_menu();
		$hooks = $this->page_hooks( $admin );
		$this->assertCount( 5, $hooks );

		set_current_screen( 'dashboard' );
		$admin->enqueue_styles( 'index.php' );
		$this->assertFalse( wp_style_is( 'simple-staff-list' ), 'Dashboard' );

		$admin->enqueue_styles( $hooks[0] );
		$this->assertTrue( wp_style_is( 'simple-staff-list' ), 'Order page' );

		wp_dequeue_style( 'simple-staff-list' );
		set_current_screen( 'edit-staff-member' );
		$admin->enqueue_styles( 'edit.php' );
		$this->assertTrue( wp_style_is( 'simple-staff-list' ), 'Staff list' );

		wp_dequeue_style( 'simple-staff-list' );
		set_current_screen( 'edit-post' );
		$admin->enqueue_styles( 'edit.php' );
		$this->assertFalse( wp_style_is( 'simple-staff-list' ), 'Posts list' );
	}

	public function test_admin_script_loads_on_plugin_pages_only() {
		$admin = $this->get_admin();
		$admin->register_menu();
		$hooks = $this->page_hooks( $admin );

		set_current_screen( 'edit-staff-member' );
		$admin->enqueue_scripts( 'edit.php' );
		$this->assertFalse( wp_script_is( 'simple-staff-list' ), 'Staff list' );

		$admin->enqueue_scripts( $hooks[1] );
		$this->assertTrue( wp_script_is( 'simple-staff-list' ), 'Templates page' );
		$this->assertSame( array( 'jquery', 'jquery-ui-core', 'jquery-ui-sortable' ), wp_scripts()->registered['simple-staff-list']->deps );
	}

	public function test_admin_script_does_not_load_before_the_menu_is_registered() {
		$admin = $this->get_admin();

		$admin->enqueue_scripts( 'staff-member_page_staff-member-template' );

		$this->assertFalse( wp_script_is( 'simple-staff-list' ) );
	}
}
