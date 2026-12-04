<?php
/**
 * The CSV export (wp_ajax_staff_member_export).
 *
 * @package Simple_Staff_List
 */

/**
 * Export tests.
 *
 * @group admin
 * @group export
 */
class SSLP_Test_Ajax_Export extends SSLP_Ajax_UnitTestCase {

	const HEADER = '"Staff Member Name","Staff Member Image URL","Staff Member Bio","Staff Member Title","Staff Member Email","Staff Member Phone","Staff Member Fb","Staff Member Tw","Groups"';

	const HEADER_START = '"Staff Member Name","Staff Member Image URL","Staff Member Bio","Staff Member Title","Staff Member Email","Staff Member Phone","Staff Member Fb","Staff Member Tw"';

	public function set_up() {
		parent::set_up();
		$this->_setRole( 'administrator' );
	}

	/**
	 * Run the export with a valid nonce.
	 *
	 * @return array Decoded response.
	 */
	private function export() {
		$_POST['security'] = wp_create_nonce( 'sslp-export-nonce' );
		return $this->ajax_json( 'staff_member_export' );
	}

	/**
	 * Run the export and return the CSV lines.
	 *
	 * @return string[]
	 */
	private function export_lines() {
		$response = $this->export();
		$this->assertTrue( $response['success'], 'Export failed: ' . wp_json_encode( $response ) );
		return explode( "\n", $response['data']['content'] );
	}

	public function test_response_shape() {
		$this->create_staff_member( array( 'name' => 'Jane' ) );

		$response = $this->export();

		$this->assertTrue( $response['success'] );
		$this->assertSame( array( 'created_file', 'content', 'filename' ), array_keys( $response['data'] ) );
		$this->assertFalse( $response['data']['created_file'] );
		$this->assertMatchesRegularExpression( '/^staff-member-export-\d{4}-\d{2}-\d{2}-\d{1,2}-\d{2}\.csv$/', $response['data']['filename'] );
	}

	public function test_exports_every_field() {
		$jane = $this->create_staff_member(
			array(
				'name'     => 'Jane Doe',
				'position' => 'Director',
				'email'    => 'jane@example.com',
				'phone'    => '555-1234',
				'bio'      => '<p>Bio</p>',
				'facebook' => 'https://facebook.com/jane',
				'twitter'  => 'jane',
				'groups'   => array( 'Leadership', 'Board' ),
				'photo'    => true,
			)
		);
		$photo_url = wp_get_attachment_image_src( get_post_thumbnail_id( $jane ), 'full' )[0];

		$this->assertSame(
			array(
				self::HEADER,
				'"Jane Doe","' . $photo_url . '","<p>Bio</p>","Director","jane@example.com","555-1234","https://facebook.com/jane","jane","Board, Leadership"',
				'',
			),
			$this->export_lines()
		);
	}

	public function test_staff_member_without_meta_gets_empty_cells() {
		$this->create_staff_member( array( 'name' => 'No Meta' ) );

		$this->assertSame( array( self::HEADER, '"No Meta","","","","","","","",""', '' ), $this->export_lines() );
	}

	public function test_exports_published_staff_members_in_menu_order() {
		$this->create_staff_member( array( 'name' => 'Second', 'menu_order' => 2 ) );
		$this->create_staff_member( array( 'name' => 'First', 'menu_order' => 1 ) );
		$this->create_staff_member( array( 'name' => 'Draft', 'menu_order' => 0, 'post_status' => 'draft' ) );
		$this->create_staff_member( array( 'name' => 'Private', 'menu_order' => 0, 'post_status' => 'private' ) );
		self::factory()->post->create( array( 'post_title' => 'A regular post' ) );

		$lines = $this->export_lines();

		$this->assertCount( 4, $lines );
		$this->assertStringStartsWith( '"First",', $lines[1] );
		$this->assertStringStartsWith( '"Second",', $lines[2] );
	}

	public function test_names_are_exported_as_saved() {
		$this->create_staff_member(
			array(
				'name'   => "Sean O'Brien & \"Co\" -- Ltd...",
				'groups' => array( 'Sales & Marketing' ),
			)
		);

		$lines = $this->export_lines();

		// No curly quotes, dashes or ellipses from wptexturize(); quotes doubled for CSV.
		$this->assertStringStartsWith( '"Sean O\'Brien & ""Co"" -- Ltd...",', $lines[1] );
		$this->assertStringEndsWith( ',"Sales & Marketing"', $lines[1] );
	}

	public function test_names_saved_with_encoded_ampersands_are_decoded() {
		// Users without unfiltered_html save titles through kses, which stores & as &amp;.
		$id = $this->create_staff_member( array( 'name' => 'placeholder' ) );
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Pat &amp; Lee&#039;s' ), array( 'ID' => $id ) );
		clean_post_cache( $id );

		$this->assertStringStartsWith( "\"Pat & Lee's\",", $this->export_lines()[1] );
	}

	public function test_password_protected_names_have_no_prefix() {
		// get_the_title() adds "Protected: " on the front end only; the export must never have it.
		$id = $this->create_staff_member( array( 'name' => 'Jane' ) );
		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'secret',
			)
		);

		$this->assertStringStartsWith( '"Jane",', $this->export_lines()[1] );
	}

	public function test_title_filters_do_not_change_exported_names() {
		$this->create_staff_member( array( 'name' => 'Jane' ) );
		add_filter(
			'the_title',
			function ( $title ) {
				return $title . ' (filtered)';
			}
		);

		$this->assertStringStartsWith( '"Jane",', $this->export_lines()[1] );
	}

	public function test_cells_are_quoted_and_quotes_doubled() {
		$this->create_staff_member(
			array(
				'name'     => 'Jane',
				'position' => 'The "Boss", really',
				'bio'      => "Line one\nLine two",
			)
		);

		$lines = $this->export_lines();

		// The bio's line break stays inside its quotes.
		$this->assertSame( '"Jane","","Line one', $lines[1] );
		$this->assertSame( 'Line two","The ""Boss"", really","","","","",""', $lines[2] );
	}

	public function test_meta_values_are_trimmed() {
		$this->create_staff_member( array( 'name' => 'Jane', 'position' => "  Director \n" ) );

		$this->assertStringContainsString( ',"Director",', $this->export_lines()[1] );
	}

	public function test_extra_staff_member_fields_get_their_own_sorted_columns() {
		$this->create_staff_member(
			array(
				'name' => 'Jane',
				'meta' => array(
					'_staff_member_linkedin' => 'jane-li',
					'_staff_member_award'    => 'Best',
					'_other_plugin_key'      => 'ignored',
				),
			)
		);
		$this->create_staff_member(
			array(
				'name' => 'Sean',
				'meta' => array( '_staff_member_zodiac' => 'Leo' ),
			)
		);

		$lines = $this->export_lines();

		$this->assertSame( substr( self::HEADER, 0, -strlen( ',"Groups"' ) ) . ',"Staff Member Award","Staff Member Linkedin","Staff Member Zodiac","Groups"', $lines[0] );
		$this->assertSame( '"Jane","","","","","","","","Best","jane-li","",""', $lines[1] );
		$this->assertSame( '"Sean","","","","","","","","","","Leo",""', $lines[2] );
	}

	public function test_whole_export_is_unchanged() {
		// One file with every kind of cell: the plugin's fields, an extra field, decoding,
		// quoting, a line break, formula escaping and an empty row. Pinned for the field registry.
		$this->create_staff_member(
			array(
				'name'       => 'Jane &amp; "JD"',
				'menu_order' => 0,
				'position'   => '=Director',
				'email'      => 'jane@example.com',
				'phone'      => '+1 (555) 123-4567',
				'bio'        => "<p>Line one</p>\n<p>Line two</p>",
				'facebook'   => 'https://facebook.com/jane',
				'twitter'    => '@jane',
				'groups'     => array( 'B &amp; C', 'A' ),
				'meta'       => array( '_staff_member_award' => ' Best ' ),
			)
		);
		$this->create_staff_member(
			array(
				'name'       => 'Empty',
				'menu_order' => 1,
			)
		);

		$response = $this->export();

		$this->assertSame(
			self::HEADER_START . ',"Staff Member Award","Groups"' . "\n"
			. '"Jane & ""JD""","","<p>Line one</p>' . "\n" . '<p>Line two</p>","\'=Director","jane@example.com","+1 (555) 123-4567","https://facebook.com/jane","\'@jane","Best","A, B & C"' . "\n"
			. '"Empty","","","","","","","","",""' . "\n",
			$response['data']['content']
		);
	}

	/**
	 * @dataProvider data_formula_cells
	 *
	 * @param string $value    Saved position.
	 * @param string $expected Exported cell, without the surrounding quotes.
	 */
	public function test_formula_cells_are_escaped( $value, $expected ) {
		$this->create_staff_member( array( 'name' => 'Jane', 'position' => $value ) );

		$this->assertSame( '"Jane","","","' . $expected . '","","","","",""', $this->export_lines()[1] );
	}

	public function data_formula_cells() {
		return array(
			'equals'                => array( '=SUM(A1:A2)', "'=SUM(A1:A2)" ),
			'plus formula'          => array( '+cmd|calc', "'+cmd|calc" ),
			'minus formula'         => array( '-1+A1', "'-1+A1" ),
			'at sign'               => array( '@SUM(A1)', "'@SUM(A1)" ),
			'phone with plus'       => array( '+44 20 7946 0958', '+44 20 7946 0958' ),
			'phone with parentheses' => array( '+1 (555) 123-4567', '+1 (555) 123-4567' ),
			'negative number'       => array( '-5', '-5' ),
			'plain text'            => array( 'Director', 'Director' ),
			'equals not at start'   => array( 'a=b', 'a=b' ),
		);
	}

	public function test_names_are_formula_escaped_too() {
		$this->create_staff_member( array( 'name' => '=1+1' ) );

		$this->assertStringStartsWith( '"\'=1+1",', $this->export_lines()[1] );
	}

	public function test_formula_escaping_can_be_turned_off() {
		add_filter( 'sslp_export_escape_formulas', '__return_false' );
		$this->create_staff_member( array( 'name' => 'Jane', 'position' => '=1+1' ) );

		$this->assertSame( '"Jane","","","=1+1","","","","",""', $this->export_lines()[1] );
	}

	public function test_query_filters_apply_to_the_export() {
		$this->create_staff_member( array( 'name' => 'Keep' ) );
		$this->create_staff_member( array( 'name' => 'Hide' ) );
		add_filter(
			'posts_where',
			function ( $where ) {
				global $wpdb;
				return $where . $wpdb->prepare( " AND {$wpdb->posts}.post_title != %s", 'Hide' );
			}
		);

		$lines = $this->export_lines();

		$this->assertCount( 3, $lines );
		$this->assertStringStartsWith( '"Keep",', $lines[1] );
	}

	public function test_no_staff_members() {
		$this->assertSame( array( 'success' => false, 'data' => 'No data to export.' ), $this->export() );
	}

	/**
	 * @dataProvider data_rejected_requests
	 *
	 * @param string      $role    Role.
	 * @param string|null $nonce   'valid', 'bad' or null.
	 * @param string      $message Error message.
	 */
	public function test_rejected_requests( $role, $nonce, $message ) {
		$this->create_staff_member( array( 'name' => 'Jane', 'email' => 'jane@example.com' ) );
		$this->_setRole( $role );
		if ( 'valid' === $nonce ) {
			$_POST['security'] = wp_create_nonce( 'sslp-export-nonce' );
		} elseif ( 'bad' === $nonce ) {
			$_POST['security'] = 'bad';
		}

		$this->assertSame( array( 'success' => false, 'data' => $message ), $this->ajax_json( 'staff_member_export' ) );
	}

	public function data_rejected_requests() {
		return array(
			'no nonce'                         => array( 'administrator', null, 'Refresh the page and try again.' ),
			'bad nonce'                        => array( 'administrator', 'bad', 'Refresh the page and try again.' ),
			'editor (no export capability)'    => array( 'editor', 'valid', 'Sorry, you are not allowed to export staff members.' ),
			'subscriber'                       => array( 'subscriber', 'valid', 'Sorry, you are not allowed to export staff members.' ),
		);
	}

	public function test_export_page_nonce_is_accepted_by_the_handler() {
		$this->create_staff_member( array( 'name' => 'Jane' ) );
		$page = $this->render_admin_page( 'export' );
		preg_match( '#name="sslp_export_nonce" value="([^"]+)"#', $page, $m );

		// The page's JavaScript sends the form's sslp_export_nonce as "security".
		$_POST['security'] = $m[1];

		$this->assertTrue( $this->ajax_json( 'staff_member_export' )['success'] );
	}

	public function test_logged_out_users_are_not_handled() {
		$this->assertFalse( has_action( 'wp_ajax_nopriv_staff_member_export' ) );
	}
}
