<?php
/**
 * Base test cases with helpers for building staff members and rendering the shortcode.
 *
 * @package Simple_Staff_List
 */

/**
 * Helpers shared by both base test cases.
 */
trait SSLP_Test_Helpers {

	/**
	 * Meta keys for the friendly field names used by create_staff_member().
	 *
	 * @var string[]
	 */
	protected static $meta_fields = array(
		'position' => '_staff_member_title',
		'email'    => '_staff_member_email',
		'phone'    => '_staff_member_phone',
		'bio'      => '_staff_member_bio',
		'facebook' => '_staff_member_fb',
		'twitter'  => '_staff_member_tw',
	);

	/**
	 * Whether this test turned on pretty permalinks.
	 *
	 * @var bool
	 */
	private $uses_pretty_permalinks = false;

	/**
	 * Clean up after each test. Called from the base classes' tear_down().
	 */
	protected function sslp_tear_down() {
		$_POST    = array();
		$_REQUEST = array();
		$this->remove_added_uploads();

		// The admin and public stylesheets share the "simple-staff-list" handle. A real request
		// only loads one of them, so start each test with fresh style and script registries.
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;

		// The permalink option is rolled back with the database, but $wp_rewrite isn't.
		if ( $this->uses_pretty_permalinks ) {
			$this->set_permalink_structure( '' );
			$this->uses_pretty_permalinks = false;
		}
	}

	/**
	 * Turn on pretty permalinks (/%postname%/), as most sites use.
	 *
	 * WordPress only adds a post type's rewrite rules when it's registered with pretty
	 * permalinks on. The tests start with plain permalinks, so this re-runs the plugin's own
	 * registration afterwards.
	 */
	protected function use_pretty_permalinks() {
		$this->set_permalink_structure( '/%postname%/' );
		$this->get_public()->staff_member_init();
		flush_rewrite_rules( false );
		$this->uses_pretty_permalinks = true;
	}

	/**
	 * The plugin's public class instance, as hooked to init by the plugin.
	 *
	 * @return Simple_Staff_List_Public
	 */
	protected function get_public() {
		global $wp_filter;

		foreach ( $wp_filter['init']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof Simple_Staff_List_Public ) {
					return $callback['function'][0];
				}
			}
		}

		$this->fail( "The plugin's public class isn't hooked to init." );
	}

	/**
	 * Create a staff member.
	 *
	 * @param array $args {
	 *     Optional. Everything is optional.
	 *
	 *     @type string   $name        Post title.
	 *     @type string   $slug        Post name.
	 *     @type int      $menu_order  Menu order.
	 *     @type string   $post_status Post status. Default 'publish'.
	 *     @type string   $position    Meta values, by friendly name (see self::$meta_fields).
	 *     @type string[] $groups      Group names. Missing groups are created.
	 *     @type bool     $photo       Attach a featured image.
	 *     @type array    $meta        Extra raw meta (key => value).
	 * }
	 * @return int The staff member's post ID.
	 */
	protected function create_staff_member( $args = array() ) {
		$post_args = array(
			'post_type'   => 'staff-member',
			'post_status' => isset( $args['post_status'] ) ? $args['post_status'] : 'publish',
			'post_title'  => isset( $args['name'] ) ? $args['name'] : 'Staff Member',
			'menu_order'  => isset( $args['menu_order'] ) ? $args['menu_order'] : 0,
		);
		if ( isset( $args['slug'] ) ) {
			$post_args['post_name'] = $args['slug'];
		}

		$post_id = self::factory()->post->create( $post_args );

		foreach ( self::$meta_fields as $field => $meta_key ) {
			if ( isset( $args[ $field ] ) ) {
				update_post_meta( $post_id, $meta_key, wp_slash( $args[ $field ] ) );
			}
		}

		if ( ! empty( $args['meta'] ) ) {
			foreach ( $args['meta'] as $key => $value ) {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}

		if ( ! empty( $args['groups'] ) ) {
			$term_ids = array();
			foreach ( $args['groups'] as $group ) {
				$term_ids[] = $this->get_or_create_group( $group );
			}
			wp_set_object_terms( $post_id, $term_ids, 'staff-member-group' );
		}

		if ( ! empty( $args['photo'] ) ) {
			$this->attach_photo( $post_id );
		}

		return $post_id;
	}

	/**
	 * Get a group's term ID, creating the group if it doesn't exist.
	 *
	 * @param string $name Group name.
	 * @param string $slug Optional slug for a new group.
	 * @return int Term ID.
	 */
	protected function get_or_create_group( $name, $slug = '' ) {
		$term = get_term_by( 'name', $name, 'staff-member-group' );
		if ( $term ) {
			return (int) $term->term_id;
		}

		$args = array();
		if ( '' !== $slug ) {
			$args['slug'] = $slug;
		}

		$result = wp_insert_term( $name, 'staff-member-group', $args );

		return (int) $result['term_id'];
	}

	/**
	 * Give a post a featured image from the WordPress test images.
	 *
	 * @param int $post_id Post ID.
	 * @return int Attachment ID.
	 */
	protected function attach_photo( $post_id ) {
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id );
		set_post_thumbnail( $post_id, $attachment_id );

		return $attachment_id;
	}

	/**
	 * Save a list template the way the Templates page stores it (slashed, as $_POST arrives).
	 *
	 * @param string $html Template HTML.
	 */
	protected function set_template( $html ) {
		update_option( '_staff_listing_custom_html', wp_slash( $html ) );
	}

	/**
	 * Save list CSS the way the Templates page stores it (slashed, as $_POST arrives).
	 *
	 * @param string $css CSS.
	 */
	protected function set_css( $css ) {
		update_option( '_staff_listing_custom_css', wp_slash( $css ) );
	}

	/**
	 * Render the [simple-staff-list] shortcode.
	 *
	 * @param string $atts Attribute string, e.g. 'group="Leadership" order="DESC"'.
	 * @return string
	 */
	protected function render_shortcode( $atts = '' ) {
		return do_shortcode( '[simple-staff-list' . ( '' !== $atts ? ' ' . $atts : '' ) . ']' );
	}

	/**
	 * Undo antispambot()'s random obfuscation so output can be compared exactly.
	 *
	 * antispambot() turns each character of an email address into either itself or a decimal
	 * entity, at random. This decodes decimal entities for the characters an email address
	 * can contain, and leaves every other entity (such as &#039; from esc_attr()) alone.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	protected function decode_antispambot( $html ) {
		return preg_replace_callback(
			'/&#(\d+);/',
			function ( $m ) {
				$code = (int) $m[1];
				if ( $code >= 128 ) {
					return $m[0];
				}
				$char = chr( $code );
				return preg_match( '/[A-Za-z0-9@.\-_+]/', $char ) ? $char : $m[0];
			},
			$html
		);
	}

	/**
	 * Call a private or protected method.
	 *
	 * @param object $instance Object.
	 * @param string $method   Method name.
	 * @param array  $args     Arguments.
	 * @return mixed
	 */
	protected function call_private_method( $instance, $method, $args = array() ) {
		$reflection = new ReflectionMethod( $instance, $method );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true ); // Needed before PHP 8.1; deprecated in 8.5.
		}

		return $reflection->invokeArgs( $instance, $args );
	}

	/**
	 * Read a private or protected property.
	 *
	 * @param object $instance Object.
	 * @param string $property Property name.
	 * @return mixed
	 */
	protected function get_private_property( $instance, $property ) {
		$reflection = new ReflectionProperty( $instance, $property );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true ); // Needed before PHP 8.1; deprecated in 8.5.
		}

		return $reflection->getValue( $instance );
	}

	/**
	 * Render one of the admin pages (admin/partials/simple-staff-list-*-display.php).
	 *
	 * The plugin's display_*_page() methods use include_once, so each page renders only once
	 * per PHP process. This includes the file directly, inside the admin class like the plugin
	 * does, so every test gets the page.
	 *
	 * @param string                       $page  Page name: order, template, usage, options or export.
	 * @param Simple_Staff_List_Admin|null $admin Admin instance.
	 * @return string The page's output.
	 */
	protected function render_admin_page( $page, $admin = null ) {
		$admin = $admin ? $admin : $this->get_admin();
		$file  = SSLP_TESTS_PLUGIN_DIR . "/admin/partials/simple-staff-list-$page-display.php";

		$render = Closure::bind(
			function () use ( $file ) {
				include $file;
			},
			$admin,
			'Simple_Staff_List_Admin'
		);

		ob_start();
		try {
			$render();
		} finally {
			$output = ob_get_clean();
		}

		return $output;
	}

	/**
	 * The plugin's version, from its header. Tests use this rather than a hard-coded number,
	 * so a version bump doesn't touch them.
	 *
	 * @return string
	 */
	protected function plugin_version() {
		$header = get_file_data( SSLP_TESTS_PLUGIN_DIR . '/simple-staff-list.php', array( 'Version' => 'Version' ) );
		return $header['Version'];
	}

	/**
	 * The plugin's admin class, as hooked by the plugin.
	 *
	 * @return Simple_Staff_List_Admin
	 */
	protected function get_admin() {
		return new Simple_Staff_List_Admin( 'simple-staff-list', $this->plugin_version() );
	}
}

/**
 * Base test case for Simple Staff List.
 */
abstract class SSLP_UnitTestCase extends WP_UnitTestCase {
	use SSLP_Test_Helpers;

	public function tear_down() {
		$this->sslp_tear_down();
		parent::tear_down();
	}
}

/**
 * Base test case for the plugin's admin-ajax.php handlers.
 */
abstract class SSLP_Ajax_UnitTestCase extends WP_Ajax_UnitTestCase {
	use SSLP_Test_Helpers;

	public function tear_down() {
		$this->sslp_tear_down();
		parent::tear_down();
	}

	/**
	 * Call an Ajax action and return the decoded JSON response.
	 *
	 * @param string $action Ajax action.
	 * @return array Decoded response (success, data).
	 */
	protected function ajax_json( $action ) {
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e ); // wp_send_json() ends with wp_die().
		}

		$response = json_decode( $this->_last_response, true );
		$this->assertIsArray( $response, 'Not a JSON response: ' . $this->_last_response );

		return $response;
	}
}
