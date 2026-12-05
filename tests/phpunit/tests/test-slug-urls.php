<?php
/**
 * The staff URL slug: slugs whose URLs work keep them exactly; slugs whose URLs never worked
 * get a working one.
 *
 * Before 3.0 the saved slug went through esc_html() and straight into the rewrite rules, which
 * WordPress matches with preg_match( "#^$rule#" ). An apostrophe became &#039;, and its "#"
 * ended the pattern: every front-end request logged a PHP warning and the staff pages were not
 * found. Other slugs broke the rules in quieter ways. These tests send real requests (go_to(),
 * with the path a browser would send) for each slug, with the old registration and the new.
 *
 * @package Simple_Staff_List
 */

use SimpleStaffList\Frontend;
use SimpleStaffList\Settings;

/**
 * Staff URL slug tests.
 *
 * @group post-type
 * @group slug-urls
 */
class SSLP_Test_Slug_Urls extends SSLP_UnitTestCase {

	/**
	 * The rewrite rules added by post types, from before the test.
	 *
	 * @var array
	 */
	private $extra_rules_top;

	/**
	 * A staff member, for the single page.
	 *
	 * @var int
	 */
	private $staff_id;

	/**
	 * PHP warnings and notices raised while catching them.
	 *
	 * @var string[]
	 */
	private $warnings = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->extra_rules_top = $GLOBALS['wp_rewrite']->extra_rules_top;
		$this->use_pretty_permalinks();
		$this->staff_id = $this->create_staff_member( array( 'name' => 'Jane Doe' ) );
	}

	public function tear_down() {
		// Registering the post type with these slugs adds rules that stay in $wp_rewrite.
		// Restore them, and register the post type again with the default settings.
		$GLOBALS['wp_rewrite']->extra_rules_top = $this->extra_rules_top;
		parent::tear_down();
		$this->get_public()->staff_member_init();
		$GLOBALS['wp_rewrite']->extra_rules_top = $this->extra_rules_top;
	}

	/*
	 * Helpers.
	 */

	/**
	 * Working slugs. Each one's URLs work before this fix, so they must not change.
	 *
	 * @return array
	 */
	public function data_working_slugs() {
		$slugs = array(
			'staff-members',
			'our-team',
			'Our-Team',
			'OUR_TEAM',
			'team2',
			'our team',
			' team',
			'a  b',
			'a/b',
			'about/our-team',
			'équipe',
			'Équipe',
			'команда',
			'チーム',
			// esc_html() makes these entities without a "#", which the rules match.
			'a"b',
			'a&b',
			'a<b',
			'a>b',
			'a&lt;b',
			'team.members',
			'team.',
			'.team',
			'-',
			'a!b',
			'a,b',
			'a:b',
			'a;b',
			'a=b',
			'a@b',
			'a]b',
			'a{b',
			'a}b',
			'a~b',
			'a`b',
			// "+" is a regex quantifier, but urldecode() turns it into the space it then matches.
			'9 +',
			// The archive rule has a leading slash, but its "|" lets the rule match anyway.
			'/>$|~{',
		);

		$data = array();
		foreach ( $slugs as $slug ) {
			$data[ $slug ] = array( $slug );
		}

		return $data;
	}

	/**
	 * Broken slugs: none of their staff URLs work before this fix (or the archive doesn't), and
	 * the slug the fix uses instead.
	 *
	 * @return array
	 */
	public function data_broken_slugs() {
		return array(
			// esc_html() makes &#039;, whose "#" ends the rule's pattern.
			'apostrophe'               => array( "o'team", 'oteam' ),
			'apostrophe and uppercase' => array( "O'Team", 'oteam' ),
			'apostrophe and quote'     => array( "staff's \"list\"", 'staffs-list' ),
			'apostrophe and unicode'   => array( "команда's", 'командаs' ),
			'hash'                     => array( 'a#b', 'ab' ),
			// "?" starts the query string.
			'question mark'            => array( 'a?b', 'ab' ),
			// "%" is read as a permalink tag, such as %staff-member%.
			'percent'                  => array( '100%', '100' ),
			'percent in the middle'    => array( 'a%b', 'ab' ),
			// sanitize_title() keeps the encoded space, which works once decoded.
			'percent-encoded'          => array( 'a%20b', 'a b' ),
			// Browsers turn "\" into "/".
			'backslash'                => array( 'a\\b', 'ab' ),
			// Regular expression syntax.
			'open parenthesis'         => array( 'a(b', 'ab' ),
			'close parenthesis'        => array( 'a)b', 'ab' ),
			'open bracket'             => array( 'a[b', 'ab' ),
			'brackets'                 => array( 'x[ab]', 'xab' ),
			'asterisk'                 => array( 'a*b', 'ab' ),
			'plus'                     => array( 'a+b', 'ab' ),
			'dollar'                   => array( 'a$b', 'ab' ),
			'caret'                    => array( 'a^b', 'ab' ),
			'pipe'                     => array( 'a|b', 'ab' ),
			// The single page rule's "^_" alternative matches with no staff member name.
			'pipe, archive works'      => array( '/_|Z', '_z' ),
			// Matches its own path, but not as the browser sends it ("}" percent-encoded).
			'escaped plus and a brace' => array( "\\+.}\u{e9}", 'e' ),
			'quantifier'               => array( 'a{2}b', 'a2b' ),
			'dot star'                 => array( '.*', 'staff-members' ),
			'slash and apostrophe'     => array( "/o'team/", 'oteam' ),
			// Browsers remove "." and ".." path segments, and tabs and line breaks.
			'dot'                      => array( '.', 'staff-members' ),
			'two dots'                 => array( '..', 'staff-members' ),
			'dot segment'              => array( 'a/./b', 'a-b' ),
			'tab'                      => array( "a\tb", 'ab' ),
			'only a slash'             => array( '/', 'staff-members' ),
			// WordPress reads an archive slug of '0' as no archive.
			'zero with a slash'        => array( '/0', 'staff-members' ),
			// Decoding sanitize_title()'s output would give invalid UTF-8.
			'stray percent signs'      => array( "%{%\u{e9}0", 'staff-members' ),
			'only slashes'             => array( '//', 'staff-members' ),
		);
	}

	/**
	 * Slugs with a slash at the start or end, and the archive slug used. Single staff member
	 * URLs work with these, but the archive was never found.
	 *
	 * @return array
	 */
	public function data_edge_slash_slugs() {
		return array(
			'leading'            => array( '/team', 'team' ),
			'leading, uppercase' => array( '/Our-Team', 'Our-Team' ),
			'trailing'           => array( 'Team/', 'Team' ),
			'both'               => array( '/team/', 'team' ),
			'nested'             => array( '/about/team/', 'about/team' ),
			'with an entity'     => array( '/a&b/', 'a&amp;b' ),
		);
	}

	/**
	 * Working slugs the Options page saves as they are (sanitize_text_field() trims spaces
	 * and encodes a lone "<").
	 *
	 * @return array
	 */
	public function data_working_slugs_the_form_keeps() {
		return array_filter(
			$this->data_working_slugs(),
			function ( $args ) {
				return sanitize_text_field( $args[0] ) === $args[0];
			}
		);
	}

	/**
	 * Broken slugs the Options page saves as they are.
	 *
	 * @return array
	 */
	public function data_broken_slugs_the_form_keeps() {
		return array_filter(
			$this->data_broken_slugs(),
			function ( $args ) {
				return sanitize_text_field( $args[0] ) === $args[0];
			}
		);
	}

	/**
	 * Save the slug the way the plugin does, and register the post type again from scratch, as
	 * on the next page load.
	 *
	 * @param string $slug The real (unslashed) slug.
	 */
	private function use_slug( $slug ) {
		Settings::save( 'slug', $slug );
		$this->reregister();
	}

	/**
	 * Register the post type again from scratch and rebuild the rewrite rules.
	 *
	 * Building the rules adds the permastructs' rules to $wp_rewrite->extra_rules_top, which
	 * unregistering doesn't remove. A page load starts without them, so empty it (nothing else
	 * adds rules there in the tests).
	 */
	private function reregister() {
		unregister_taxonomy( 'staff-member-group' );
		unregister_post_type( 'staff-member' );
		$GLOBALS['wp_rewrite']->extra_rules_top = array();
		$this->get_public()->staff_member_init();
		flush_rewrite_rules( false );
	}

	/**
	 * Register the post type as before this fix: the saved slug through esc_html(), whatever
	 * it is, and the archive setting straight from its filter.
	 */
	private function use_the_old_registration() {
		add_filter(
			'register_post_type_args',
			function ( $args, $post_type ) {
				if ( 'staff-member' === $post_type ) {
					$saved                   = Settings::get( 'slug' );
					$args['rewrite']['slug'] = esc_html( $saved ? $saved : get_option( '_staff_listing_default_slug' ) );
					$args['has_archive']     = apply_filters( 'sslp_enable_staff_member_archive', true );
				}
				return $args;
			},
			10,
			2
		);
		$this->reregister();
	}

	/**
	 * The URL a browser requests for a link: up to any "#" or "?", with "\\" turned into "/",
	 * tabs and line breaks removed, "." and ".." path segments resolved, and spaces, quotes,
	 * angle brackets, braces, backticks, control characters and non-ASCII bytes
	 * percent-encoded.
	 *
	 * @param string $url The link, under http://example.org/.
	 * @return string
	 */
	private function browser_url( $url ) {
		$url  = preg_split( '/[#?]/', str_replace( array( "\t", "\n", "\r" ), '', $url ) )[0];
		$path = str_replace( '\\', '/', substr( $url, strlen( 'http://example.org' ) ) );

		$segments = array();
		foreach ( explode( '/', $path ) as $i => $segment ) {
			if ( '..' === $segment ) {
				array_pop( $segments );
			}
			if ( '.' === $segment || '..' === $segment ) {
				$segment = '';
				if ( $i < substr_count( $path, '/' ) ) {
					continue;
				}
			}
			$segments[] = $segment;
		}
		$path = implode( '/', $segments );
		if ( '' === $path || '/' !== $path[0] ) {
			$path = '/' . $path;
		}

		return 'http://example.org' . preg_replace_callback(
			'/[\x00-\x20"<>`{}\x7f-\xff]/',
			function ( $m ) {
				return rawurlencode( $m[0] );
			},
			$path
		);
	}

	/**
	 * Request a URL as a browser would, catching PHP warnings.
	 *
	 * @param string $url The link.
	 */
	private function request( $url ) {
		$this->warnings = array();
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		set_error_handler(
			function ( $errno, $errstr ) {
				$this->warnings[] = $errstr;
				return true;
			}
		);
		try {
			$this->go_to( $this->browser_url( $url ) );
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * Whether the staff archive URL shows the staff archive, without PHP warnings.
	 *
	 * @return bool
	 */
	private function archive_works() {
		$this->request( get_post_type_archive_link( 'staff-member' ) );

		return array() === $this->warnings && is_post_type_archive( 'staff-member' ) && ! is_404();
	}

	/**
	 * Whether the staff member's URL shows their page, without PHP warnings.
	 *
	 * @return bool
	 */
	private function single_works() {
		$this->request( get_permalink( $this->staff_id ) );

		return array() === $this->warnings && is_singular( 'staff-member' ) && get_queried_object_id() === $this->staff_id;
	}

	/**
	 * Everything the slug decides: the registered slug, the rewrite rules and the links.
	 *
	 * @return array
	 */
	private function url_state() {
		return array(
			'rewrite-slug' => get_post_type_object( 'staff-member' )->rewrite['slug'],
			'has-archive'  => get_post_type_object( 'staff-member' )->has_archive,
			'rules'        => get_option( 'rewrite_rules' ),
			'archive'      => get_post_type_archive_link( 'staff-member' ),
			'single'       => get_permalink( $this->staff_id ),
		);
	}

	/**
	 * The stored slug: the old option, as stored, and sslp_settings' copy.
	 *
	 * @return array
	 */
	private function stored_slug() {
		$settings = get_option( 'sslp_settings' );

		return array(
			'old'  => get_option( '_staff_listing_custom_slug' ),
			'sslp' => is_array( $settings ) && isset( $settings['slug'] ) ? $settings['slug'] : null,
		);
	}

	/**
	 * The Options page's "The current URL is" text.
	 *
	 * @param string $output The page.
	 * @return string
	 */
	private function shown_url( $output ) {
		$this->assertSame( 1, preg_match( '#The current URL is: ([^<]*)</p>#', $output, $m ) );

		return $m[1];
	}

	/**
	 * Post the Options form with a slug, as the browser sends it.
	 *
	 * @param string $slug The slug as typed.
	 * @return string The page.
	 */
	private function save_options_page( $slug ) {
		$_POST                       = wp_slash(
			array(
				'staff-listing-slug'          => $slug,
				'staff-listing-name-plural'   => 'Staff Members',
				'staff-listing-name-singular' => 'Staff Member',
			)
		);
		$_POST['staff-list-options'] = wp_create_nonce( 'staff-member-options' );
		$_REQUEST                    = $_POST;

		$output = $this->render_admin_page( 'options' );

		$_POST    = array();
		$_REQUEST = array();

		return $output;
	}

	/*
	 * Working slugs: nothing changes.
	 */

	/**
	 * @dataProvider data_working_slugs
	 *
	 * @param string $slug The slug.
	 */
	public function test_a_working_slug_keeps_the_same_urls_and_rules( $slug ) {
		Settings::save( 'slug', $slug );
		$this->use_the_old_registration();
		$before = $this->url_state();
		$this->assertTrue( $this->archive_works(), 'The archive worked before.' );
		$this->assertTrue( $this->single_works(), 'The single page worked before.' );

		remove_all_filters( 'register_post_type_args' );
		$this->reregister();

		$this->assertSame( esc_html( $slug ), Frontend::rewrite_slug() );
		$this->assertSame( $before, $this->url_state() );
		$this->assertTrue( $this->archive_works() );
		$this->assertTrue( $this->single_works() );
	}

	/**
	 * Saving the Options page without changing the slug keeps the same URLs.
	 *
	 * @dataProvider data_working_slugs_the_form_keeps
	 *
	 * @param string $slug The slug.
	 */
	public function test_saving_the_options_page_unchanged_keeps_the_same_urls( $slug ) {
		$this->use_slug( $slug );
		$before = $this->url_state();
		$stored = $this->stored_slug();

		$output = $this->save_options_page( $this->field_value( $this->render_admin_page( 'options' ) ) );
		$this->reregister();

		$this->assertSame( $stored, $this->stored_slug() );
		$this->assertSame( $before, $this->url_state() );
		$this->assertSame( get_post_type_archive_link( 'staff-member' ), html_entity_decode( $this->shown_url( $output ), ENT_QUOTES ) );
	}

	/**
	 * The Options page shows the URL the staff pages are really at, escaped.
	 *
	 * @dataProvider data_working_slugs
	 *
	 * @param string $slug The slug.
	 */
	public function test_options_page_shows_the_real_url_for_a_working_slug( $slug ) {
		$this->use_slug( $slug );

		$shown = $this->shown_url( $this->render_admin_page( 'options' ) );

		$this->assertSame( get_post_type_archive_link( 'staff-member' ), html_entity_decode( $shown, ENT_QUOTES ) );
		$this->assertStringNotContainsString( '"', $shown );
		$this->assertStringNotContainsString( '<', $shown );
		$this->assertStringNotContainsString( '>', $shown );
	}

	public function test_options_page_shows_entities_in_the_url_as_they_are() {
		$this->use_slug( 'a"b&c' );

		$this->assertSame( 'http://example.org/a&quot;b&amp;c/', get_post_type_archive_link( 'staff-member' ) );
		$this->assertSame( 'http://example.org/a&amp;quot;b&amp;amp;c/', $this->shown_url( $this->render_admin_page( 'options' ) ) );
	}

	public function test_uppercase_is_kept() {
		$this->use_slug( 'Our-Team' );

		$this->assertSame( 'http://example.org/Our-Team/', get_post_type_archive_link( 'staff-member' ) );
		$this->assertSame( 'http://example.org/Our-Team/jane-doe/', get_permalink( $this->staff_id ) );
		$this->assertSame( 'http://example.org/Our-Team/', $this->shown_url( $this->render_admin_page( 'options' ) ) );
	}

	public function test_no_saved_slug_uses_the_default() {
		$this->use_slug( '' );

		$this->assertSame( 'staff-members', Frontend::rewrite_slug() );
		$this->assertSame( 'http://example.org/staff-members/', get_post_type_archive_link( 'staff-member' ) );
		$this->assertTrue( $this->archive_works() );
		$this->assertTrue( $this->single_works() );
		$this->assertSame( 'http://example.org/staff-members/', $this->shown_url( $this->render_admin_page( 'options' ) ) );
	}

	/*
	 * Broken slugs: they get a working one.
	 */

	/**
	 * @dataProvider data_broken_slugs
	 *
	 * @param string $slug     The saved slug.
	 * @param string $expected The slug used instead.
	 */
	public function test_a_broken_slug_was_broken( $slug, $expected ) {
		Settings::save( 'slug', $slug );
		$this->use_the_old_registration();

		$this->assertFalse( $this->archive_works() && $this->single_works() );
	}

	/**
	 * The reported bug: with an apostrophe, front-end requests (any but the home page) logged a
	 * PHP warning, and the staff pages were not found.
	 */
	public function test_an_apostrophe_logged_warnings_and_now_works() {
		Settings::save( 'slug', "our-team's" );
		$this->use_the_old_registration();
		$this->request( home_url( '/about/' ) );
		$this->assertStringContainsString( 'preg_match(): Unknown modifier', implode( "\n", $this->warnings ) );
		$this->assertFalse( $this->archive_works() );

		remove_all_filters( 'register_post_type_args' );
		$this->reregister();
		$this->request( home_url( '/about/' ) );

		$this->assertSame( array(), $this->warnings );
		$this->assertSame( 'http://example.org/our-teams/', get_post_type_archive_link( 'staff-member' ) );
		$this->assertTrue( $this->archive_works() );
		$this->assertTrue( $this->single_works() );
	}

	/**
	 * @dataProvider data_broken_slugs
	 *
	 * @param string $slug     The saved slug.
	 * @param string $expected The slug used instead.
	 */
	public function test_a_broken_slug_gets_working_urls( $slug, $expected ) {
		$this->use_slug( $slug );

		$this->assertSame( $expected, Frontend::rewrite_slug() );
		$this->assertSame( $expected, get_post_type_object( 'staff-member' )->rewrite['slug'] );
		$this->assertSame( home_url( "/$expected/" ), get_post_type_archive_link( 'staff-member' ) );
		$this->assertSame( home_url( "/$expected/jane-doe/" ), get_permalink( $this->staff_id ) );
		$this->assertTrue( $this->archive_works(), implode( "\n", $this->warnings ) );
		$this->assertTrue( $this->single_works(), implode( "\n", $this->warnings ) );
	}

	/**
	 * @dataProvider data_broken_slugs
	 *
	 * @param string $slug     The saved slug.
	 * @param string $expected The slug used instead.
	 */
	public function test_options_page_shows_the_working_url( $slug, $expected ) {
		$this->use_slug( $slug );

		$this->assertSame( home_url( "/$expected/" ), $this->shown_url( $this->render_admin_page( 'options' ) ) );
	}

	/**
	 * @dataProvider data_broken_slugs_the_form_keeps
	 *
	 * @param string $slug     The saved slug.
	 * @param string $expected The slug used instead.
	 */
	public function test_options_page_shows_the_working_url_right_after_saving( $slug, $expected ) {
		$output = $this->save_options_page( $slug );

		$this->assertSame( wp_slash( $slug ), get_option( '_staff_listing_custom_slug' ) );

		$this->assertSame( home_url( "/$expected/" ), $this->shown_url( $output ) );
	}

	/**
	 * The archive gets the slug without the slashes; single staff member URLs stay the same.
	 *
	 * @dataProvider data_edge_slash_slugs
	 *
	 * @param string $slug    The saved slug.
	 * @param string $archive The archive slug used.
	 */
	public function test_a_slug_with_edge_slashes_gets_a_working_archive( $slug, $archive ) {
		Settings::save( 'slug', $slug );
		$this->use_the_old_registration();
		$before = $this->url_state();
		$this->assertTrue( $this->single_works(), 'Single pages worked before.' );
		$this->assertFalse( $this->archive_works(), 'The archive did not work before.' );

		remove_all_filters( 'register_post_type_args' );
		$this->reregister();

		$this->assertSame( esc_html( $slug ), Frontend::rewrite_slug() );
		$this->assertSame( $archive, Frontend::archive_slug() );
		$this->assertSame( $before['rewrite-slug'], get_post_type_object( 'staff-member' )->rewrite['slug'] );
		$this->assertSame( $archive, get_post_type_object( 'staff-member' )->has_archive );
		$this->assertSame( $before['single'], get_permalink( $this->staff_id ) );
		$this->assertSame( home_url( "/$archive/" ), get_post_type_archive_link( 'staff-member' ) );
		$this->assertTrue( $this->single_works() );
		$this->assertTrue( $this->archive_works(), implode( "\n", $this->warnings ) );
		$this->assertSame( _wp_specialchars( home_url( "/$archive/" ), ENT_QUOTES, false, true ), $this->shown_url( $this->render_admin_page( 'options' ) ) );
	}

	public function test_a_slug_with_edge_slashes_keeps_a_turned_off_archive() {
		add_filter( 'sslp_enable_staff_member_archive', '__return_false' );
		$this->use_slug( '/team/' );

		$this->assertFalse( get_post_type_object( 'staff-member' )->has_archive );
	}

	public function test_a_slug_with_edge_slashes_keeps_an_archive_slug_from_the_filter() {
		add_filter(
			'sslp_enable_staff_member_archive',
			function () {
				return 'people';
			}
		);
		$this->use_slug( '/team/' );

		$this->assertSame( 'people', get_post_type_object( 'staff-member' )->has_archive );
	}

	public function test_a_working_slug_keeps_has_archive_true() {
		$this->use_slug( 'Our-Team' );

		$this->assertTrue( get_post_type_object( 'staff-member' )->has_archive );
	}

	/**
	 * The saved slug is never changed, so going back to 2.2.x reads the same setting.
	 *
	 * @dataProvider data_broken_slugs
	 *
	 * @param string $slug The saved slug.
	 */
	public function test_the_saved_slug_is_not_changed( $slug ) {
		Settings::save( 'slug', $slug );
		update_option( Simple_Staff_List_Upgrader::VERSION_OPTION, '2.2.8' );
		delete_option( 'sslp_settings' );
		( new Settings() )->sync_legacy_options();
		$stored = $this->stored_slug();
		$this->assertSame( wp_slash( $slug ), $stored['old'] );

		( new Simple_Staff_List_Upgrader( '3.0.0' ) )->maybe_upgrade();
		$this->reregister();
		$this->get_public()->maybe_flush_rewrite_rules();
		$this->render_admin_page( 'options' );
		$this->archive_works();

		$this->assertSame( $stored, $this->stored_slug() );
		$this->assertSame( $slug, Settings::get( 'slug' ) );
	}

	/*
	 * The rewrite rules are flushed once.
	 */

	public function test_the_upgrade_flushes_the_rules_for_a_broken_slug() {
		// A 2.2.8 site with a broken slug, and the rules 2.2.8 stored.
		Settings::save( 'slug', "o'team" );
		$this->use_the_old_registration();
		$this->assertArrayHasKey( 'o&#039;team/?$', get_option( 'rewrite_rules' ) );
		remove_all_filters( 'register_post_type_args' );
		delete_option( '_staff_listing_flush_rewrite_rules_flag' );
		update_option( Simple_Staff_List_Upgrader::VERSION_OPTION, '2.2.8' );

		// The upgrade, then the next page load.
		( new Simple_Staff_List_Upgrader( '3.0.0' ) )->maybe_upgrade();
		$this->assertTrue( (bool) get_option( '_staff_listing_flush_rewrite_rules_flag' ) );
		unregister_taxonomy( 'staff-member-group' );
		unregister_post_type( 'staff-member' );
		$GLOBALS['wp_rewrite']->extra_rules_top = array();
		$this->get_public()->staff_member_init();
		$this->get_public()->maybe_flush_rewrite_rules();

		$rules = get_option( 'rewrite_rules' );
		$this->assertArrayHasKey( 'oteam/?$', $rules );
		$this->assertArrayNotHasKey( 'o&#039;team/?$', $rules );
		$this->assertFalse( get_option( '_staff_listing_flush_rewrite_rules_flag' ) );
		$this->assertTrue( $this->archive_works() );
		$this->assertTrue( $this->single_works() );
	}

	public function test_the_upgrade_flushes_the_rules_for_a_slug_with_edge_slashes() {
		Settings::save( 'slug', '/team/' );
		delete_option( '_staff_listing_flush_rewrite_rules_flag' );
		update_option( Simple_Staff_List_Upgrader::VERSION_OPTION, '2.2.8' );

		( new Simple_Staff_List_Upgrader( '3.0.0' ) )->maybe_upgrade();

		$this->assertTrue( (bool) get_option( '_staff_listing_flush_rewrite_rules_flag' ) );
	}

	/**
	 * @dataProvider data_working_slugs
	 *
	 * @param string $slug The slug.
	 */
	public function test_the_upgrade_does_not_flush_for_a_working_slug( $slug ) {
		Settings::save( 'slug', $slug );
		delete_option( '_staff_listing_flush_rewrite_rules_flag' );
		update_option( Simple_Staff_List_Upgrader::VERSION_OPTION, '2.2.8' );

		( new Simple_Staff_List_Upgrader( '3.0.0' ) )->maybe_upgrade();

		$this->assertFalse( get_option( '_staff_listing_flush_rewrite_rules_flag' ) );
	}

	public function test_the_upgrade_does_not_flush_without_a_saved_slug() {
		delete_option( '_staff_listing_custom_slug' );
		delete_option( 'sslp_settings' );
		delete_option( '_staff_listing_flush_rewrite_rules_flag' );
		update_option( Simple_Staff_List_Upgrader::VERSION_OPTION, '2.2.8' );

		( new Simple_Staff_List_Upgrader( '3.0.0' ) )->maybe_upgrade();

		$this->assertFalse( get_option( '_staff_listing_flush_rewrite_rules_flag' ) );
	}

	/*
	 * Random slugs.
	 */

	/**
	 * For random slugs: if the URLs worked before, they're identical; if not, they work now.
	 */
	public function test_random_slugs() {
		mt_srand( 20261205 );
		$pool = array_merge( str_split( "aZ09-_ ./(){}[]^$*+|!:=,;~@`<>\"&'#?%\\" ), array( 'é', 'ж' ) );

		for ( $i = 0; $i < 400; $i++ ) {
			$slug   = '';
			$length = mt_rand( 1, 6 );
			for ( $j = 0; $j < $length; $j++ ) {
				$slug .= $pool[ mt_rand( 0, count( $pool ) - 1 ) ];
			}

			Settings::save( 'slug', $slug );
			$this->use_the_old_registration();
			$before = $this->url_state();
			$worked = $this->archive_works() && $this->single_works();

			remove_all_filters( 'register_post_type_args' );
			$this->reregister();
			$label = 'Slug: ' . wp_json_encode( $slug );

			if ( $worked ) {
				$this->assertSame( $before, $this->url_state(), $label );
			}
			$this->assertTrue( $this->archive_works(), $label );
			$this->assertTrue( $this->single_works(), $label );
		}
	}

	/**
	 * The slug field's value on the Options page, decoded, as a browser would post it back.
	 *
	 * @param string $output The page.
	 * @return string
	 */
	private function field_value( $output ) {
		$this->assertSame( 1, preg_match( '#name="staff-listing-slug" value="([^"]*)"#', $output, $m ) );

		return html_entity_decode( $m[1], ENT_QUOTES );
	}
}
