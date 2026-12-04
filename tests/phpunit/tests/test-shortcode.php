<?php
/**
 * [simple-staff-list] behavior: attributes, template tags, escaping, filters and edge cases.
 *
 * The snapshot tests lock the full output; these pin down individual behaviors so a
 * failure says what broke.
 *
 * @package Simple_Staff_List
 */

/**
 * Shortcode behavior tests.
 *
 * @group shortcode
 */
class SSLP_Test_Shortcode extends SSLP_UnitTestCase {

	/**
	 * A template that prints one tag per staff member, separated by "|".
	 *
	 * @param string $tag Tag, e.g. '[staff-name]'.
	 */
	private function use_tag_template( $tag ) {
		$this->set_template( '[staff_loop]' . $tag . '|[/staff_loop]' );
	}

	/**
	 * Render with external CSS on, so the output is only the list.
	 *
	 * @param string $atts Attribute string.
	 * @return string
	 */
	private function render_list( $atts = '' ) {
		update_option( '_staff_listing_write_external_css', 'yes' );
		return $this->render_shortcode( $atts );
	}

	/**
	 * The text each staff member's loop markup produced, for a one-tag template.
	 *
	 * @param string $output Shortcode output.
	 * @return string[]
	 */
	private function tag_values( $output ) {
		preg_match_all( '#<div class="staff-member (?:even|odd)[^"]*">(.*?)\|</div> <!-- Close staff-member -->#s', $output, $matches );
		return $matches[1];
	}

	/*
	 * Wrapper markup and CSS.
	 */

	public function test_no_staff_members_outputs_only_the_inline_css() {
		update_option( '_staff_listing_write_external_css', 'no' );
		$this->set_css( 'div.staff-member { color: red; }' );

		$this->assertSame( '<style>div.staff-member { color: red; }</style>', $this->render_shortcode() );
	}

	public function test_no_staff_members_with_external_css_outputs_nothing() {
		$this->assertSame( '', $this->render_list() );
	}

	public function test_css_is_left_out_when_the_external_css_option_was_never_saved() {
		// Sites from before the option existed have never saved it; they've never had inline CSS.
		delete_option( '_staff_listing_write_external_css' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );

		$this->assertStringNotContainsString( '<style>', $this->render_shortcode() );
	}

	public function test_inline_css_is_unslashed() {
		update_option( '_staff_listing_write_external_css', 'no' );
		$this->set_css( '.a:before { content: "\201C"; }' );

		$this->assertSame( '<style>.a:before { content: "\201C"; }</style>', $this->render_shortcode() );
	}

	public function test_inline_css_cannot_close_the_style_element() {
		update_option( '_staff_listing_write_external_css', 'no' );
		$this->set_css( 'a { color: red; }</STYLE><script>alert(1)</script>' );

		$this->assertSame( '<style>a { color: red; }<\/STYLE><script>alert(1)</script></style>', $this->render_shortcode() );
	}

	public function test_inline_css_keeps_quotes_and_child_selectors() {
		update_option( '_staff_listing_write_external_css', 'no' );
		$this->set_css( 'div > p:after { content: ""; }' );

		$this->assertSame( '<style>div > p:after { content: ""; }</style>', $this->render_shortcode() );
	}

	public function test_list_wrapper_and_even_odd_last_classes() {
		$this->set_template( '[staff_loop][staff-name][/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'A', 'menu_order' => 1 ) );
		$this->create_staff_member( array( 'name' => 'B', 'menu_order' => 2 ) );
		$this->create_staff_member( array( 'name' => 'C', 'menu_order' => 3 ) );

		$this->assertSame(
			'<div class="staff-member-listing ">'
				. '<div class="staff-member even ">A</div> <!-- Close staff-member -->'
				. '<div class="staff-member odd ">B</div> <!-- Close staff-member -->'
				. '<div class="staff-member even  last">C</div> <!-- Close staff-member -->'
				. '</div> <!-- Close staff-member-listing -->',
			$this->render_list()
		);
	}

	public function test_wrap_class_is_added_to_each_staff_member() {
		$this->set_template( '[staff_loop][staff-name][/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'A', 'menu_order' => 1 ) );
		$this->create_staff_member( array( 'name' => 'B', 'menu_order' => 2 ) );

		$output = $this->render_list( 'wrap_class="team-card"' );

		$this->assertStringContainsString( '<div class="staff-member even team-card">A</div>', $output );
		$this->assertStringContainsString( '<div class="staff-member odd team-card last">B</div>', $output );
	}

	public function test_wrap_class_is_escaped() {
		$this->set_template( '[staff_loop][staff-name][/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'A' ) );

		$output = $this->render_list( 'wrap_class=\'x" onclick="alert(1)\'' );

		$this->assertStringContainsString( '<div class="staff-member even x&quot; onclick=&quot;alert(1) last">', $output );
	}

	public function test_template_markup_outside_the_loop_is_dropped() {
		$this->set_template( '<h2>Before</h2>[staff_loop]<p>[staff-name]</p>[/staff_loop]<h2>After</h2>' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );

		$output = $this->render_list();

		$this->assertStringContainsString( '<p>Jane</p>', $output );
		$this->assertStringNotContainsString( 'Before', $output );
		$this->assertStringNotContainsString( 'After', $output );
	}

	public function test_template_without_a_loop_outputs_empty_staff_member_wrappers() {
		$this->set_template( '<p>[staff-name]</p>' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );

		$this->assertSame(
			'<div class="staff-member-listing "><div class="staff-member even  last"></div> <!-- Close staff-member --></div> <!-- Close staff-member-listing -->',
			$this->render_list()
		);
	}

	public function test_shortcodes_in_the_template_are_run() {
		add_shortcode(
			'sslp_test_inner',
			function () {
				return 'INNER';
			}
		);
		$this->set_template( '[staff_loop][staff-name] [sslp_test_inner][/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );

		$output = $this->render_list();
		remove_shortcode( 'sslp_test_inner' );

		$this->assertStringContainsString( 'Jane INNER', $output );
	}

	public function test_unknown_tags_are_left_in_place() {
		$this->set_template( '[staff_loop][staff-name] [staff-unknown][/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );

		$this->assertStringContainsString( 'Jane [staff-unknown]', $this->render_list() );
	}

	public function test_template_is_unslashed() {
		$this->set_template( '[staff_loop]<span data-x="a\'b">[staff-name]</span>[/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );

		$this->assertStringContainsString( '<span data-x="a\'b">Jane</span>', $this->render_list() );
	}

	/*
	 * Which staff members are listed, and in what order.
	 */

	public function test_lists_published_staff_members_by_menu_order() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'Third', 'menu_order' => 3 ) );
		$this->create_staff_member( array( 'name' => 'First', 'menu_order' => 1 ) );
		$this->create_staff_member( array( 'name' => 'Second', 'menu_order' => 2 ) );
		$this->create_staff_member( array( 'name' => 'Draft', 'menu_order' => 0, 'post_status' => 'draft' ) );
		$this->create_staff_member( array( 'name' => 'Private', 'menu_order' => 0, 'post_status' => 'private' ) );
		self::factory()->post->create( array( 'post_title' => 'A regular post' ) );

		$this->assertSame( array( 'First', 'Second', 'Third' ), $this->tag_values( $this->render_list() ) );
	}

	/**
	 * @dataProvider data_order_values
	 *
	 * @param string   $order    The order attribute.
	 * @param string[] $expected Names in the expected order.
	 */
	public function test_order_attribute( $order, $expected ) {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'First', 'menu_order' => 1 ) );
		$this->create_staff_member( array( 'name' => 'Second', 'menu_order' => 2 ) );

		$this->assertSame( $expected, $this->tag_values( $this->render_list( 'order="' . $order . '"' ) ) );
	}

	public function data_order_values() {
		return array(
			'ASC'               => array( 'ASC', array( 'First', 'Second' ) ),
			'DESC'              => array( 'DESC', array( 'Second', 'First' ) ),
			'lowercase desc'    => array( 'desc', array( 'Second', 'First' ) ),
			'invalid means ASC' => array( 'RAND', array( 'First', 'Second' ) ),
			'empty means ASC'   => array( '', array( 'First', 'Second' ) ),
		);
	}

	public function test_lists_at_most_100_staff_members() {
		$this->set_template( '[staff_loop]x[/staff_loop]' );
		for ( $i = 1; $i <= 101; $i++ ) {
			$this->create_staff_member( array( 'name' => "Staff $i", 'menu_order' => $i ) );
		}

		$output = $this->render_list();

		$this->assertSame( 100, substr_count( $output, '<div class="staff-member ' ) );
		$this->assertSame( 1, substr_count( $output, ' last"' ) );
	}

	public function test_group_attribute_matches_the_group_slug_case_insensitively() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'Leader', 'groups' => array( 'Leadership' ) ) );
		$this->create_staff_member( array( 'name' => 'Other', 'groups' => array( 'Other' ) ) );
		$this->create_staff_member( array( 'name' => 'None' ) );

		$output = $this->render_list( 'group="LeaderShip"' );

		$this->assertSame( array( 'Leader' ), $this->tag_values( $output ) );
		// The listing gets the lowercased attribute as a class.
		$this->assertStringStartsWith( '<div class="staff-member-listing leadership">', $output );
	}

	public function test_group_attribute_with_a_name_works_when_the_slug_is_the_default() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'Support', 'groups' => array( 'Support Team' ) ) );

		$output = $this->render_list( 'group="Support Team"' );

		$this->assertSame( array( 'Support' ), $this->tag_values( $output ) );
		$this->assertStringStartsWith( '<div class="staff-member-listing support team">', $output );
	}

	public function test_group_attribute_with_a_name_lists_nobody_when_the_slug_differs() {
		$this->get_or_create_group( 'Support Team', 'support' );
		$this->create_staff_member( array( 'name' => 'Support', 'groups' => array( 'Support Team' ) ) );

		$this->assertSame( '', $this->render_list( 'group="Support Team"' ) );
		$this->assertStringContainsString( 'Support', $this->render_list( 'group="support"' ) );
	}

	public function test_unknown_group_lists_nobody() {
		$this->create_staff_member( array( 'name' => 'Jane', 'groups' => array( 'Leadership' ) ) );

		$this->assertSame( '', $this->render_list( 'group="nope"' ) );
	}

	public function test_group_class_is_escaped() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );
		// Drop the group from the query so the list renders, to see how the class is printed.
		add_filter(
			'sslp_query_args',
			function ( $args ) {
				unset( $args['staff-member-group'] );
				return $args;
			}
		);

		$output = $this->render_list( 'group=\'x" onclick="alert(1)\'' );

		$this->assertStringStartsWith( '<div class="staff-member-listing x&quot; onclick=&quot;alert(1)">', $output );
	}

	public function test_id_attribute_lists_only_that_staff_member() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );
		$sean = $this->create_staff_member( array( 'name' => 'Sean' ) );

		$output = $this->render_list( 'id="' . $sean . '"' );

		$this->assertSame( array( 'Sean' ), $this->tag_values( $output ) );
		$this->assertStringContainsString( '<div class="staff-member even  last">', $output );
	}

	public function test_id_attribute_with_a_draft_staff_member_lists_nobody() {
		$draft = $this->create_staff_member( array( 'name' => 'Draft', 'post_status' => 'draft' ) );
		$this->create_staff_member( array( 'name' => 'Jane' ) );

		$this->assertSame( '', $this->render_list( 'id="' . $draft . '"' ) );
	}

	/**
	 * @dataProvider data_ids_that_are_not_staff_members
	 *
	 * @param string $id_type Kind of ID.
	 */
	public function test_id_attribute_that_is_not_a_staff_member_lists_nobody( $id_type ) {
		$this->create_staff_member( array( 'name' => 'Jane', 'menu_order' => 1 ) );
		$this->create_staff_member( array( 'name' => 'Sean', 'menu_order' => 2 ) );

		switch ( $id_type ) {
			case 'post':
				$id = self::factory()->post->create();
				break;
			case 'page':
				$id = self::factory()->post->create( array( 'post_type' => 'page' ) );
				break;
			case 'missing':
				$id = 999999;
				break;
			default:
				$id = $id_type;
		}

		$this->assertSame( '', $this->render_list( 'id="' . $id . '"' ) );
	}

	public function data_ids_that_are_not_staff_members() {
		return array(
			'a regular post' => array( 'post' ),
			'a page'         => array( 'page' ),
			'no such post'   => array( 'missing' ),
			'zero'           => array( '0' ),
			'negative'       => array( '-5' ),
			'not a number'   => array( 'abc' ),
		);
	}

	public function test_id_attribute_that_is_not_a_staff_member_outputs_only_the_inline_css() {
		update_option( '_staff_listing_write_external_css', 'no' );
		$this->set_css( '.x {}' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );

		$this->assertSame( '<style>.x {}</style>', $this->render_shortcode( 'id="999999"' ) );
	}

	public function test_empty_id_attribute_lists_everyone() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'Jane', 'menu_order' => 1 ) );
		$this->create_staff_member( array( 'name' => 'Sean', 'menu_order' => 2 ) );

		$this->assertSame( array( 'Jane', 'Sean' ), $this->tag_values( $this->render_list( 'id=""' ) ) );
	}

	public function test_query_args_for_an_id_that_is_not_a_number() {
		$seen = null;
		add_filter(
			'sslp_query_args',
			function ( $args ) use ( &$seen ) {
				$seen = $args;
				return $args;
			}
		);

		$this->render_list( 'id="abc"' );

		$this->assertSame( array( 0 ), $seen['post__in'] );
		$this->assertArrayNotHasKey( 'p', $seen );
	}

	public function test_id_attribute_overrides_the_group_attribute() {
		// A query for one post ID is "singular", and WordPress skips taxonomy queries for those.
		$this->use_tag_template( '[staff-name]' );
		$jane = $this->create_staff_member( array( 'name' => 'Jane', 'groups' => array( 'Leadership' ) ) );

		$output = $this->render_list( 'id="' . $jane . '" group="other"' );

		$this->assertSame( array( 'Jane' ), $this->tag_values( $output ) );
		// The group still becomes the listing's class.
		$this->assertStringStartsWith( '<div class="staff-member-listing other">', $output );
	}

	/*
	 * Template tags.
	 */

	public function test_name_tags() {
		$this->set_template( '[staff_loop][staff-name]|[staff-name-formatted][/staff_loop]' );
		$this->create_staff_member( array( 'name' => "Sean O'Brien & Co" ) );

		$this->assertStringContainsString(
			'Sean O&#8217;Brien &amp; Co|<h3 class="staff-member-name">Sean O&#8217;Brien &amp; Co</h3>',
			$this->render_list()
		);
	}

	public function test_name_tags_escape_html_in_the_name() {
		// Titles saved by someone with unfiltered_html can contain markup.
		kses_remove_filters();
		$this->set_template( '[staff_loop][staff-name]|[staff-name-formatted]|[staff-photo-url][/staff_loop]' );
		$this->create_staff_member( array( 'name' => '<script>alert(1)</script>' ) );

		$output = $this->render_list();

		$this->assertStringNotContainsString( '<script>', $output );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;|<h3 class="staff-member-name">&lt;script&gt;alert(1)&lt;/script&gt;</h3>', $output );
	}

	public function test_name_slug_tag_with_pretty_permalinks() {
		$this->use_pretty_permalinks();
		$this->use_tag_template( '[staff-name-slug]' );
		$this->create_staff_member( array( 'name' => 'Jane Doe' ) );

		$this->assertSame( array( 'jane-doe' ), $this->tag_values( $this->render_list() ) );
	}

	public function test_name_slug_tag_with_plain_permalinks_is_the_query_string() {
		// basename() of http://example.org/?staff-member=jane-doe.
		$this->use_tag_template( '[staff-name-slug]' );
		$this->create_staff_member( array( 'name' => 'Jane Doe' ) );

		$this->assertSame( array( '?staff-member=jane-doe' ), $this->tag_values( $this->render_list() ) );
	}

	public function test_position_tags() {
		$this->set_template( '[staff_loop][staff-position]|[staff-position-formatted][/staff_loop]' );
		$this->create_staff_member( array( 'position' => 'Sales & "Marketing" <b>Lead</b>' ) );

		$this->assertStringContainsString(
			'Sales &amp; &quot;Marketing&quot; &lt;b&gt;Lead&lt;/b&gt;|<h4 class="staff-member-position">Sales &amp; &quot;Marketing&quot; &lt;b&gt;Lead&lt;/b&gt;</h4>',
			$this->render_list()
		);
	}

	public function test_empty_fields_output_nothing() {
		$this->set_template( '[staff_loop][staff-position]|[staff-position-formatted]|[staff-email]|[staff-email-link]|[staff-phone]|[staff-bio]|[staff-bio-formatted]|[staff-facebook]|[staff-twitter]|[staff-photo]|[staff-photo-url]|[/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'Empty' ) );

		$this->assertSame( array( '||||||||||' ), $this->tag_values( $this->render_list() ) );
	}

	public function test_email_tags_are_obfuscated() {
		$this->set_template( '[staff_loop][staff-email]|[staff-email-link][/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'Jane', 'email' => 'jane@example.com' ) );

		$output = $this->render_list();

		$this->assertStringContainsString(
			'jane@example.com|<a class="staff-member-email" href="mailto:jane@example.com" title="Email Jane">jane@example.com</a>',
			$this->decode_antispambot( $output )
		);
	}

	public function test_email_tags_escape_markup() {
		$this->set_template( '[staff_loop][staff-email]|[staff-email-link][/staff_loop]' );
		$this->create_staff_member( array( 'name' => 'Jane', 'email' => '"><script>alert(1)</script>' ) );

		$this->assertStringNotContainsString( '<script>', $this->render_list() );
	}

	public function test_phone_tag() {
		$this->use_tag_template( '[staff-phone]' );
		$this->create_staff_member( array( 'phone' => '+1 (555) 123-4567 <b>x</b>' ) );

		$this->assertSame( array( '+1 (555) 123-4567 &lt;b&gt;x&lt;/b&gt;' ), $this->tag_values( $this->render_list() ) );
	}

	public function test_bio_tags() {
		$this->set_template( '[staff_loop][staff-bio]|[staff-bio-formatted][/staff_loop]' );
		$this->create_staff_member( array( 'bio' => "First <em>para</em>.\n\nSecond para." ) );

		$this->assertStringContainsString(
			"First <em>para</em>.\n\nSecond para.|<div class=\"staff-member-bio\"><p>First <em>para</em>.</p>\n<p>Second para.</p>\n</div>",
			$this->render_list()
		);
	}

	public function test_bio_tags_strip_disallowed_html() {
		$this->set_template( '[staff_loop][staff-bio]|[staff-bio-formatted][/staff_loop]' );
		$this->create_staff_member( array( 'bio' => '<script>alert(1)</script><a href="javascript:alert(2)" onclick="x()">Link</a>' ) );

		$output = $this->render_list();

		$this->assertStringNotContainsString( '<script>', $output );
		$this->assertStringNotContainsString( 'javascript:', $output );
		$this->assertStringNotContainsString( 'onclick', $output );
		$this->assertStringContainsString( 'alert(1)<a href="alert(2)">Link</a>|', $output );
	}

	public function test_bio_kses_filter_changes_the_allowed_html() {
		$this->set_template( '[staff_loop][staff-bio]|[staff-bio-formatted][/staff_loop]' );
		$this->create_staff_member( array( 'bio' => '<strong>Bold</strong> <iframe src="https://example.com"></iframe>' ) );
		add_filter(
			'sslp_staff_member_bio_kses_allowed_html',
			function () {
				return array(
					'iframe' => array( 'src' => true ),
					'p'      => array(),
				);
			}
		);

		$this->assertStringContainsString(
			'Bold <iframe src="https://example.com"></iframe>|<div class="staff-member-bio"><p>Bold <iframe src="https://example.com"></iframe></p>',
			$this->render_list()
		);
	}

	/**
	 * @dataProvider data_facebook_urls
	 *
	 * @param string $saved    Saved value.
	 * @param string $expected Output.
	 */
	public function test_facebook_tag( $saved, $expected ) {
		$this->use_tag_template( '[staff-facebook]' );
		$this->create_staff_member( array( 'facebook' => $saved ) );

		$this->assertSame( array( $expected ), $this->tag_values( $this->render_list() ) );
	}

	public function data_facebook_urls() {
		return array(
			'full https URL'      => array( 'https://www.facebook.com/jane', 'https://www.facebook.com/jane' ),
			'http URL is kept'    => array( 'http://facebook.com/jane', 'http://facebook.com/jane' ),
			'no scheme gets https' => array( 'facebook.com/jane', 'https://facebook.com/jane' ),
			'javascript: removed' => array( 'javascript:alert(1)', '' ),
			'ampersand encoded'   => array( 'https://facebook.com/profile.php?id=1&sk=about', 'https://facebook.com/profile.php?id=1&#038;sk=about' ),
		);
	}

	public function test_twitter_tag_builds_a_twitter_url_from_the_username() {
		$this->use_tag_template( '[staff-twitter]' );
		$this->create_staff_member( array( 'twitter' => 'janedoe' ) );

		$this->assertSame( array( 'http://www.twitter.com/janedoe' ), $this->tag_values( $this->render_list() ) );
	}

	public function test_twitter_tag_escapes_the_username() {
		$this->use_tag_template( '[staff-twitter]' );
		$this->create_staff_member( array( 'twitter' => '"><script>alert(1)</script>' ) );

		$this->assertStringNotContainsString( '<script>', $this->render_list() );
	}

	public function test_photo_tags() {
		$this->set_template( '[staff_loop][staff-photo-url]|[staff-photo][/staff_loop]' );
		$jane          = $this->create_staff_member( array( 'name' => 'Jane "JD" Doe' ) );
		$attachment_id = $this->attach_photo( $jane );
		$url           = wp_get_attachment_image_src( $attachment_id, 'full' )[0];

		$this->assertStringContainsString(
			$url . '|<img class="staff-member-photo" src="' . $url . '" alt = "Jane &#8220;JD&#8221; Doe">',
			$this->render_list()
		);
	}

	public function test_image_size_attribute() {
		$this->use_tag_template( '[staff-photo-url]' );
		$jane          = $this->create_staff_member( array( 'name' => 'Jane' ) );
		$attachment_id = $this->attach_photo( $jane );

		$this->assertSame(
			array( wp_get_attachment_image_src( $attachment_id, 'thumbnail' )[0] ),
			$this->tag_values( $this->render_list( 'image_size="thumbnail"' ) )
		);
	}

	public function test_photo_tags_with_a_missing_attachment_output_nothing() {
		$this->set_template( '[staff_loop][staff-photo-url]|[staff-photo]|[/staff_loop]' );
		$jane = $this->create_staff_member( array( 'name' => 'Jane' ) );
		// A featured image that points to a post that isn't an image.
		update_post_meta( $jane, '_thumbnail_id', self::factory()->post->create() );

		$this->assertSame( array( '|<img class="staff-member-photo" src="" alt = "Jane">' ), $this->tag_values( $this->render_list_ignoring_warnings() ) );
	}

	/**
	 * Render while PHP warnings, notices and deprecations are suppressed, for characterizing
	 * paths that raise them.
	 *
	 * @return string
	 */
	private function render_list_ignoring_warnings() {
		$level = error_reporting( error_reporting() & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED );
		try {
			return $this->render_list();
		} finally {
			error_reporting( $level );
		}
	}

	/**
	 * @group known-bug
	 */
	public function test_photo_tags_with_a_missing_attachment_raise_no_php_warning() {
		$this->set_template( '[staff_loop][staff-photo-url]|[staff-photo]|[/staff_loop]' );
		$jane = $this->create_staff_member( array( 'name' => 'Jane' ) );
		update_post_meta( $jane, '_thumbnail_id', self::factory()->post->create() );

		// wp_get_attachment_image_src() returns false here, and the shortcode reads [0] from it.
		$this->assertSame( array( '|' ), $this->tag_values( $this->render_list() ) );
	}

	/*
	 * Filters.
	 */

	public function test_query_args_filter_receives_the_args_and_context() {
		$jane = $this->create_staff_member( array( 'name' => 'Jane' ) );
		$seen = array();
		add_filter(
			'sslp_query_args',
			function ( $args, $context ) use ( &$seen ) {
				$seen = array( $args, $context );
				return $args;
			},
			10,
			2
		);

		$this->render_list( 'group="Leadership" order="desc" id="' . $jane . '"' );

		$this->assertSame(
			array(
				array(
					'posts_per_page'     => 100,
					'orderby'            => 'menu_order',
					'post_status'        => 'publish',
					'order'              => 'DESC',
					'staff-member-group' => 'leadership',
					'p'                  => $jane,
				),
				'shortcode',
			),
			$seen
		);
	}

	public function test_query_args_filter_can_change_the_query() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'A', 'menu_order' => 1 ) );
		$this->create_staff_member( array( 'name' => 'B', 'menu_order' => 2 ) );
		add_filter(
			'sslp_query_args',
			function ( $args ) {
				$args['posts_per_page'] = 1;
				return $args;
			}
		);

		$this->assertSame( array( 'A' ), $this->tag_values( $this->render_list() ) );
	}

	public function test_query_args_filter_cannot_change_the_post_type() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );
		self::factory()->post->create( array( 'post_title' => 'A regular post' ) );
		add_filter(
			'sslp_query_args',
			function ( $args ) {
				$args['post_type'] = 'post';
				return $args;
			}
		);

		$this->assertSame( array( 'Jane' ), $this->tag_values( $this->render_list() ) );
	}

	public function test_query_args_filter_returning_a_non_array_is_ignored() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );
		add_filter( 'sslp_query_args', '__return_false' );

		$this->assertSame( array( 'Jane' ), $this->tag_values( $this->render_list() ) );
	}

	public function test_image_size_filter() {
		$this->use_tag_template( '[staff-photo-url]' );
		$jane          = $this->create_staff_member( array( 'name' => 'Jane' ) );
		$attachment_id = $this->attach_photo( $jane );
		$seen          = array();
		add_filter(
			'sslp_set_staff_image_size',
			function ( $size, $post_id ) use ( &$seen ) {
				$seen = array( $size, $post_id );
				return 'medium';
			},
			10,
			2
		);

		$output = $this->render_list( 'image_size="thumbnail"' );

		$this->assertSame( array( 'thumbnail', $jane ), $seen );
		$this->assertSame( array( wp_get_attachment_image_src( $attachment_id, 'medium' )[0] ), $this->tag_values( $output ) );
	}

	public function test_replace_single_values_filter() {
		$this->set_template( '[staff_loop][staff-name]|[staff-twitter][/staff_loop]' );
		$jane = $this->create_staff_member( array( 'name' => 'Jane', 'twitter' => 'jane' ) );
		$seen = array();
		add_filter(
			'sslp_replace_single_values_filter',
			function ( $values, $post_id ) use ( &$seen ) {
				$seen     = array( $values, $post_id );
				$values[0] = 'Changed';
				return $values;
			},
			10,
			2
		);

		$output = $this->render_list();

		$this->assertSame( array( array( 'Jane', '?staff-member=jane', '', '', '', '', '', '', 'http://www.twitter.com/jane' ), $jane ), $seen );
		$this->assertStringContainsString( 'Changed|http://www.twitter.com/jane', $output );
	}

	public function test_replace_formatted_values_filter() {
		$this->set_template( '[staff_loop][staff-name-formatted][/staff_loop]' );
		$jane = $this->create_staff_member( array( 'name' => 'Jane' ) );
		$seen = array();
		add_filter(
			'sslp_replace_formatted_values_filter',
			function ( $values, $post_id ) use ( &$seen ) {
				$seen      = array( $values, $post_id );
				$values[0] = '<h2>Jane</h2>';
				return $values;
			},
			10,
			2
		);

		$output = $this->render_list();

		$this->assertSame( array( array( '<h3 class="staff-member-name">Jane</h3>', '', '', '', '' ), $jane ), $seen );
		$this->assertStringContainsString( '<h2>Jane</h2>', $output );
	}

	public function test_single_loop_markup_filter() {
		$this->set_template( '[staff_loop][staff-name][/staff_loop]' );
		$jane = $this->create_staff_member( array( 'name' => 'Jane' ) );
		$seen = array();
		add_filter(
			'sslp_single_loop_markup_filter',
			function ( $markup, $post_id ) use ( &$seen ) {
				$seen = array( $markup, $post_id );
				return '<b>' . $markup . '</b>';
			},
			10,
			2
		);

		$output = $this->render_list();

		$this->assertSame( array( 'Jane', $jane ), $seen );
		$this->assertStringContainsString( '<b>Jane</b>', $output );
	}

	public function test_shortcode_atts_filter_runs() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'First', 'menu_order' => 1 ) );
		$this->create_staff_member( array( 'name' => 'Second', 'menu_order' => 2 ) );
		add_filter(
			'shortcode_atts_simple-staff-list',
			function ( $atts ) {
				$atts['order'] = 'DESC';
				return $atts;
			}
		);

		$this->assertSame( array( 'Second', 'First' ), $this->tag_values( $this->render_list() ) );
	}

	/*
	 * Context.
	 */

	public function test_shortcode_in_post_content() {
		$this->set_template( '[staff_loop][staff-name][/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );
		$this->create_staff_member( array( 'name' => 'Jane' ) );
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => "Our team:\n\n[simple-staff-list]",
			)
		);

		$this->go_to( get_permalink( $page ) );
		the_post();
		$content = apply_filters( 'the_content', get_the_content() );

		$this->assertStringContainsString( '<div class="staff-member-listing ">', $content );
		$this->assertStringContainsString( 'Jane', $content );
	}

	public function test_two_shortcodes_on_one_page_render_independently() {
		$this->use_tag_template( '[staff-name]' );
		$this->create_staff_member( array( 'name' => 'Leader', 'groups' => array( 'Leadership' ) ) );
		$this->create_staff_member( array( 'name' => 'Helper', 'groups' => array( 'Support' ) ) );
		update_option( '_staff_listing_write_external_css', 'yes' );

		$output = do_shortcode( '[simple-staff-list group="leadership"]---[simple-staff-list group="support"]' );
		list( $first, $second ) = explode( '---', $output );

		$this->assertSame( array( 'Leader' ), $this->tag_values( $first ) );
		$this->assertSame( array( 'Helper' ), $this->tag_values( $second ) );
	}

	public function test_global_post_is_restored_after_the_shortcode() {
		$this->create_staff_member( array( 'name' => 'Jane' ) );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $page ) );
		the_post();

		$this->render_list();

		$this->assertSame( $page, get_the_ID() );
	}
}
