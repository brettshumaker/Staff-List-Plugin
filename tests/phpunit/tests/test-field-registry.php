<?php
/**
 * The field registry (SimpleStaffList\Fields) and the five places that use it.
 *
 * The consumer tests pin each output to what it was before the registry existed:
 * the meta box markup markup (fixtures in tests/phpunit/fixtures/field-registry/,
 * captured from 2.2.8's code), the order of the saved meta, the list-table columns,
 * the whole export, and the values passed to the shortcode's index-based filters.
 *
 * @package Simple_Staff_List
 */

/**
 * Field registry tests.
 *
 * @group fields
 */
class SSLP_Test_Field_Registry extends SSLP_UnitTestCase {

	/**
	 * Every field, with values that exercise each sanitizer and escaper.
	 *
	 * @return array Field values by friendly name, for create_staff_member().
	 */
	private function full_member() {
		return array(
			'name'     => 'Jane "JD" Doe & Co',
			'position' => 'Director <b>"Lead"</b>',
			'email'    => 'jane.doe+staff@example.com',
			'phone'    => '+1 (555) 123-4567',
			'bio'      => "First line.\n\n<strong>Bold</strong> & <script>bad()</script><a href=\"https://example.com\">link</a>",
			'facebook' => 'facebook.com/jane"doe',
			'twitter'  => 'jane<doe>',
		);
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

	/**
	 * Compare markup with a fixture file.
	 *
	 * Runs of whitespace are collapsed to one space: the old template's indentation (and the
	 * tabs left by its PHP comments) isn't part of the markup a browser sees. Everything else,
	 * tags, attributes and their order, text and escaping, must match exactly.
	 *
	 * @param string $name   File name in fixtures/field-registry/.
	 * @param string $actual Markup.
	 */
	private function assertMatchesFixture( $name, $actual ) {
		$file = dirname( __DIR__ ) . '/fixtures/field-registry/' . $name;
		$this->assertFileExists( $file );
		$collapse = function ( $html ) {
			return trim( preg_replace( '/\s+/', ' ', $html ) );
		};
		$this->assertSame( $collapse( file_get_contents( $file ) ), $collapse( $actual ) );
	}

	/*
	 * The registry.
	 */

	public function test_registry_lists_the_six_meta_fields_in_display_order() {
		$this->assertSame(
			array( '_staff_member_title', '_staff_member_email', '_staff_member_phone', '_staff_member_bio', '_staff_member_fb', '_staff_member_tw' ),
			array_keys( SimpleStaffList\Fields::all() )
		);
	}

	public function test_registry_agrees_with_the_test_helpers_meta_keys() {
		$keys = array_keys( SimpleStaffList\Fields::all() );
		sort( $keys );
		$helper_keys = array_values( self::$meta_fields );
		sort( $helper_keys );
		$this->assertSame( $helper_keys, $keys );
	}

	public function test_save_order_holds_every_field_once() {
		$order = SimpleStaffList\Fields::SAVE_ORDER;
		$this->assertSame(
			array( '_staff_member_bio', '_staff_member_title', '_staff_member_email', '_staff_member_phone', '_staff_member_fb', '_staff_member_tw' ),
			$order
		);
		$keys = array_keys( SimpleStaffList\Fields::all() );
		sort( $keys );
		sort( $order );
		$this->assertSame( $keys, $order );
	}

	public function test_every_field_has_the_same_settings() {
		foreach ( SimpleStaffList\Fields::all() as $key => $field ) {
			$this->assertSame(
				array( 'label', 'placeholder', 'input', 'column', 'sanitize', 'tag', 'tag_value', 'formatted_tag', 'formatted_value', 'export_header' ),
				array_keys( $field ),
				$key
			);
			$this->assertIsCallable( $field['sanitize'], $key );
		}
	}

	public function test_export_headers_match_the_header_made_for_extra_fields() {
		foreach ( SimpleStaffList\Fields::all() as $key => $field ) {
			$this->assertSame( ucwords( trim( str_replace( '_', ' ', $key ) ) ), $field['export_header'], $key );
		}
	}

	public function test_tag_lists_match_the_stored_default_tag_options() {
		// The activation in the test bootstrap stored these, from the registry.
		$this->assertSame( get_option( '_staff_listing_default_tags' ), SimpleStaffList\Fields::SINGLE_TAGS );
		$this->assertSame( get_option( '_staff_listing_default_formatted_tags' ), SimpleStaffList\Fields::FORMATTED_TAGS );
		$this->assertSame( get_option( '_staff_listing_default_tag_string' ), implode( ', ', SimpleStaffList\Fields::SINGLE_TAGS ) );
		$this->assertSame( get_option( '_staff_listing_default_formatted_tag_string' ), implode( ', ', SimpleStaffList\Fields::FORMATTED_TAGS ) );
	}

	public function test_tag_lists_are_the_2x_lists() {
		// The index-based filters depend on this order, so it never changes.
		$this->assertSame(
			array( '[staff-name]', '[staff-name-slug]', '[staff-photo-url]', '[staff-position]', '[staff-email]', '[staff-phone]', '[staff-bio]', '[staff-facebook]', '[staff-twitter]' ),
			SimpleStaffList\Fields::SINGLE_TAGS
		);
		$this->assertSame(
			array( '[staff-name-formatted]', '[staff-position-formatted]', '[staff-photo]', '[staff-email-link]', '[staff-bio-formatted]' ),
			SimpleStaffList\Fields::FORMATTED_TAGS
		);
	}

	public function test_every_field_tag_is_in_the_tag_lists() {
		$single    = array();
		$formatted = array();
		foreach ( SimpleStaffList\Fields::all() as $field ) {
			if ( null !== $field['tag'] ) {
				$single[] = $field['tag'];
			}
			if ( null !== $field['formatted_tag'] ) {
				$formatted[] = $field['formatted_tag'];
			}
		}

		// The fields' tags, in the lists' order, with only the built-in name and photo tags left over.
		$this->assertSame( $single, array_values( array_intersect( SimpleStaffList\Fields::SINGLE_TAGS, $single ) ) );
		$this->assertSame(
			array( '[staff-name]', '[staff-name-slug]', '[staff-photo-url]' ),
			array_values( array_diff( SimpleStaffList\Fields::SINGLE_TAGS, $single ) )
		);
		$this->assertSame( $formatted, array_values( array_intersect( SimpleStaffList\Fields::FORMATTED_TAGS, $formatted ) ) );
		$this->assertSame(
			array( '[staff-name-formatted]', '[staff-photo]' ),
			array_values( array_diff( SimpleStaffList\Fields::FORMATTED_TAGS, $formatted ) )
		);
	}

	public function test_templates_page_still_lists_the_stored_tags() {
		update_option( '_staff_listing_default_tags', array( '[stored-single-tag]' ) );
		update_option( '_staff_listing_default_formatted_tags', array( '[stored-formatted-tag]' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$output = $this->render_admin_page( 'template' );

		$this->assertStringContainsString( '<ul class="sslp-tag-list"><li>[stored-single-tag]</li></ul>', $output );
		$this->assertStringContainsString( '<ul class="sslp-tag-list"><li>[stored-formatted-tag]</li></ul>', $output );
	}

	/*
	 * Saving.
	 */

	public function test_saving_updates_the_meta_in_the_same_order_then_fires_the_action() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->create_staff_member();

		$fields = array(
			'_staff_member_title' => ' Director <b>x</b> ',
			'_staff_member_email' => ' jane@exa mple.com ',
			'_staff_member_phone' => "555\n1234",
			'_staff_member_bio'   => '<strong>Bio</strong><script>x()</script>',
			'_staff_member_fb'    => 'facebook.com/jane',
			'_staff_member_tw'    => '<i>jane</i>',
		);
		$_POST = wp_slash( $fields );
		$_POST['sslp_add_edit_staff_member_noncename'] = wp_create_nonce( 'sslp_post_nonce' );

		$calls  = array();
		$record = function ( $check, $object_id, $meta_key, $meta_value ) use ( $id, &$calls ) {
			if ( $object_id === $id && 0 === strpos( $meta_key, '_staff_member_' ) ) {
				$calls[] = array( $meta_key, $meta_value );
			}
			return $check;
		};
		add_filter( 'update_post_metadata', $record, 10, 4 );
		add_action(
			'sslp_save_staff_member_details',
			function ( $post_id ) use ( &$calls ) {
				$calls[] = array( 'sslp_save_staff_member_details', $post_id );
			}
		);

		wp_update_post( array( 'ID' => $id ) );
		remove_filter( 'update_post_metadata', $record, 10 );

		// update_post_meta() gets slashed-looking values back from wp_unslash() inside it, so
		// these are the values as passed, which the filter sees after unslashing.
		$this->assertSame(
			array(
				array( '_staff_member_bio', '<strong>Bio</strong>x()' ),
				array( '_staff_member_title', 'Director x' ),
				array( '_staff_member_email', 'jane@example.com' ),
				array( '_staff_member_phone', '555 1234' ),
				array( '_staff_member_fb', 'https://facebook.com/jane' ),
				array( '_staff_member_tw', 'jane' ),
				array( 'sslp_save_staff_member_details', $id ),
			),
			$calls
		);
	}

	public function test_saving_without_any_fields_saves_each_empty() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id    = $this->create_staff_member();
		$_POST = array( 'sslp_add_edit_staff_member_noncename' => wp_create_nonce( 'sslp_post_nonce' ) );

		wp_update_post( array( 'ID' => $id ) );

		foreach ( self::$meta_fields as $key ) {
			$this->assertSame( array( '' ), get_post_meta( $id, $key ), $key );
		}
	}

	/*
	 * The Staff Member Info meta box.
	 */

	/**
	 * Print the info meta box for a staff member, with a marker where the extra-fields action runs.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	private function info_meta_box( $id ) {
		$admin  = $this->get_admin();
		$marker = function ( $post_id ) {
			echo '[after fields for ' . (int) $post_id . ']';
		};
		add_action( 'sslp_after_staff_member_admin_fields', $marker );
		$output = $this->output_for_post( $id, array( $admin, 'staff_member_info_meta_box' ) );
		remove_action( 'sslp_after_staff_member_admin_fields', $marker );

		return str_replace( '[after fields for ' . $id . ']', '[after fields]', $output );
	}

	public function test_info_meta_box_markup_is_unchanged() {
		$id = $this->create_staff_member( $this->full_member() );

		$this->assertMatchesFixture( 'info-meta-box.html', $this->info_meta_box( $id ) );
	}

	public function test_info_meta_box_markup_for_a_new_staff_member_is_unchanged() {
		$id = $this->create_staff_member();

		$this->assertMatchesFixture( 'info-meta-box-empty.html', $this->info_meta_box( $id ) );
	}

	public function test_info_meta_box_markup_for_an_invalid_saved_email_is_unchanged() {
		$id = $this->create_staff_member( array( 'email' => 'not an email' ) );

		$this->assertMatchesFixture( 'info-meta-box-invalid-email.html', $this->info_meta_box( $id ) );
	}

	/*
	 * List table.
	 */

	public function test_list_table_columns_are_unchanged() {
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
			$this->get_admin()->staff_member_custom_columns( array() )
		);
	}

	public function test_list_table_cells_are_unchanged() {
		$full  = $this->create_staff_member( $this->full_member() );
		$empty = $this->create_staff_member();
		$admin = $this->get_admin();

		$cells = function ( $id ) use ( $admin ) {
			$out = array();
			foreach ( array( '_staff_member_title', '_staff_member_email', '_staff_member_phone', '_staff_member_bio', '_staff_member_fb', '_staff_member_tw', 'unknown' ) as $column ) {
				$out[ $column ] = $this->output_for_post(
					$id,
					function () use ( $admin, $column ) {
						$admin->staff_member_display_custom_columns( $column );
					}
				);
			}
			return $out;
		};

		$this->assertSame(
			array(
				'_staff_member_title' => 'Director &lt;b&gt;&quot;Lead&quot;&lt;/b&gt;',
				'_staff_member_email' => '<a href="mailto:jane.doe+staff@example.com">jane.doe+staff@example.com</a>',
				'_staff_member_phone' => '+1 (555) 123-4567',
				'_staff_member_bio'   => 'First line. Bold &#038; link',
				'_staff_member_fb'    => '',
				'_staff_member_tw'    => '',
				'unknown'             => '',
			),
			$cells( $full )
		);
		$this->assertSame(
			array(
				'_staff_member_title' => '',
				'_staff_member_email' => '<a href="mailto:"></a>',
				'_staff_member_phone' => '',
				'_staff_member_bio'   => '',
				'_staff_member_fb'    => '',
				'_staff_member_tw'    => '',
				'unknown'             => '',
			),
			$cells( $empty )
		);
	}

	/*
	 * The shortcode's tag values.
	 */

	/**
	 * Render the shortcode and capture the values passed to the index-based filters.
	 *
	 * @return array[] Per staff member: array( 'single' => values, 'formatted' => values ).
	 */
	private function shortcode_filter_values() {
		$seen      = array();
		$single    = function ( $values, $post_id ) use ( &$seen ) {
			$seen[ $post_id ]['single'] = $values;
			return $values;
		};
		$formatted = function ( $values, $post_id ) use ( &$seen ) {
			$seen[ $post_id ]['formatted'] = $values;
			return $values;
		};
		add_filter( 'sslp_replace_single_values_filter', $single, 10, 2 );
		add_filter( 'sslp_replace_formatted_values_filter', $formatted, 10, 2 );

		$this->render_shortcode();

		remove_filter( 'sslp_replace_single_values_filter', $single, 10 );
		remove_filter( 'sslp_replace_formatted_values_filter', $formatted, 10 );

		foreach ( $seen as $post_id => $values ) {
			foreach ( $values as $kind => $list ) {
				$seen[ $post_id ][ $kind ] = array_map( array( $this, 'decode_antispambot' ), $list );
			}
		}

		return $seen;
	}

	public function test_shortcode_passes_the_same_values_to_the_index_based_filters() {
		$this->use_pretty_permalinks();
		$full  = $this->create_staff_member( array_merge( $this->full_member(), array( 'slug' => 'jane-doe', 'menu_order' => 0 ) ) );
		$empty = $this->create_staff_member(
			array(
				'name'       => 'No Meta',
				'slug'       => 'no-meta',
				'menu_order' => 1,
			)
		);

		$seen = $this->shortcode_filter_values();

		$this->assertSame( array( $full, $empty ), array_keys( $seen ) );

		$bio_kses = "First line.\n\n<strong>Bold</strong> &amp; bad()<a href=\"https://example.com\">link</a>";
		$this->assertSame(
			array(
				'single'    => array(
					'Jane &#8220;JD&#8221; Doe &amp; Co',
					'jane-doe',
					'',
					'Director &lt;b&gt;&quot;Lead&quot;&lt;/b&gt;',
					'jane.doe+staff@example.com',
					'+1 (555) 123-4567',
					$bio_kses,
					'https://facebook.com/janedoe',
					'https://twitter.com/janedoe',
				),
				'formatted' => array(
					'<h3 class="staff-member-name">Jane &#8220;JD&#8221; Doe &amp; Co</h3>',
					'<h4 class="staff-member-position">Director &lt;b&gt;&quot;Lead&quot;&lt;/b&gt;</h4>',
					'',
					'<a class="staff-member-email" href="mailto:jane.doe+staff@example.com" title="Email Jane &#8220;JD&#8221; Doe &amp; Co">jane.doe+staff@example.com</a>',
					'<div class="staff-member-bio">' . wpautop( $bio_kses ) . '</div>',
				),
			),
			$seen[ $full ]
		);
		$this->assertSame(
			array(
				'single'    => array( 'No Meta', 'no-meta', '', '', '', '', '', '', '' ),
				'formatted' => array( '<h3 class="staff-member-name">No Meta</h3>', '', '', '', '' ),
			),
			$seen[ $empty ]
		);
	}

	public function test_shortcode_photo_values_keep_their_positions() {
		$id = $this->create_staff_member(
			array(
				'name'  => 'Pic',
				'photo' => true,
			)
		);

		$seen = $this->shortcode_filter_values();
		$url  = wp_get_attachment_image_src( get_post_thumbnail_id( $id ), 'full' )[0];

		$this->assertSame( $url, $seen[ $id ]['single'][2] );
		$this->assertSame( '<img class="staff-member-photo" src="' . $url . '" alt = "Pic">', $seen[ $id ]['formatted'][2] );
	}

	public function test_shortcode_replaces_the_stored_tag_lists_not_the_registry_ones() {
		// A site whose stored list differs: the values still go by index, as in 2.x.
		update_option( '_staff_listing_default_tags', array( '[staff-name]', '[who]' ) );
		update_option( '_staff_listing_default_formatted_tags', array( '[big-name]' ) );
		$this->set_template( '[staff_loop][who]|[big-name]|[staff-position][/staff_loop]' );
		$this->create_staff_member(
			array(
				'name'     => 'Jane',
				'slug'     => 'jane',
				'position' => 'Boss',
			)
		);

		$this->assertStringContainsString( 'jane|<h3 class="staff-member-name">Jane</h3>|[staff-position]', $this->render_shortcode() );
	}
}
