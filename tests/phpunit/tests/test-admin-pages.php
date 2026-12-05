<?php
/**
 * The plugin's admin pages: Order, Templates, Usage, Options and Export.
 *
 * The Templates and Options pages also save their settings when the form is posted.
 *
 * @package Simple_Staff_List
 */

/**
 * Admin page tests.
 *
 * @group admin
 * @group admin-pages
 */
class SSLP_Test_Admin_Pages extends SSLP_UnitTestCase {

	/**
	 * The theme file the Templates page writes when external CSS is on.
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
		parent::tear_down();
	}

	private function remove_css_file() {
		if ( file_exists( $this->css_file ) ) {
			unlink( $this->css_file );
		}
	}

	/**
	 * Post a form the way the browser does: slashed values plus a nonce.
	 *
	 * @param array  $fields       Unslashed field values.
	 * @param string $nonce_action Nonce action.
	 * @param string $nonce_name   Nonce field name.
	 */
	private function post_form( $fields, $nonce_action, $nonce_name ) {
		$_POST                = wp_slash( $fields );
		$_POST[ $nonce_name ] = wp_create_nonce( $nonce_action );
		$_REQUEST             = $_POST;
	}

	private function post_template_form( $fields ) {
		$this->post_form( $fields, 'staff-member-template', 'staff-list-template' );
	}

	private function post_options_form( $fields ) {
		$this->post_form( $fields, 'staff-member-options', 'staff-list-options' );
	}

	/**
	 * Take away unfiltered_html, as on multisite or with DISALLOW_UNFILTERED_HTML.
	 */
	private function remove_unfiltered_html() {
		add_filter(
			'map_meta_cap',
			function ( $caps, $cap ) {
				return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);
	}

	/*
	 * Templates page: showing.
	 */

	public function test_templates_page_lists_the_template_tags() {
		$output = $this->render_admin_page( 'template' );

		$this->assertStringContainsString( '<ul class="sslp-tag-list"><li>[staff-name]</li><li>[staff-name-slug]</li><li>[staff-photo-url]</li><li>[staff-position]</li><li>[staff-email]</li><li>[staff-phone]</li><li>[staff-bio]</li><li>[staff-facebook]</li><li>[staff-twitter]</li></ul>', $output );
		$this->assertStringContainsString( '<ul class="sslp-tag-list"><li>[staff-name-formatted]</li><li>[staff-position-formatted]</li><li>[staff-photo]</li><li>[staff-email-link]</li><li>[staff-bio-formatted]</li></ul>', $output );
	}

	public function test_templates_page_shows_the_saved_template_and_css() {
		$this->set_template( '[staff_loop]<p class="x">[staff-name]</p></textarea>[/staff_loop]' );
		$this->set_css( '.a:before { content: "\201C"; }' );

		$output = $this->render_admin_page( 'template' );

		$this->assertStringContainsString( '<textarea name="staff-listing-html" cols="120" rows="16">[staff_loop]&lt;p class=&quot;x&quot;&gt;[staff-name]&lt;/p&gt;&lt;/textarea&gt;[/staff_loop]</textarea>', $output );
		$this->assertStringContainsString( '<textarea name="staff-listing-css" cols="120" rows="16">.a:before { content: &quot;\201C&quot;; }</textarea>', $output );
		$this->assertStringContainsString( '<input type="checkbox" name="write-external-css" id="write-external-css" value="yes"  />', $output );
	}

	public function test_templates_page_shows_the_defaults() {
		$output = $this->render_admin_page( 'template' );

		$this->assertStringContainsString( '<pre>' . htmlspecialchars( get_option( '_staff_listing_default_html' ) ) . '</pre>', $output );
		$this->assertStringContainsString( '<pre>' . htmlspecialchars( get_option( '_staff_listing_default_css' ) ) . '</pre>', $output );
	}

	public function test_templates_page_has_a_valid_nonce() {
		$output = $this->render_admin_page( 'template' );

		preg_match( '#name="staff-list-template" value="([^"]+)"#', $output, $m );
		$this->assertSame( 1, wp_verify_nonce( $m[1], 'staff-member-template' ) );
	}

	public function test_templates_page_with_external_css_reads_the_theme_file() {
		update_option( '_staff_listing_write_external_css', 'yes' );
		$this->set_css( 'old {}' );
		file_put_contents( $this->css_file, '.from-file:before { content: "\201C"; }' );

		$output = $this->render_admin_page( 'template' );

		$this->assertStringContainsString( '<textarea name="staff-listing-css" cols="120" rows="16">.from-file:before { content: &quot;\201C&quot;; }</textarea>', $output );
		$this->assertStringContainsString( 'value="yes" checked />', $output );
		// The option is updated from the file, stored slashed like the form saves it.
		$this->assertSame( '.from-file:before { content: "\201C"; }', stripslashes( get_option( '_staff_listing_custom_css' ) ) );
	}

	public function test_templates_page_with_external_css_and_no_theme_file_writes_the_default_css() {
		update_option( '_staff_listing_write_external_css', 'yes' );
		$this->set_css( 'old {}' );

		$this->render_admin_page( 'template' );

		$default = get_option( '_staff_listing_default_css' );
		$this->assertSame( $default, file_get_contents( $this->css_file ) );
		$this->assertSame( $default, stripslashes( get_option( '_staff_listing_custom_css' ) ) );
	}

	/*
	 * Templates page: saving.
	 */

	public function test_templates_page_saves_the_template_and_css() {
		$html = '[staff_loop]<div class="card" data-x=\'1\'>[staff-name] <script>track()</script></div>[/staff_loop]';
		$css  = '.card > h3:before { content: "\201C"; }';
		$this->post_template_form(
			array(
				'staff-listing-html' => $html,
				'staff-listing-css'  => $css,
			)
		);

		$output = $this->render_admin_page( 'template' );

		// Stored slashed, as posted, and read back with stripslashes_deep().
		$this->assertSame( $html, stripslashes_deep( get_option( '_staff_listing_custom_html' ) ) );
		$this->assertSame( $css, stripslashes_deep( get_option( '_staff_listing_custom_css' ) ) );
		$this->assertSame( 'no', get_option( '_staff_listing_write_external_css' ) );
		$this->assertStringContainsString( esc_textarea( $html ), $output );
		$this->assertFileDoesNotExist( $this->css_file );
	}

	public function test_saved_template_is_used_by_the_shortcode() {
		$this->post_template_form(
			array(
				'staff-listing-html' => '[staff_loop]<em class="n">[staff-name]</em>[/staff_loop]',
				'staff-listing-css'  => '.n { color: red; }',
			)
		);
		$this->render_admin_page( 'template' );
		$this->create_staff_member( array( 'name' => "Sean O'Brien" ) );

		$this->assertSame(
			'<style>.n { color: red; }</style><div class="staff-member-listing "><div class="staff-member even  last"><em class="n">Sean O&#8217;Brien</em></div> <!-- Close staff-member --></div> <!-- Close staff-member-listing -->',
			do_shortcode( '[simple-staff-list]' )
		);
	}

	public function test_templates_page_filters_the_template_for_users_without_unfiltered_html() {
		$this->remove_unfiltered_html();
		$this->post_template_form(
			array(
				'staff-listing-html' => '[staff_loop]<div class="card" onclick="x()">[staff-name]<script>track()</script></div>[/staff_loop]',
				'staff-listing-css'  => '',
			)
		);

		$this->render_admin_page( 'template' );

		$this->assertSame( '[staff_loop]<div class="card">[staff-name]track()</div>[/staff_loop]', stripslashes_deep( get_option( '_staff_listing_custom_html' ) ) );
	}

	public function test_templates_page_ignores_fields_that_are_not_strings() {
		$this->set_template( 'kept' );
		$this->set_css( 'kept {}' );
		$this->post_template_form(
			array(
				'staff-listing-html' => array( 'x' ),
				'staff-listing-css'  => array( 'y' ),
			)
		);

		$this->render_admin_page( 'template' );

		$this->assertSame( 'kept', stripslashes_deep( get_option( '_staff_listing_custom_html' ) ) );
		$this->assertSame( 'kept {}', stripslashes_deep( get_option( '_staff_listing_custom_css' ) ) );
	}

	public function test_templates_page_keeps_fields_that_are_missing() {
		$this->set_template( 'kept' );
		$this->set_css( 'kept {}' );
		$this->post_template_form( array( 'something-else' => 'x' ) );

		$this->render_admin_page( 'template' );

		$this->assertSame( 'kept', stripslashes_deep( get_option( '_staff_listing_custom_html' ) ) );
		$this->assertSame( 'kept {}', stripslashes_deep( get_option( '_staff_listing_custom_css' ) ) );
		// The checkbox wasn't sent, so external CSS is turned off.
		$this->assertSame( 'no', get_option( '_staff_listing_write_external_css' ) );
	}

	public function test_templates_page_writes_the_theme_file_when_external_css_is_checked() {
		$css = '.a:before { content: "\201C"; }';
		$this->post_template_form(
			array(
				'staff-listing-html' => '[staff_loop][staff-name][/staff_loop]',
				'staff-listing-css'  => $css,
				'write-external-css' => 'yes',
			)
		);

		$output = $this->render_admin_page( 'template' );

		$this->assertSame( 'yes', get_option( '_staff_listing_write_external_css' ) );
		$this->assertSame( $css, file_get_contents( $this->css_file ) );
		$this->assertStringContainsString( 'value="yes" checked />', $output );
	}

	public function test_templates_page_stores_the_posted_checkbox_value_as_is() {
		$this->post_template_form(
			array(
				'staff-listing-html' => '[staff_loop][staff-name][/staff_loop]',
				'staff-listing-css'  => '',
				'write-external-css' => 'on',
			)
		);

		$this->render_admin_page( 'template' );

		$this->assertSame( 'on', get_option( '_staff_listing_write_external_css' ) );
		$this->assertFileExists( $this->css_file );
	}

	public function test_templates_page_rejects_a_post_without_a_valid_nonce() {
		$this->set_template( 'kept' );
		$_POST    = array( 'staff-listing-html' => 'changed' );
		$_REQUEST = $_POST;

		try {
			$this->render_admin_page( 'template' );
			$this->fail( 'Expected wp_die().' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 'kept', get_option( '_staff_listing_custom_html' ) );
		}
	}

	/*
	 * Options page.
	 */

	public function test_options_page_shows_the_current_options() {
		update_option( '_staff_listing_custom_slug', 'team' );
		update_option( '_staff_listing_custom_name_plural', 'Our "Team"' );
		update_option( '_staff_listing_custom_name_singular', 'Member' );

		$output = $this->render_admin_page( 'options' );

		$this->assertStringContainsString( '<input type="text" name="staff-listing-slug" value="team">', $output );
		$this->assertStringContainsString( '<input type="text" name="staff-listing-name-plural" value="Our &quot;Team&quot;">', $output );
		$this->assertStringContainsString( '<input type="text" name="staff-listing-name-singular" value="Member">', $output );
		$this->assertStringNotContainsString( 'sslp_flush_rewrite_rules', $output );
	}

	public function test_options_page_shows_the_staff_members_url() {
		update_option( '_staff_listing_custom_slug', 'team' );

		$output = $this->render_admin_page( 'options' );

		$this->assertStringContainsString( 'The current URL is: http://example.org/team/</p>', $output );
	}

	public function test_options_page_url_uses_the_home_url() {
		// WordPress in a subfolder: the staff pages are under the home URL, not the WordPress URL.
		update_option( 'siteurl', 'http://example.org/wp' );
		update_option( '_staff_listing_custom_slug', 'team' );

		$this->assertStringContainsString( 'The current URL is: http://example.org/team/</p>', $this->render_admin_page( 'options' ) );
	}

	public function test_options_page_url_falls_back_to_the_default_slug() {
		update_option( '_staff_listing_custom_slug', '' );

		$this->assertStringContainsString( 'The current URL is: http://example.org/staff-members/</p>', $this->render_admin_page( 'options' ) );
	}

	public function test_options_page_url_is_escaped() {
		update_option( '_staff_listing_custom_slug', '/team"><b>x</b>/' );

		$output = $this->render_admin_page( 'options' );

		// The slug is registered as esc_html() leaves it, without the slashes at its ends, so the
		// real URL has entities in it. They're shown as they are, escaped once more.
		$this->assertStringContainsString( 'The current URL is: http://example.org/team&amp;quot;&amp;gt;&amp;lt;b&amp;gt;x&amp;lt;/b&amp;gt;/</p>', $output );
		$this->assertStringNotContainsString( '<b>', $output );
	}

	public function test_options_page_url_after_saving_a_new_slug() {
		$this->post_options_form( array( 'staff-listing-slug' => 'our-team' ) );

		$this->assertStringContainsString( 'The current URL is: http://example.org/our-team/</p>', $this->render_admin_page( 'options' ) );
	}

	public function test_options_page_saves_sanitized_options() {
		$this->post_options_form(
			array(
				'staff-listing-slug'          => ' Our-Team <b>x</b> ',
				'staff-listing-name-plural'   => 'Our "Team"',
				'staff-listing-name-singular' => "O'Member",
			)
		);

		$output = $this->render_admin_page( 'options' );

		// sanitize_text_field() keeps case and the slashes WordPress added, so the options are stored slashed.
		$this->assertSame( 'Our-Team x', get_option( '_staff_listing_custom_slug' ) );
		$this->assertSame( 'Our \"Team\"', get_option( '_staff_listing_custom_name_plural' ) );
		$this->assertSame( "O\\'Member", get_option( '_staff_listing_custom_name_singular' ) );
		$this->assertStringContainsString( 'name="staff-listing-name-plural" value="Our &quot;Team&quot;"', $output );
		$this->assertStringContainsString( 'name="staff-listing-name-singular" value="O&#039;Member"', $output );
	}

	public function test_options_page_asks_for_a_rewrite_flush_after_saving() {
		$this->post_options_form( array( 'staff-listing-slug' => 'team' ) );

		$output = $this->render_admin_page( 'options' );

		preg_match( "#'security': '([^']+)'#", $output, $m );
		$this->assertStringContainsString( "'action': 'sslp_flush_rewrite_rules'", $output );
		$this->assertSame( 1, wp_verify_nonce( $m[1], 'sslp_flush_rewrite_rules' ) );
	}

	public function test_options_page_saves_missing_fields_as_empty() {
		update_option( '_staff_listing_custom_name_plural', 'Team' );
		$this->post_options_form( array( 'staff-listing-slug' => 'team' ) );

		$this->render_admin_page( 'options' );

		$this->assertSame( '', get_option( '_staff_listing_custom_name_plural' ) );
	}

	public function test_options_page_rejects_a_post_without_a_valid_nonce() {
		update_option( '_staff_listing_custom_slug', 'kept' );
		$_POST    = array( 'staff-listing-slug' => 'changed' );
		$_REQUEST = $_POST;

		try {
			$this->render_admin_page( 'options' );
			$this->fail( 'Expected wp_die().' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 'kept', get_option( '_staff_listing_custom_slug' ) );
		}
	}

	/*
	 * Order page.
	 */

	public function test_order_page_lists_staff_members_in_menu_order() {
		set_current_screen( 'staff-member_page_staff-member-order' );
		$second = $this->create_staff_member( array( 'name' => 'Second', 'menu_order' => 2, 'position' => 'Lead <b>', 'email' => 'b@example.com', 'phone' => '555' ) );
		$first  = $this->create_staff_member( array( 'name' => 'First', 'menu_order' => 1, 'bio' => '<p>One two three four five six seven eight nine ten eleven</p>' ) );
		$draft  = $this->create_staff_member( array( 'name' => 'Draft', 'menu_order' => 3, 'post_status' => 'draft' ) );

		$output = $this->render_admin_page( 'order' );
		set_current_screen( 'front' );

		preg_match_all( '#<tr id="post-(\d+)">#', $output, $m );
		// Drafts are listed too, so they keep their place.
		$this->assertSame( array( (string) $first, (string) $second, (string) $draft ), $m[1] );
		$this->assertStringContainsString( '<td class="column-title">Lead &lt;b&gt;</td>', $output );
		$this->assertStringContainsString( '<td class="column-email">b@example.com</td>', $output );
		$this->assertStringContainsString( '<td class="column-bio">One two three four five six seven eight nine ten &#8230;</td>', $output );
		$this->assertStringContainsString( '<td class="column-name"><strong>First</strong></td>', $output );
	}

	public function test_order_page_shows_the_photo() {
		$this->create_staff_member( array( 'photo' => true ) );

		$output = $this->render_admin_page( 'order' );

		$this->assertMatchesRegularExpression( '#<td class="column-photo">\s*<img width="75" height="75" src="[^"]*canola-150x150\.jpg"#', $output );
	}

	public function test_order_page_has_the_nonce_the_handler_checks() {
		$this->create_staff_member();

		$output = $this->render_admin_page( 'order' );

		preg_match( '#id="sslp-order" name="sslp-order" value="([^"]+)"#', $output, $m );
		$this->assertSame( 1, wp_verify_nonce( $m[1], 'sslp-order' ) );
		$this->assertStringContainsString( '<table class="wp-list-table widefat fixed posts sslp-order" id="sortable-table">', $output );
	}

	public function test_order_page_without_staff_members() {
		$output = $this->render_admin_page( 'order' );

		$this->assertStringContainsString( 'No staff members found, why not <a href="post-new.php?post_type=staff-member">create one?</a>', $output );
		$this->assertStringNotContainsString( 'sortable-table', $output );
	}

	public function test_order_page_restores_the_global_post() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->create_staff_member();
		$this->go_to( get_permalink( $page ) );
		the_post();

		$this->render_admin_page( 'order' );

		$this->assertSame( $page, get_the_ID() );
	}

	/*
	 * Usage and Export pages.
	 */

	public function test_usage_page_documents_each_attribute() {
		$output = $this->render_admin_page( 'usage' );

		foreach ( array( '[simple-staff-list]', '[simple-staff-list group="Robots"]', '[simple-staff-list id=12]', '[simple-staff-list wrap_class="clearfix"]', '[simple-staff-list order="ASC"]', '[simple-staff-list image_size=thumbnail]' ) as $example ) {
			$this->assertStringContainsString( '<code>' . $example . '</code>', $output );
		}
		$this->assertStringContainsString( 'href="http://example.org/wp-admin/edit.php?post_type=staff-member&#038;page=staff-member-template"', $output );
	}

	public function test_export_page_has_the_form() {
		$output = $this->render_admin_page( 'export' );

		$this->assertStringContainsString( '<form id="sslp-export-form" method="post" action="http://example.org/wp-admin/admin-ajax.php">', $output );
		$this->assertStringContainsString( '<input type="hidden" name="action" value="sslp_export_staff_members">', $output );
		$this->assertMatchesRegularExpression( '#<input type="hidden" name="sslp_export_nonce" value="[0-9a-f]+">#', $output );
	}
}
