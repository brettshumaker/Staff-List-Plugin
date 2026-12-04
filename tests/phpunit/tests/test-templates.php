<?php
/**
 * The single staff member page: template loading, theme overrides, template parts and hooks.
 * Also sslp_add_url_scheme().
 *
 * @package Simple_Staff_List
 */

/**
 * Template tests.
 *
 * @group templates
 */
class SSLP_Test_Templates extends SSLP_UnitTestCase {

	/**
	 * Files this test wrote into the theme.
	 *
	 * @var string[]
	 */
	private $theme_files = array();

	public function tear_down() {
		foreach ( array_reverse( $this->theme_files ) as $path ) {
			if ( is_dir( $path ) ) {
				rmdir( $path );
			} elseif ( file_exists( $path ) ) {
				unlink( $path );
			}
		}
		$this->theme_files = array();
		parent::tear_down();
	}

	/**
	 * Put a template file in the active theme.
	 *
	 * @param string $relative Path inside the theme.
	 * @param string $contents File contents.
	 * @return string Absolute path.
	 */
	private function add_theme_file( $relative, $contents ) {
		$path = get_stylesheet_directory() . '/' . $relative;
		$dirs = array();
		for ( $dir = dirname( $path ); ! is_dir( $dir ); $dir = dirname( $dir ) ) {
			$dirs[] = $dir;
		}
		foreach ( array_reverse( $dirs ) as $dir ) {
			mkdir( $dir );
			$this->theme_files[] = $dir;
		}
		file_put_contents( $path, $contents );
		$this->theme_files[] = $path;
		return $path;
	}

	/**
	 * Go to a staff member's page and set up the loop, as the single template does.
	 *
	 * @param int $id Staff member ID.
	 */
	private function view_staff_member( $id ) {
		$this->go_to( get_permalink( $id ) );
		the_post();
	}

	private function template_part( $slug = '' ) {
		ob_start();
		sslp_get_template_part( $slug );
		return ob_get_clean();
	}

	private function action_output( $hook ) {
		ob_start();
		do_action( $hook );
		return ob_get_clean();
	}

	private function svg( $name ) {
		return file_get_contents( SSLP_TESTS_PLUGIN_DIR . "/public/svg/$name.svg" );
	}

	/*
	 * sslp_add_url_scheme().
	 */

	/**
	 * @dataProvider data_urls
	 *
	 * @param mixed  $url      Input.
	 * @param string $expected Output.
	 */
	public function test_add_url_scheme( $url, $expected ) {
		$this->assertSame( $expected, sslp_add_url_scheme( $url ) );
	}

	public function data_urls() {
		return array(
			'no scheme'              => array( 'facebook.com/jane', 'https://facebook.com/jane' ),
			'www, no scheme'         => array( 'www.facebook.com/jane', 'https://www.facebook.com/jane' ),
			'whitespace trimmed'     => array( "  facebook.com/jane\n", 'https://facebook.com/jane' ),
			'https kept'             => array( 'https://facebook.com/jane', 'https://facebook.com/jane' ),
			'http kept'              => array( 'http://facebook.com/jane', 'http://facebook.com/jane' ),
			'uppercase scheme kept'  => array( 'HTTPS://FACEBOOK.COM', 'HTTPS://FACEBOOK.COM' ),
			'mailto kept'            => array( 'mailto:jane@example.com', 'mailto:jane@example.com' ),
			'javascript kept'        => array( 'javascript:alert(1)', 'javascript:alert(1)' ),
			'host with port kept'    => array( 'localhost:8080/x', 'localhost:8080/x' ),
			'root-relative kept'     => array( '/team/jane', '/team/jane' ),
			'protocol-relative kept' => array( '//facebook.com/jane', '//facebook.com/jane' ),
			'fragment kept'          => array( '#bio', '#bio' ),
			'query kept'             => array( '?id=1', '?id=1' ),
			'empty'                  => array( '', '' ),
			'only whitespace'        => array( '   ', '' ),
			'null'                   => array( null, '' ),
			'array'                  => array( array( 'x' ), '' ),
			'integer'                => array( 123, '' ),
		);
	}

	/*
	 * sslp_template_include().
	 */

	public function test_template_include_leaves_other_pages_alone() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $page ) );

		$this->assertSame( '/theme/page.php', sslp_template_include( '/theme/page.php' ) );
	}

	public function test_template_include_uses_the_plugin_template_for_staff_members() {
		$this->go_to( get_permalink( $this->create_staff_member() ) );

		$this->assertSame( STAFFLIST_PATH . 'public/templates/single-staff-member.php', sslp_template_include( '/theme/single.php' ) );
	}

	public function test_template_include_prefers_the_theme_sslp_templates_folder() {
		$override = $this->add_theme_file( 'sslp-templates/single-staff-member.php', 'x' );
		$this->add_theme_file( 'single-staff-member.php', 'x' );
		$this->go_to( get_permalink( $this->create_staff_member() ) );

		$this->assertSame( realpath( $override ), realpath( sslp_template_include( '/theme/single.php' ) ) );
	}

	public function test_template_include_uses_the_theme_root_next() {
		$override = $this->add_theme_file( 'single-staff-member.php', 'x' );
		$this->go_to( get_permalink( $this->create_staff_member() ) );

		$this->assertSame( realpath( $override ), realpath( sslp_template_include( '/theme/single.php' ) ) );
	}

	public function test_template_include_is_hooked() {
		$this->assertSame( 10, has_filter( 'template_include', 'sslp_template_include' ) );
	}

	/*
	 * sslp_get_template_part().
	 */

	public function test_template_part_from_the_plugin() {
		$this->view_staff_member( $this->create_staff_member( array( 'name' => 'Jane & Co' ) ) );

		$this->assertSame( '<h1 class="entry-title">Jane &amp; Co</h1>', $this->template_part( 'single-staff-member/staff-name' ) );
	}

	public function test_template_part_prefers_the_theme_sslp_templates_folder() {
		$this->add_theme_file( 'sslp-templates/single-staff-member/staff-name.php', 'from sslp-templates' );
		$this->add_theme_file( 'single-staff-member/staff-name.php', 'from theme root' );
		$this->view_staff_member( $this->create_staff_member() );

		$this->assertSame( 'from sslp-templates', $this->template_part( 'single-staff-member/staff-name' ) );
	}

	public function test_template_part_uses_the_theme_root_next() {
		$this->add_theme_file( 'single-staff-member/staff-name.php', 'from theme root' );
		$this->view_staff_member( $this->create_staff_member() );

		$this->assertSame( 'from theme root', $this->template_part( 'single-staff-member/staff-name' ) );
	}

	public function test_template_part_filter() {
		$file = $this->add_theme_file( 'elsewhere/custom-name.php', 'from filter' );
		$seen = array();
		add_filter(
			'sslp_get_template_part',
			function ( $template, $slug ) use ( $file, &$seen ) {
				$seen[] = array( basename( $template ), $slug );
				return $file;
			},
			10,
			2
		);
		$this->view_staff_member( $this->create_staff_member() );

		$this->assertSame( 'from filter', $this->template_part( 'single-staff-member/staff-name' ) );
		$this->assertSame( array( array( 'staff-name.php', 'single-staff-member/staff-name' ) ), $seen );
	}

	public function test_template_part_that_does_not_exist_outputs_nothing() {
		$slugs = array();
		add_filter(
			'sslp_get_template_part',
			function ( $template, $slug ) use ( &$slugs ) {
				$slugs[] = array( $template, $slug );
				return $template;
			},
			10,
			2
		);

		$this->assertSame( '', $this->template_part( 'no-such-part' ) );
		$this->assertSame( '', $this->template_part() );
		$this->assertSame( array( array( '', 'no-such-part' ), array( '', '' ) ), $slugs );
	}

	/*
	 * The single staff member page.
	 */

	public function test_single_staff_member_content() {
		$jane = $this->create_staff_member(
			array(
				'name'     => 'Jane Doe',
				'position' => 'Director <b>',
				'email'    => 'jane@example.com',
				'phone'    => '+1 555 123',
				'facebook' => 'facebook.com/jane',
				'twitter'  => 'janedoe',
				'bio'      => "First para.\n\nSecond <script>x</script>para.",
				'photo'    => true,
			)
		);
		$this->view_staff_member( $jane );

		$output = $this->decode_antispambot( $this->template_part( 'content-staff-member' ) );

		$this->assertStringStartsWith( '<article id="post-' . $jane . '" class="', $output );
		$this->assertMatchesRegularExpression( '#<header class="staff-header">\s*<img [^>]*class="staff-member-photo wp-post-image" alt="Jane Doe"#', $output );
		$this->assertMatchesRegularExpression( '#<img [^>]*src="[^"]*canola-300x225\.jpg"#', $output, 'Medium size' );
		$this->assertStringContainsString( '<h1 class="entry-title">Jane Doe</h1><div class="entry-meta staff-meta">', $output );
		$this->assertStringContainsString( '<span class="title">Director &lt;b&gt;</span>', $output );
		$this->assertStringContainsString( '<span class="email"><a class="staff-member-email" href="mailto:jane@example.com" title="Email Jane Doe">' . $this->svg( 'envelope' ) . '</a></span>', $output );
		$this->assertStringContainsString( '<span class="phone"><a class="staff-member-phone" href="tel:+1 555 123">' . $this->svg( 'phone' ) . '</a></span>', $output );
		$this->assertStringContainsString( '<span class="facebook"><a class="staff-member-facebook" href="https://facebook.com/jane" title="Find Jane Doe on Facebook">' . $this->svg( 'facebook' ) . '</a></span>', $output );
		$this->assertStringContainsString( '<span class="twitter"><a class="staff-member-twitter" href="https://twitter.com/janedoe" title="Follow Jane Doe on Twitter">' . $this->svg( 'twitter' ) . '</a></span>', $output );
		$this->assertMatchesRegularExpression( "#<div class=\"staff-content\">\\s*<p>First para.</p>\n<p>Second xpara.</p>\n\\s*</div>#", $output );
	}

	public function test_meta_items_appear_in_hook_order() {
		$this->view_staff_member(
			$this->create_staff_member(
				array(
					'position' => 'P',
					'email'    => 'e@example.com',
					'phone'    => '1',
					'facebook' => 'https://facebook.com/x',
					'twitter'  => 'x',
				)
			)
		);

		preg_match_all( '#<span class="(\w+)">#', $this->template_part( 'single-staff-member/staff-meta' ), $m );

		$this->assertSame( array( 'title', 'email', 'phone', 'facebook', 'twitter' ), $m[1] );
	}

	public function test_single_staff_member_without_details() {
		$this->view_staff_member( $this->create_staff_member( array( 'name' => 'Jane' ) ) );

		$output = $this->template_part( 'content-staff-member' );

		$this->assertStringNotContainsString( '<img', $output );
		$this->assertStringNotContainsString( '<span', $output );
		$this->assertMatchesRegularExpression( '#<div class="entry-meta staff-meta">\s*</div>#', $output );
		$this->assertMatchesRegularExpression( '#<div class="staff-content">\s*</div>#', $output );
	}

	public function test_single_page_hooks_can_be_changed() {
		$this->view_staff_member( $this->create_staff_member( array( 'name' => 'Jane', 'phone' => '555', 'position' => 'Lead' ) ) );
		remove_action( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_phone', 20 );
		add_action(
			'sslp_after_single_staff_member_content',
			function () {
				echo '<footer>extra</footer>';
			}
		);

		$output = $this->template_part( 'content-staff-member' );

		$this->assertStringNotContainsString( 'class="phone"', $output );
		$this->assertStringContainsString( '<span class="title">Lead</span>', $output );
		$this->assertMatchesRegularExpression( '#</div>\s*<footer>extra</footer>\s*</article>#', $output );
	}

	public function test_default_hooks() {
		$expected = array(
			array( 'sslp_before_single_staff_member', 'sslp_output_content_wrapper', 10 ),
			array( 'sslp_after_single_staff_member', 'sslp_output_content_wrapper_end', 10 ),
			array( 'sslp_single_staff_member_header', 'sslp_get_single_staff_member_image', 10 ),
			array( 'sslp_single_staff_member_header', 'sslp_get_single_staff_member_name', 15 ),
			array( 'sslp_single_staff_member_header', 'sslp_get_single_staff_member_meta', 20 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_position', 10 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_email', 15 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_phone', 20 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_facebook', 25 ),
			array( 'sslp_single_staff_member_meta', 'sslp_get_single_staff_member_twitter', 30 ),
			array( 'sslp_single_staff_member_content', 'sslp_get_single_staff_member_bio', 10 ),
		);

		foreach ( $expected as $hook ) {
			$this->assertSame( $hook[2], has_action( $hook[0], $hook[1] ), $hook[1] );
		}
	}

	/**
	 * @dataProvider data_theme_wrappers
	 *
	 * @param string $theme Value of the "template" option.
	 * @param string $start Expected opening markup.
	 * @param string $end   Expected closing markup, or null to skip it (it calls get_sidebar(), which
	 *                      loads the test theme's sidebar).
	 */
	public function test_content_wrapper_depends_on_the_theme( $theme, $start, $end ) {
		add_filter(
			'pre_option_template',
			function () use ( $theme ) {
				return $theme;
			}
		);

		$this->assertSame( $start, $this->action_output( 'sslp_before_single_staff_member' ) );
		if ( null !== $end ) {
			$this->assertSame( $end, $this->action_output( 'sslp_after_single_staff_member' ) );
		}
	}

	public function data_theme_wrappers() {
		return array(
			'any other theme' => array( 'my-theme', '<div id="primary" class="content-area"><main id="main" class="site-main" role="main">', '</main></div>' ),
			'twentyten'       => array( 'twentyten', '<div id="container"><div id="content" role="main">', '</div></div>' ),
			'twentyeleven'    => array( 'twentyeleven', '<div id="primary"><div id="content" role="main" class="twentyeleven">', null ),
			'twentytwelve'    => array( 'twentytwelve', '<div id="primary" class="site-content"><div id="content" role="main" class="twentytwelve">', '</div></div>' ),
			'twentythirteen'  => array( 'twentythirteen', '<div id="primary" class="site-content"><div id="content" role="main" class="entry-content twentythirteen">', '</div></div>' ),
			'twentyfourteen'  => array( 'twentyfourteen', '<div id="primary" class="content-area"><div id="content" role="main" class="site-content twentyfourteen"><div class="tfwc">', null ),
			'twentyfifteen'   => array( 'twentyfifteen', '<div id="primary" role="main" class="content-area twentyfifteen"><div id="main" class="site-main t15wc">', '</div></div>' ),
			'twentysixteen'   => array( 'twentysixteen', '<div id="primary" class="content-area twentysixteen"><main id="main" class="site-main" role="main">', '</main></div>' ),
			'twentyseventeen' => array( 'twentyseventeen', '<div class="wrap"><div id="primary" class="content-area twentyseventeen"><main id="main" class="site-main" role="main">', null ),
		);
	}

	/**
	 * @dataProvider data_theme_wrappers_with_sidebars
	 *
	 * @param string      $theme   Value of the "template" option.
	 * @param string      $before  Markup before the sidebar.
	 * @param string|null $sidebar get_sidebar() name.
	 * @param string      $after   Markup after the sidebar.
	 */
	public function test_content_wrapper_end_loads_a_sidebar_for_some_themes( $theme, $before, $sidebar, $after ) {
		add_filter(
			'pre_option_template',
			function () use ( $theme ) {
				return $theme;
			}
		);
		$sidebars = array();
		add_action(
			'get_sidebar',
			function ( $name ) use ( &$sidebars ) {
				$sidebars[] = $name;
			}
		);

		$output = $this->action_output( 'sslp_after_single_staff_member' );

		$this->assertSame( array( $sidebar ), $sidebars );
		// The test theme's sidebar.php prints "Sidebar", but get_sidebar() loads it with
		// require_once, so only the first call in a test run prints it.
		$this->assertSame( $before . $after, str_replace( "Sidebar\n", '', $output ) );
	}

	public function data_theme_wrappers_with_sidebars() {
		return array(
			'twentyeleven'    => array( 'twentyeleven', '</div>', 'shop', '</div>' ),
			'twentyfourteen'  => array( 'twentyfourteen', '</div></div></div>', 'content', '' ),
			'twentyseventeen' => array( 'twentyseventeen', '</main></div>', null, '</div>' ),
		);
	}

	public function test_full_single_staff_member_page() {
		$jane = $this->create_staff_member( array( 'name' => 'Jane Doe', 'position' => 'Director' ) );
		$this->go_to( get_permalink( $jane ) );

		ob_start();
		load_template( sslp_template_include( '' ), false );
		$output = ob_get_clean();

		$this->assertMatchesRegularExpression( '#<div id="primary" class="content-area"><main id="main" class="site-main" role="main">\s*<article id="post-' . $jane . '"#', $output );
		$this->assertStringContainsString( '<h1 class="entry-title">Jane Doe</h1>', $output );
		$this->assertMatchesRegularExpression( '#</article>\s*</main></div>#', $output );
	}
}
