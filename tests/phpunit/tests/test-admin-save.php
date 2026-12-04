<?php
/**
 * Saving staff member details (Simple_Staff_List_Admin::save_staff_member_details()).
 *
 * @package Simple_Staff_List
 */

/**
 * Save and sanitize tests.
 *
 * @group admin
 * @group save
 */
class SSLP_Test_Admin_Save extends SSLP_UnitTestCase {

	/**
	 * Fill $_POST the way the edit screen sends it. WordPress slashes $_POST, so the values are
	 * slashed here too.
	 *
	 * @param array $fields Field values by meta key, unslashed.
	 * @param bool  $nonce  Whether to include a valid nonce.
	 */
	private function set_post_data( $fields, $nonce = true ) {
		$_POST = wp_slash( $fields );
		if ( $nonce ) {
			$_POST['sslp_add_edit_staff_member_noncename'] = wp_create_nonce( 'sslp_post_nonce' );
		}
	}

	/**
	 * Save a staff member through save_post, as the edit screen does.
	 *
	 * @param int $post_id Post ID.
	 */
	private function save( $post_id ) {
		wp_update_post( array( 'ID' => $post_id ) );
	}

	private function all_fields() {
		return array(
			'_staff_member_title' => 'Director',
			'_staff_member_email' => 'jane@example.com',
			'_staff_member_phone' => '555-1234',
			'_staff_member_bio'   => 'Bio text',
			'_staff_member_fb'    => 'https://facebook.com/jane',
			'_staff_member_tw'    => 'janedoe',
		);
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_saves_every_field() {
		$id = $this->create_staff_member();
		$this->set_post_data( $this->all_fields() );

		$this->save( $id );

		foreach ( $this->all_fields() as $key => $value ) {
			$this->assertSame( $value, get_post_meta( $id, $key, true ), $key );
		}
	}

	public function test_missing_fields_are_saved_empty() {
		$id = $this->create_staff_member( array( 'position' => 'Director', 'twitter' => 'jane' ) );
		$this->set_post_data( array( '_staff_member_email' => 'jane@example.com' ) );

		$this->save( $id );

		$this->assertSame( 'jane@example.com', get_post_meta( $id, '_staff_member_email', true ) );
		foreach ( array( '_staff_member_title', '_staff_member_phone', '_staff_member_bio', '_staff_member_fb', '_staff_member_tw' ) as $key ) {
			$this->assertTrue( metadata_exists( 'post', $id, $key ), $key );
			$this->assertSame( '', get_post_meta( $id, $key, true ), $key );
		}
	}

	public function test_text_fields_are_sanitized() {
		$id = $this->create_staff_member();
		$this->set_post_data(
			array(
				'_staff_member_title' => "  Sales <b>&amp;</b>   Marketing\n",
				'_staff_member_phone' => '<script>x</script>555  1234',
				'_staff_member_tw'    => ' @jane<i>doe</i> ',
			)
		);

		$this->save( $id );

		$this->assertSame( 'Sales &amp; Marketing', get_post_meta( $id, '_staff_member_title', true ) );
		$this->assertSame( '555 1234', get_post_meta( $id, '_staff_member_phone', true ) );
		$this->assertSame( '@janedoe', get_post_meta( $id, '_staff_member_tw', true ) );
	}

	public function test_quotes_and_backslashes_survive_saving() {
		$id = $this->create_staff_member();
		$this->set_post_data(
			array(
				'_staff_member_title' => 'Sean\'s "Team" Lead \\ Admin',
				'_staff_member_bio'   => 'He said "hi" and it\'s fine \\o/',
			)
		);

		$this->save( $id );

		$this->assertSame( 'Sean\'s "Team" Lead \\ Admin', get_post_meta( $id, '_staff_member_title', true ) );
		$this->assertSame( 'He said "hi" and it\'s fine \\o/', get_post_meta( $id, '_staff_member_bio', true ) );
	}

	/**
	 * @dataProvider data_emails
	 *
	 * @param string $posted   Posted value.
	 * @param string $expected Saved value.
	 */
	public function test_email_is_sanitized( $posted, $expected ) {
		$id = $this->create_staff_member();
		$this->set_post_data( array( '_staff_member_email' => $posted ) );

		$this->save( $id );

		$this->assertSame( $expected, get_post_meta( $id, '_staff_member_email', true ) );
	}

	public function data_emails() {
		return array(
			'valid'           => array( 'jane@example.com', 'jane@example.com' ),
			'plus address'    => array( 'jane+staff@example.com', 'jane+staff@example.com' ),
			'apostrophe'      => array( "o'brien@example.com", "o'brien@example.com" ),
			'spaces trimmed'  => array( '  jane@example.com ', 'jane@example.com' ),
			'not an email'    => array( 'not an email', '' ),
			// "<" and ">" are dropped from the local part; "/" is allowed there.
			'markup stripped' => array( '<b>jane</b>@example.com', 'bjane/b@example.com' ),
		);
	}

	/**
	 * @dataProvider data_facebook_urls
	 *
	 * @param string $posted   Posted value.
	 * @param string $expected Saved value.
	 */
	public function test_facebook_url_is_sanitized( $posted, $expected ) {
		$id = $this->create_staff_member();
		$this->set_post_data( array( '_staff_member_fb' => $posted ) );

		$this->save( $id );

		$this->assertSame( $expected, get_post_meta( $id, '_staff_member_fb', true ) );
	}

	public function data_facebook_urls() {
		return array(
			'full URL'             => array( 'https://www.facebook.com/jane', 'https://www.facebook.com/jane' ),
			'http kept'            => array( 'http://facebook.com/jane', 'http://facebook.com/jane' ),
			'no scheme gets https' => array( 'facebook.com/jane', 'https://facebook.com/jane' ),
			'whitespace trimmed'   => array( '  facebook.com/jane  ', 'https://facebook.com/jane' ),
			'javascript removed'   => array( 'javascript:alert(1)', '' ),
			'ampersand kept raw'   => array( 'https://facebook.com/profile.php?id=1&sk=about', 'https://facebook.com/profile.php?id=1&sk=about' ),
			'empty'                => array( '', '' ),
		);
	}

	public function test_bio_keeps_allowed_html() {
		$id  = $this->create_staff_member();
		$bio = "<p>Hello <strong>world</strong> and <em>friends</em>.</p>\n\n<ul><li>One</li></ul>";
		$this->set_post_data( array( '_staff_member_bio' => $bio ) );

		$this->save( $id );

		$this->assertSame( $bio, get_post_meta( $id, '_staff_member_bio', true ) );
	}

	public function test_bio_keeps_link_attributes() {
		$id = $this->create_staff_member();
		$this->set_post_data( array( '_staff_member_bio' => '<a href="https://example.com" title="My site">Site</a>' ) );

		$this->save( $id );

		$this->assertSame( '<a href="https://example.com" title="My site">Site</a>', get_post_meta( $id, '_staff_member_bio', true ) );
	}

	public function test_bio_strips_disallowed_html() {
		$id = $this->create_staff_member();
		$this->set_post_data( array( '_staff_member_bio' => '<script>alert(1)</script><p onclick="x()">Hi</p><a href="javascript:alert(2)">x</a>' ) );

		$this->save( $id );

		$this->assertSame( 'alert(1)<p>Hi</p><a href="alert(2)">x</a>', get_post_meta( $id, '_staff_member_bio', true ) );
	}

	public function test_bio_kses_filter_applies_on_save() {
		$id = $this->create_staff_member();
		add_filter(
			'sslp_staff_member_bio_kses_allowed_html',
			function () {
				return array( 'strong' => array() );
			}
		);
		$this->set_post_data( array( '_staff_member_bio' => '<p><strong>Bold</strong> <em>it</em></p>' ) );

		$this->save( $id );

		$this->assertSame( '<strong>Bold</strong> it', get_post_meta( $id, '_staff_member_bio', true ) );
	}

	public function test_nothing_is_saved_without_a_nonce() {
		$id = $this->create_staff_member( array( 'position' => 'Original' ) );
		$this->set_post_data( array( '_staff_member_title' => 'Changed' ), false );

		$this->save( $id );

		$this->assertSame( 'Original', get_post_meta( $id, '_staff_member_title', true ) );
	}

	public function test_nothing_is_saved_with_a_bad_nonce() {
		$id = $this->create_staff_member( array( 'position' => 'Original' ) );
		$this->set_post_data( array( '_staff_member_title' => 'Changed' ), false );
		$_POST['sslp_add_edit_staff_member_noncename'] = 'bad';

		$this->save( $id );

		$this->assertSame( 'Original', get_post_meta( $id, '_staff_member_title', true ) );
	}

	public function test_other_post_types_are_ignored() {
		$post_id = self::factory()->post->create();
		$this->set_post_data( $this->all_fields() );

		$this->save( $post_id );

		$this->assertSame( '', get_post_meta( $post_id, '_staff_member_title', true ) );
	}

	/**
	 * @dataProvider data_roles_that_cannot_edit_staff
	 *
	 * @param string $role Role.
	 */
	public function test_users_who_cannot_edit_the_staff_member_save_nothing( $role ) {
		$id = $this->create_staff_member( array( 'position' => 'Original' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$this->set_post_data( array( '_staff_member_title' => 'Changed' ) );

		$this->get_admin()->save_staff_member_details( $id );

		$this->assertSame( 'Original', get_post_meta( $id, '_staff_member_title', true ) );
	}

	public function data_roles_that_cannot_edit_staff() {
		// Staff members use the "page" capabilities, so Authors and Contributors can't edit them.
		return array(
			'subscriber'  => array( 'subscriber' ),
			'contributor' => array( 'contributor' ),
			'author'      => array( 'author' ),
		);
	}

	public function test_editors_can_save() {
		$id = $this->create_staff_member();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->set_post_data( array( '_staff_member_title' => 'Changed' ) );

		$this->get_admin()->save_staff_member_details( $id );

		$this->assertSame( 'Changed', get_post_meta( $id, '_staff_member_title', true ) );
	}

	public function test_uses_the_global_post_when_no_id_is_passed() {
		$id = $this->create_staff_member();
		$GLOBALS['post'] = get_post( $id );
		$this->set_post_data( array( '_staff_member_title' => 'From global' ) );

		$this->get_admin()->save_staff_member_details();

		$this->assertSame( 'From global', get_post_meta( $id, '_staff_member_title', true ) );
	}

	public function test_uses_the_passed_id_rather_than_the_global_post() {
		$id    = $this->create_staff_member();
		$other = $this->create_staff_member( array( 'position' => 'Untouched' ) );
		$GLOBALS['post'] = get_post( $other );
		$this->set_post_data( array( '_staff_member_title' => 'Saved' ) );

		$this->get_admin()->save_staff_member_details( $id );

		$this->assertSame( 'Saved', get_post_meta( $id, '_staff_member_title', true ) );
		$this->assertSame( 'Untouched', get_post_meta( $other, '_staff_member_title', true ) );
	}

	public function test_save_action_fires_with_the_id_and_posted_data() {
		$id   = $this->create_staff_member();
		$seen = null;
		add_action(
			'sslp_save_staff_member_details',
			function ( $post_id, $posted ) use ( &$seen ) {
				$seen = array( $post_id, $posted['_staff_member_title'], $posted['custom_field'] );
			},
			10,
			2
		);
		$this->set_post_data(
			array(
				'_staff_member_title' => 'Sean\'s',
				'custom_field'        => 'extra',
			)
		);

		$this->save( $id );

		// The posted data is passed on as it arrived: still slashed.
		$this->assertSame( array( $id, 'Sean\\\'s', 'extra' ), $seen );
	}

	public function test_save_action_does_not_fire_without_a_nonce() {
		$id    = $this->create_staff_member();
		$fired = false;
		add_action(
			'sslp_save_staff_member_details',
			function () use ( &$fired ) {
				$fired = true;
			}
		);

		$this->save( $id );

		$this->assertFalse( $fired );
	}

	public function test_is_hooked_to_save_post() {
		$this->assertNotFalse( has_action( 'save_post', array( $this->find_hooked_admin(), 'save_staff_member_details' ) ) );
	}

	/**
	 * The admin instance the plugin hooked.
	 *
	 * @return Simple_Staff_List_Admin
	 */
	private function find_hooked_admin() {
		global $wp_filter;
		foreach ( $wp_filter['save_post']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof Simple_Staff_List_Admin ) {
					return $callback['function'][0];
				}
			}
		}
		$this->fail( 'Not hooked.' );
	}
}
