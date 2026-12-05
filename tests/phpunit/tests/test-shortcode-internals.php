<?php
/**
 * [simple-staff-list] internals: the filters it runs, the values they get, and how the
 * output is returned.
 *
 * The filter fixtures in fixtures/shortcode-filters/ were captured from the 2.2.8 shortcode
 * code (before the 3.0 tag registry). They record every plugin filter the shortcode runs, in
 * order, with exactly the arguments it passes, so a refactor can't change what site code
 * hooked to them receives. Never regenerate them to make a test pass.
 *
 * @package Simple_Staff_List
 */

/**
 * Shortcode internals tests.
 *
 * @group shortcode
 * @group filter-pins
 */
class SSLP_Test_Shortcode_Internals extends SSLP_UnitTestCase {

	/**
	 * The template with every tag, as in the snapshot tests.
	 */
	const ALL_TAGS_TEMPLATE = '[staff_loop]<div>[staff-name]|[staff-name-slug]|[staff-photo-url]|[staff-position]|[staff-email]|[staff-phone]|[staff-bio]|[staff-facebook]|[staff-twitter]</div>[staff-name-formatted][staff-position-formatted][staff-photo][staff-email-link][staff-bio-formatted][/staff_loop]';

	/**
	 * The filters recorded: the plugin's own, plus the core shortcode_atts one it runs.
	 */
	const RECORDED_FILTERS = array(
		'shortcode_atts_simple-staff-list',
		'sslp_query_args',
		'sslp_set_staff_image_size',
		'sslp_staff_member_bio_kses_allowed_html',
		'sslp_replace_single_values_filter',
		'sslp_replace_formatted_values_filter',
		'sslp_single_loop_markup_filter',
	);

	/**
	 * Staff member post IDs by label, for making recorded IDs stable.
	 *
	 * @var int[]
	 */
	private $staff = array();

	public function set_up() {
		parent::set_up();

		$this->use_pretty_permalinks();
		$this->set_template( self::ALL_TAGS_TEMPLATE );

		$this->get_or_create_group( 'Leadership' );

		$this->staff['jane'] = $this->create_staff_member(
			array(
				'name'       => 'Jane "JD" <b>Doe</b> & Co',
				'slug'       => 'jane-doe',
				'menu_order' => 0,
				'position'   => 'Director <b>"Lead"</b> & O\'Brien',
				'email'      => 'jane.doe+staff@example.com',
				'phone'      => '+1 (555) <b>123</b>',
				'bio'        => "First line.\n\n<strong>Bold</strong> & <custom-tag>unknown</custom-tag><a href=\"https://example.com\" data-x=\"1\">link</a>",
				'facebook'   => 'facebook.com/janedoe',
				'twitter'    => 'jane"doe<b>',
				'groups'     => array( 'Leadership' ),
				'photo'      => true,
			)
		);

		$this->staff['empty'] = $this->create_staff_member(
			array(
				'name'       => 'No Meta',
				'slug'       => 'no-meta',
				'menu_order' => 1,
				'groups'     => array( 'Leadership' ),
			)
		);

		$this->staff['bad-email'] = $this->create_staff_member(
			array(
				'name'       => 'Old Data',
				'slug'       => 'old-data',
				'menu_order' => 2,
				'email'      => 'not an email <i>',
				'facebook'   => 'www.facebook.com/old data',
				'bio'        => 'Bio only',
			)
		);
	}

	/*
	 * Filter pins.
	 */

	/**
	 * Shortcode cases for the filter pins.
	 *
	 * @return array
	 */
	public function data_filter_cases() {
		return array(
			'default'   => array( 'default', '' ),
			'all-atts'  => array( 'all-atts', 'group="Leadership" order="desc" wrap_class="extra" image_size="thumbnail"' ),
			'one-by-id' => array( 'one-by-id', 'id="{jane}"' ),
		);
	}

	/**
	 * Every plugin filter gets exactly the arguments, in exactly the order, that 2.2.8 passed.
	 *
	 * @dataProvider data_filter_cases
	 *
	 * @param string $name       Fixture name.
	 * @param string $att_string Shortcode attributes.
	 */
	public function test_filters_receive_the_same_arguments_in_the_same_order( $name, $att_string ) {
		update_option( '_staff_listing_write_external_css', 'no' );

		$calls = $this->record_filter_calls(
			function () use ( $att_string ) {
				return $this->render_shortcode( str_replace( '{jane}', $this->staff['jane'], $att_string ) );
			}
		);

		$this->assertMatchesFixture( $name, $calls );
	}

	/**
	 * The output for these staff members, with harder values than the snapshot tests use.
	 *
	 * @dataProvider data_filter_cases
	 *
	 * @param string $name       Fixture name.
	 * @param string $att_string Shortcode attributes.
	 */
	public function test_output_matches_the_fixture( $name, $att_string ) {
		update_option( '_staff_listing_write_external_css', 'no' );

		$output = $this->render_shortcode( str_replace( '{jane}', $this->staff['jane'], $att_string ) );
		$output = $this->stabilize( $output );

		$this->assertMatchesFixture( $name, $output, 'html' );
	}

	public function test_bio_kses_filter_runs_for_the_formatted_bio_first() {
		// Both calls pass 'post', so only a callback that answers differently can tell them apart.
		$this->set_template( '[staff_loop][staff-bio-formatted]|[staff-bio][/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );
		$calls = 0;
		add_filter(
			'sslp_staff_member_bio_kses_allowed_html',
			function ( $allowed ) use ( &$calls ) {
				return 1 === ++$calls ? $allowed : array();
			}
		);

		$output = $this->render_shortcode( 'id="' . $this->staff['jane'] . '"' );

		$this->assertSame( 2, $calls );
		$this->assertStringContainsString(
			'<p><strong>Bold</strong> &amp; unknown<a href="https://example.com" data-x="1">link</a></p>' . "\n" . '</div>|First line.' . "\n\n" . 'Bold &amp; unknownlink</div>',
			$output
		);
	}

	/**
	 * With a callback on the new keyed filter that returns what it gets, the old filters still
	 * get exactly what 2.2.8 passed them.
	 *
	 * @dataProvider data_filter_cases
	 *
	 * @param string $name       Fixture name.
	 * @param string $att_string Shortcode attributes.
	 */
	public function test_a_pass_through_tag_value_callback_changes_nothing( $name, $att_string ) {
		update_option( '_staff_listing_write_external_css', 'no' );
		add_filter( 'sslp_staff_loop_tag_value', array( $this, 'return_the_value' ), 10, 3 );

		$output = '';
		$calls  = $this->record_filter_calls(
			function () use ( $att_string, &$output ) {
				$output = $this->render_shortcode( str_replace( '{jane}', $this->staff['jane'], $att_string ) );
			}
		);

		$this->assertMatchesFixture( $name, $calls );
		$this->assertMatchesFixture( $name, $this->stabilize( $output ), 'html' );
	}

	/**
	 * A sslp_staff_loop_tag_value callback that changes nothing.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public function return_the_value( $value ) {
		return $value;
	}

	/*
	 * The sslp_staff_loop_tag_value filter.
	 */

	public function test_tag_value_filter_gets_each_tags_raw_value_in_order() {
		$seen = array();
		add_filter(
			'sslp_staff_loop_tag_value',
			function ( $value, $tag, $post_id ) use ( &$seen ) {
				$seen[] = array( $tag, $value, $post_id );
				return $value;
			},
			10,
			3
		);

		$this->render_shortcode( 'id="' . $this->staff['jane'] . '"' );

		$jane  = $this->staff['jane'];
		$name  = get_the_title( $jane );
		$photo = wp_get_attachment_image_src( get_post_thumbnail_id( $jane ), 'full' )[0];
		$bio   = "First line.\n\n<strong>Bold</strong> & <custom-tag>unknown</custom-tag><a href=\"https://example.com\" data-x=\"1\">link</a>";

		$this->assertSame( 'Jane &#8220;JD&#8221; <b>Doe</b> &amp; Co', $name );
		$this->assertSame(
			array(
				array( 'staff-name', $name, $jane ),
				array( 'staff-name-slug', 'jane-doe', $jane ),
				array( 'staff-photo-url', $photo, $jane ),
				array( 'staff-name-formatted', $name, $jane ),
				array( 'staff-photo', $photo, $jane ),
				array( 'staff-position-formatted', 'Director <b>"Lead"</b> & O\'Brien', $jane ),
				array( 'staff-position', 'Director <b>"Lead"</b> & O\'Brien', $jane ),
				array( 'staff-email-link', 'jane.doe+staff@example.com', $jane ),
				array( 'staff-email', 'jane.doe+staff@example.com', $jane ),
				array( 'staff-phone', '+1 (555) <b>123</b>', $jane ),
				array( 'staff-bio-formatted', $bio, $jane ),
				array( 'staff-bio', $bio, $jane ),
				array( 'staff-facebook', 'facebook.com/janedoe', $jane ),
				array( 'staff-twitter', 'jane"doe<b>', $jane ),
			),
			$seen
		);
	}

	public function test_tag_value_filter_runs_once_per_tag_per_staff_member() {
		$tags = array();
		add_filter(
			'sslp_staff_loop_tag_value',
			function ( $value, $tag, $post_id ) use ( &$tags ) {
				$tags[ $post_id ][] = $tag;
				return $value;
			},
			10,
			3
		);

		$this->render_shortcode();

		$this->assertSame( array( $this->staff['jane'], $this->staff['empty'], $this->staff['bad-email'] ), array_keys( $tags ) );
		foreach ( $tags as $list ) {
			$this->assertCount( 14, $list );
			$this->assertCount( 14, array_unique( $list ) );
		}
	}

	public function test_tag_value_filter_gets_empty_strings_for_empty_fields() {
		$seen = array();
		add_filter(
			'sslp_staff_loop_tag_value',
			function ( $value, $tag ) use ( &$seen ) {
				$seen[ $tag ] = $value;
				return $value;
			},
			10,
			2
		);

		$this->render_shortcode( 'id="' . $this->staff['empty'] . '"' );

		$this->assertSame( 'No Meta', $seen['staff-name'] );
		unset( $seen['staff-name'], $seen['staff-name-formatted'], $seen['staff-name-slug'] );
		$this->assertSame( array_fill_keys( array_keys( $seen ), '' ), $seen );
	}

	public function test_tag_value_filter_results_are_escaped() {
		$this->set_template( '[staff_loop][staff-name]|[staff-position]|[staff-position-formatted]|[staff-phone]|[staff-twitter]|[staff-bio-formatted][/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );
		add_filter(
			'sslp_staff_loop_tag_value',
			function ( $value, $tag ) {
				if ( 'staff-twitter' === $tag ) {
					return 'new"name';
				}
				if ( 'staff-bio-formatted' === $tag ) {
					return 'New <em>bio</em> <custom-tag>x</custom-tag>';
				}
				return 'staff-name-slug' === $tag ? $value : '<i>"' . $tag . '" & co</i>';
			},
			10,
			2
		);

		$output = $this->render_shortcode( 'id="' . $this->staff['empty'] . '"' );

		$this->assertStringContainsString(
			'&lt;i&gt;&quot;staff-name&quot; &amp; co&lt;/i&gt;'
			. '|&lt;i&gt;&quot;staff-position&quot; &amp; co&lt;/i&gt;'
			. '|<h4 class="staff-member-position">&lt;i&gt;&quot;staff-position-formatted&quot; &amp; co&lt;/i&gt;</h4>'
			. '|&lt;i&gt;&quot;staff-phone&quot; &amp; co&lt;/i&gt;'
			. '|https://twitter.com/newname'
			. '|<div class="staff-member-bio"><p>New <em>bio</em> x</p>' . "\n" . '</div>',
			$output
		);
	}

	public function test_tag_value_filter_can_set_a_value_for_an_empty_field() {
		$this->set_template( '[staff_loop][staff-email-link]|[staff-facebook][/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );
		add_filter(
			'sslp_staff_loop_tag_value',
			function ( $value, $tag ) {
				if ( 'staff-email-link' === $tag ) {
					return 'office@example.com';
				}
				return 'staff-facebook' === $tag ? 'facebook.com/office' : $value;
			},
			10,
			2
		);

		$output = $this->decode_antispambot( $this->render_shortcode( 'id="' . $this->staff['empty'] . '"' ) );

		$this->assertStringContainsString( '<a class="staff-member-email" href="mailto:office@example.com" title="Email No Meta">office@example.com</a>|https://facebook.com/office', $output );
	}

	public function test_tag_value_filter_can_add_or_remove_the_photo() {
		$this->set_template( '[staff_loop][staff-photo]|[staff-photo-url]/[/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );
		add_filter(
			'sslp_staff_loop_tag_value',
			function ( $value, $tag, $post_id ) {
				if ( 'staff-photo' !== $tag && 'staff-photo-url' !== $tag ) {
					return $value;
				}
				return $post_id === $this->staff['empty'] ? 'https://example.com/a "b".jpg' : '';
			},
			10,
			3
		);

		$output = $this->render_shortcode( 'group="leadership"' );

		$this->assertStringContainsString( '<div class="staff-member even ">|/</div>', $output );
		$this->assertStringContainsString( '<img class="staff-member-photo" src="https://example.com/a%20b.jpg" alt = "No Meta">|https://example.com/a%20b.jpg/', $output );
	}

	/**
	 * Values callbacks commonly return for "no value".
	 *
	 * @return array
	 */
	public function data_no_values() {
		return array(
			'false'  => array( false ),
			'null'   => array( null ),
			'array'  => array( array( 'x' ) ),
			'object' => array( new stdClass() ),
		);
	}

	/**
	 * @dataProvider data_no_values
	 *
	 * @param mixed $no_value What the callback returns.
	 */
	public function test_tag_value_filter_treats_false_null_and_non_scalars_as_empty( $no_value ) {
		update_option( '_staff_listing_write_external_css', 'yes' );
		$returns  = '';
		$callback = function () use ( &$returns ) {
			return $returns;
		};
		add_filter( 'sslp_staff_loop_tag_value', $callback );
		$expected = $this->render_shortcode( 'id="' . $this->staff['jane'] . '"' );

		$returns = $no_value;
		$output  = $this->render_shortcode( 'id="' . $this->staff['jane'] . '"' );

		$this->assertSame( $expected, $output );
		$this->assertStringNotContainsString( '<img', $output );
		$this->assertStringNotContainsString( '<h4', $output );
		$this->assertStringNotContainsString( 'mailto:', $output );
		$this->assertStringNotContainsString( 'twitter.com', $output );
	}

	public function test_tag_value_filter_can_remove_the_photo_of_a_missing_image() {
		$this->set_template( '[staff_loop][staff-photo]|[/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );
		// A featured image that points to a post that isn't an image, so its URL is null.
		update_post_meta( $this->staff['empty'], '_thumbnail_id', self::factory()->post->create() );
		$level = error_reporting( error_reporting() & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED );

		try {
			// Unfiltered, it still gets the img, as in 2.x.
			$this->assertStringContainsString( '<img class="staff-member-photo" src="" alt = "No Meta">|', $this->render_shortcode( 'id="' . $this->staff['empty'] . '"' ) );

			add_filter(
				'sslp_staff_loop_tag_value',
				function ( $value, $tag ) {
					return 'staff-photo' === $tag ? '' : $value;
				},
				10,
				2
			);

			$this->assertStringContainsString( '<div class="staff-member even  last">|</div>', $this->render_shortcode( 'id="' . $this->staff['empty'] . '"' ) );
		} finally {
			error_reporting( $level );
		}
	}

	public function test_old_filters_get_the_escaped_tag_value_filter_results() {
		add_filter(
			'sslp_staff_loop_tag_value',
			function ( $value, $tag ) {
				return 'staff-name' === $tag || 'staff-name-formatted' === $tag ? 'A & B' : $value;
			},
			10,
			2
		);
		$seen = array();
		add_filter(
			'sslp_replace_single_values_filter',
			function ( $values ) use ( &$seen ) {
				$seen[] = $values[0];
				return $values;
			}
		);
		add_filter(
			'sslp_replace_formatted_values_filter',
			function ( $values ) use ( &$seen ) {
				$seen[] = $values[0];
				return $values;
			}
		);

		$this->render_shortcode( 'id="' . $this->staff['empty'] . '"' );

		$this->assertSame( array( 'A &amp; B', '<h3 class="staff-member-name">A &amp; B</h3>' ), $seen );
	}

	public function test_old_filters_still_have_the_last_word() {
		$this->set_template( '[staff_loop][staff-name][/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );
		add_filter(
			'sslp_staff_loop_tag_value',
			function () {
				return 'From the keyed filter';
			}
		);
		add_filter(
			'sslp_replace_single_values_filter',
			function ( $values ) {
				$values[0] = 'From the index filter';
				return $values;
			}
		);

		$this->assertStringContainsString( '>From the index filter</div>', $this->render_shortcode( 'id="' . $this->staff['empty'] . '"' ) );
	}

	/*
	 * Returned output and the $sslp_sc_output global.
	 */

	public function test_shortcode_returns_its_output_and_sets_the_global_to_it() {
		$GLOBALS['sslp_sc_output'] = 'stale';

		$output = $this->render_shortcode();

		$this->assertStringContainsString( '<div class="staff-member-listing ">', $output );
		$this->assertSame( $output, $GLOBALS['sslp_sc_output'] );
	}

	public function test_callback_returns_the_output_as_a_string() {
		update_option( '_staff_listing_write_external_css', 'yes' );

		$output = $this->get_public()->staff_member_simple_staff_list_shortcode_callback( array( 'id' => (string) $this->staff['empty'] ) );

		$this->assertIsString( $output );
		$this->assertStringStartsWith( '<div class="staff-member-listing ">', $output );
		$this->assertSame( $output, $GLOBALS['sslp_sc_output'] );
	}

	public function test_callback_with_no_attributes_uses_the_defaults() {
		update_option( '_staff_listing_write_external_css', 'yes' );

		$expected = $this->stabilize( $this->render_shortcode() );

		$this->assertSame( $expected, $this->stabilize( $this->get_public()->staff_member_simple_staff_list_shortcode_callback() ) );
		$this->assertSame( $expected, $this->stabilize( $this->get_public()->staff_member_simple_staff_list_shortcode_callback( '' ) ) );
	}

	public function test_global_is_an_empty_string_when_nothing_is_listed() {
		update_option( '_staff_listing_write_external_css', 'yes' );
		$GLOBALS['sslp_sc_output'] = 'stale';

		$this->assertSame( '', $this->render_shortcode( 'group="nobody"' ) );
		$this->assertSame( '', $GLOBALS['sslp_sc_output'] );
	}

	public function test_global_holds_the_last_shortcodes_output() {
		update_option( '_staff_listing_write_external_css', 'yes' );

		$first  = $this->render_shortcode( 'id="' . $this->staff['jane'] . '"' );
		$second = $this->render_shortcode( 'id="' . $this->staff['empty'] . '"' );

		$this->assertNotSame( $first, $second );
		$this->assertSame( $second, $GLOBALS['sslp_sc_output'] );
	}

	public function test_global_can_be_read_by_code_hooked_after_the_shortcode() {
		update_option( '_staff_listing_write_external_css', 'yes' );
		$seen = null;
		$hook = function ( $output, $tag ) use ( &$seen ) {
			if ( 'simple-staff-list' === $tag ) {
				$seen = $GLOBALS['sslp_sc_output'];
			}
			return $output;
		};
		add_filter( 'do_shortcode_tag', $hook, 10, 2 );

		$output = $this->render_shortcode();

		$this->assertSame( $output, $seen );
	}

	/*
	 * Parser behavior that the tag registry must keep.
	 */

	public function test_a_tag_inside_an_earlier_tags_value_is_replaced_too() {
		// str_replace() works through the tags in order, so a value containing a later tag is
		// replaced again. The formatted tags are replaced after all the single ones, so a single
		// tag inside a formatted value (the email link's title) stays as it is.
		$this->set_template( '[staff_loop][staff-name]/[staff-position-formatted]|[/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );
		$id = $this->create_staff_member(
			array(
				'name'     => '[staff-position] [staff-email-link] [staff-name-slug]',
				'slug'     => 'tagged',
				'position' => 'Boss [staff-name]',
				'email'    => 'a@example.com',
			)
		);

		$output = $this->decode_antispambot( $this->render_shortcode( 'id="' . $id . '"' ) );

		$this->assertSame(
			'<div class="staff-member-listing "><div class="staff-member even  last">'
			. 'Boss [staff-name] <a class="staff-member-email" href="mailto:a@example.com" title="Email [staff-position] [staff-email-link] [staff-name-slug]">a@example.com</a> tagged'
			. '/<h4 class="staff-member-position">Boss [staff-name]</h4>|'
			. '</div> <!-- Close staff-member --></div> <!-- Close staff-member-listing -->',
			$output
		);
	}

	public function test_shortcodes_inside_values_are_run() {
		add_shortcode(
			'sslp_test_value',
			function () {
				return 'RAN';
			}
		);
		$this->set_template( '[staff_loop][staff-position]|[/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );
		$id = $this->create_staff_member( array( 'position' => 'Lead [sslp_test_value]' ) );

		$output = $this->render_shortcode( 'id="' . $id . '"' );
		remove_shortcode( 'sslp_test_value' );

		$this->assertStringContainsString( '>Lead RAN|</div>', $output );
	}

	/**
	 * Run a callback and record each call to the recorded filters.
	 *
	 * @param callable $callback Code to run.
	 * @return array Each call as array( filter name, arguments ), with IDs and URLs made stable.
	 */
	private function record_filter_calls( $callback ) {
		$calls    = array();
		$recorder = function ( $hook_name, ...$args ) use ( &$calls ) {
			if ( in_array( $hook_name, self::RECORDED_FILTERS, true ) ) {
				$calls[] = array( $hook_name, $args );
			}
		};

		// "all" runs before any callback, with exactly the arguments apply_filters() was given.
		add_action( 'all', $recorder, 10, 99 );
		try {
			$callback();
		} finally {
			remove_action( 'all', $recorder, 10 );
		}

		return array_map( array( $this, 'stabilize_call' ), $calls );
	}

	/**
	 * Replace run-specific values in a recorded call: post IDs, upload paths, antispambot().
	 *
	 * @param array $call array( filter name, arguments ).
	 * @return array
	 */
	private function stabilize_call( $call ) {
		list( $hook_name, $args ) = $call;

		$labels = array_flip( $this->staff );

		// The post ID is the second argument of these filters.
		if ( in_array( $hook_name, array( 'sslp_set_staff_image_size', 'sslp_replace_single_values_filter', 'sslp_replace_formatted_values_filter', 'sslp_single_loop_markup_filter' ), true ) ) {
			$args[1] = isset( $labels[ $args[1] ] ) ? '{post:' . $labels[ $args[1] ] . '}' : $args[1];
		}
		if ( 'sslp_query_args' === $hook_name && isset( $args[0]['p'] ) && isset( $labels[ $args[0]['p'] ] ) ) {
			$args[0]['p'] = '{post:' . $labels[ $args[0]['p'] ] . '}';
		}
		if ( 'shortcode_atts_simple-staff-list' === $hook_name ) {
			foreach ( array( 0, 2 ) as $index ) {
				if ( isset( $args[ $index ]['id'] ) && isset( $labels[ (int) $args[ $index ]['id'] ] ) ) {
					$args[ $index ]['id'] = '{post:' . $labels[ (int) $args[ $index ]['id'] ] . '}';
				}
			}
		}

		array_walk_recursive(
			$args,
			function ( &$value ) {
				if ( is_string( $value ) ) {
					// antispambot() writes each character as itself or as a numeric entity, at
					// random. Turn every ASCII numeric entity into the character, escaped as
					// esc_html() escapes it, so both forms match. A character that was never
					// escaped stays raw, so missing escaping still shows.
					$value = preg_replace_callback(
						'/&#0*(\d+);/',
						function ( $m ) {
							return (int) $m[1] < 128 ? htmlspecialchars( chr( (int) $m[1] ), ENT_QUOTES ) : $m[0];
						},
						$value
					);
					$value = preg_replace( '#/uploads/\d{4}/\d{2}/#', '/uploads/YYYY/MM/', $value );
					$value = preg_replace( '#canola(?:-\d+)?(-\d+x\d+)?\.jpg#', 'canola$1.jpg', $value );
				}
			}
		);

		return array( $hook_name, $args );
	}

	/**
	 * Make output stable between runs, as stabilize_call() does for recorded arguments.
	 *
	 * @param string $html Output.
	 * @return string
	 */
	private function stabilize( $html ) {
		return $this->stabilize_call( array( 'output', array( $html ) ) )[1][0];
	}

	/**
	 * Compare recorded calls with a fixture file.
	 *
	 * A missing file is written outside CI (and the test marked incomplete), as the snapshot
	 * tests do. There's deliberately no way to rewrite an existing one.
	 *
	 * @param string $name      Fixture name.
	 * @param mixed  $actual    Recorded calls, or output.
	 * @param string $extension 'json' for recorded calls (encoded here), 'html' for output.
	 */
	private function assertMatchesFixture( $name, $actual, $extension = 'json' ) {
		$name = $name . '.' . $extension;
		$file = SSLP_TESTS_DIR . '/phpunit/fixtures/shortcode-filters/' . $name;
		if ( 'json' === $extension ) {
			$actual = wp_json_encode( $actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
		}

		if ( ! file_exists( $file ) && ! getenv( 'CI' ) ) {
			wp_mkdir_p( dirname( $file ) );
			file_put_contents( $file, $actual ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->markTestIncomplete( "Fixture $name was missing, so it was written. Review it and run the tests again." );
		}

		$this->assertFileExists( $file, "Fixture $name is missing." );
		$this->assertSame( file_get_contents( $file ), $actual, "Differs from fixture $name." ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
