<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @link       http://www.brettshumaker.com
 * @since      1.17
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 * @author     Brett Shumaker <brettshumaker@gmail.com>
 */
class Frontend {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.17
	 * @access   private
	 * @var      string $plugin_name The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.17
	 * @access   private
	 * @var      string $version The current version of this plugin.
	 */
	private $version;

	/**
	 * The default attributes for the shortcode
	 *
	 * @since  1.17
	 * @access  private
	 * @var array $simple_staff_list_shortcode_atts Attributes passed in with the shortcode.
	 */
	private $simple_staff_list_shortcode_atts;

	/**
	 * The default attributes for the shortcode
	 *
	 * @since  1.18
	 * @access  private
	 * @var array $simple_staff_list_shortcode_atts_defaults Default attributes passed in with the shortcode.
	 */
	private $simple_staff_list_shortcode_atts_defaults;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.17
	 * @param    string $plugin_name       The name of the plugin.
	 * @param    string $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name                               = $plugin_name;
		$this->version                                   = $version;
		$this->simple_staff_list_shortcode_atts          = array();
		$this->simple_staff_list_shortcode_atts_defaults = array(
			'id'         => '',
			'group'      => '',
			'wrap_class' => '',
			'order'      => 'ASC',
			'image_size' => 'full',
		);

		$this->staff_member_register_shortcodes();

	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.17
	 */
	public function enqueue_styles() {

		wp_enqueue_style(
			$this->plugin_name,
			STAFFLIST_URI . 'public/css/simple-staff-list-public.css',
			array(),
			$this->version,
			'all'
		);

		/**
		 * Check to see if we should load the external stylesheet
		 *
		 * @since 1.19
		 */
		if ( 'yes' === Settings::legacy_value( 'css_output' ) ) {
			wp_register_style( 'staff-list-custom-css', get_stylesheet_directory_uri() . '/simple-staff-list-custom.css' );
			wp_enqueue_style( 'staff-list-custom-css' );
		}

	}

	/**
	 * Initialize staff member custom post type and taxonomies.
	 *
	 * @since 1.17
	 */
	public function staff_member_init() {

		// Get user options for post type labels.
		$slugs = self::url_slugs();
		$slug  = $slugs['rewrite'];
		if ( ! Settings::get( 'name_singular' ) ) {
			$singular_name = esc_html( get_option( '_staff_listing_default_name_singular' ) );
		} else {
			$singular_name = esc_html( Settings::get( 'name_singular' ) );
		}
		if ( ! Settings::get( 'name_plural' ) ) {
			$name = esc_html( get_option( '_staff_listing_default_name_plural' ) );
		} else {
			$name = esc_html( Settings::get( 'name_plural' ) );
		}

		// TODO Instead of using "Staff" all through here...try to use the custom slug set in options.
		// Set up post type options.
		$labels = array(
			'name'                  => $name,
			'singular_name'         => $singular_name,
			'add_new'               => _x( 'Add New', 'staff member', 'simple-staff-list' ),
			'add_new_item'          => __( 'Add New Staff Member', 'simple-staff-list' ),
			'edit_item'             => __( 'Edit Staff Member', 'simple-staff-list' ),
			'new_item'              => __( 'New Staff Member', 'simple-staff-list' ),
			'view_item'             => __( 'View Staff Member', 'simple-staff-list' ),
			'search_items'          => __( 'Search Staff Members', 'simple-staff-list' ),
			'not_found'             => __( 'No staff members found', 'simple-staff-list' ),
			'not_found_in_trash'    => __( 'No staff members found in Trash', 'simple-staff-list' ),
			'parent_item_colon'     => '',
			'all_items'             => __( 'All Staff Members', 'simple-staff-list' ),
			'menu_name'             => __( 'Staff Members', 'simple-staff-list' ),
			'featured_image'        => __( 'Staff Photo', 'simple-staff-list' ),
			'set_featured_image'    => __( 'Set Staff Photo', 'simple-staff-list' ),
			'remove_featured_image' => __( 'Remove Staff Photo', 'simple-staff-list' ),
			'use_featured_image'    => __( 'Use Staff Photo', 'simple-staff-list' ),
		);

		/**
		 * sslp_exclude_staff_member_from_search
		 *
		 * Return true to leave staff members out of site search results. Staff members have
		 * always appeared in search, so the default is false.
		 *
		 * WordPress also leaves excluded post types out of taxonomy archives, so returning true
		 * empties the staff group archive pages too.
		 *
		 * @since 2.2.7
		 *
		 * @param $exclude bool Whether to exclude staff members from search. Default false.
		 */
		$exclude_from_search = (bool) apply_filters( 'sslp_exclude_staff_member_from_search', false );

		/**
		 * sslp_enable_staff_member_archive
		 * 
		 * Return false on this filter and flush your permalinks to disable the staff-members archive page.
		 * 
		 * @since 2.2.0
		 * 
		 * @param $enabled bool Whether or not the archive page is enabled. Default is true.
		 */
		$args = array(
			'labels'              => $labels,
			'public'              => true,
			'exclude_from_search' => $exclude_from_search,
			'publicly_queryable'  => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'query_var'           => true,
			'capability_type'     => 'page',
			'has_archive'         => apply_filters( 'sslp_enable_staff_member_archive', true ),
			'hierarchical'        => false,
			'menu_position'       => 100,
			'rewrite'             => array(
				'slug'       => $slug,
				'with_front' => false,
			),
			'supports'            => array( 'title', 'thumbnail', 'excerpt' ),
			'menu_icon'           => 'dashicons-groups',
		);

		// A slug with a slash at its start or end can give an archive rule that never matches;
		// then the archive gets the slug without them (see url_slugs()).
		if ( true === $args['has_archive'] && $slugs['archive'] !== $slug ) {
			$args['has_archive'] = $slugs['archive'];
		}

		// Register post type.
		register_post_type( 'staff-member', $args );

		$group_labels = array(
			'name'              => _x( 'Groups', 'taxonomy general name', 'simple-staff-list' ),
			'singular_name'     => _x( 'Group', 'taxonomy singular name', 'simple-staff-list' ),
			'search_items'      => __( 'Search Groups', 'simple-staff-list' ),
			'all_items'         => __( 'All Groups', 'simple-staff-list' ),
			'parent_item'       => __( 'Parent Group', 'simple-staff-list' ),
			'parent_item_colon' => __( 'Parent Group:', 'simple-staff-list' ),
			'edit_item'         => __( 'Edit Group', 'simple-staff-list' ),
			'update_item'       => __( 'Update Group', 'simple-staff-list' ),
			'add_new_item'      => __( 'Add New Group', 'simple-staff-list' ),
			'new_item_name'     => __( 'New Group Name', 'simple-staff-list' ),
		);
		register_taxonomy(
			'staff-member-group', array( 'staff-member' ), array(
				'hierarchical' => true,
				'labels'       => $group_labels, /* NOTICE: Here is where the $labels variable is used */
				'show_ui'      => true,
				'query_var'    => true,
				'rewrite'      => array( 'slug' => 'group' ),
			)
		);

	}

	/**
	 * The slug single staff member URLs are built from: the post type's rewrite slug.
	 *
	 * @since 3.0
	 * @internal
	 * @see Frontend::url_slugs()
	 * @return string The slug.
	 */
	public static function rewrite_slug() {
		return self::url_slugs()['rewrite'];
	}

	/**
	 * The slug the staff archive URL is built from.
	 *
	 * @since 3.0
	 * @internal
	 * @see Frontend::url_slugs()
	 * @return string The slug.
	 */
	public static function archive_slug() {
		return self::url_slugs()['archive'];
	}

	/**
	 * Whether the saved slug's staff URLs didn't work before 3.0, so 3.0 builds them from
	 * another slug (see url_slugs()) and the rewrite rules need a flush.
	 *
	 * @since 3.0
	 * @internal
	 * @return bool
	 */
	public static function saved_slug_is_broken() {
		$saved = Settings::get( 'slug' );
		$slugs = self::url_slugs();

		return $saved && ( esc_html( $saved ) !== $slugs['rewrite'] || $slugs['rewrite'] !== $slugs['archive'] );
	}

	/**
	 * The slugs the staff URLs are built from.
	 *
	 * Both are the saved slug, passed through esc_html() as it always has been, or the default
	 * slug if none is saved. Some saved slugs give staff URLs that can never work, for example
	 * one with an apostrophe: esc_html() turns it into &#039;, and the "#" breaks WordPress's
	 * rewrite rules, so the staff pages are not found and every page load logs a PHP warning.
	 * Only for those slugs, other slugs are used:
	 *
	 * - If the archive only fails because of a slash at the slug's start or end, the archive
	 *   gets the slug without them, and single staff member URLs stay the same.
	 * - Otherwise both are sanitize_title() of the saved slug, or the default slug if that
	 *   doesn't work either.
	 *
	 * A slug whose URLs work keeps them exactly, and the saved slug is never changed.
	 *
	 * @since 3.0
	 * @return array{rewrite: string, archive: string} The single page (rewrite) and archive slugs.
	 */
	private static function url_slugs() {
		$saved   = Settings::get( 'slug' );
		$default = esc_html( get_option( '_staff_listing_default_slug' ) );

		if ( ! $saved ) {
			return array(
				'rewrite' => $default,
				'archive' => $default,
			);
		}

		$slug = esc_html( $saved );
		foreach ( array( $slug, trim( $slug, '/' ) ) as $archive ) {
			if ( self::slug_works( $slug, $archive ) ) {
				return array(
					'rewrite' => $slug,
					'archive' => $archive,
				);
			}
		}

		// sanitize_title() percent-encodes letters outside ASCII, and "%" can't be in the slug,
		// so decode them, unless that gives invalid UTF-8.
		$title   = sanitize_title( $saved );
		$decoded = rawurldecode( $title );
		if ( 1 === preg_match( '//u', $decoded ) ) {
			$title = $decoded;
		}
		if ( ! self::slug_works( $title, $title ) ) {
			$title = $default;
		}

		return array(
			'rewrite' => $title,
			'archive' => $title,
		);
	}

	/**
	 * Whether the staff archive and single URLs built from these slugs reach the staff pages.
	 *
	 * WordPress puts the slugs into rewrite rules unchanged, wraps each rule in "#^...#" and
	 * uses the first rule that matches the path the browser requests for the link. This builds
	 * the post type's rules as register_post_type() would, and checks which rule each link's
	 * path matches.
	 *
	 * @since 3.0
	 * @param string $slug    The post type's rewrite slug.
	 * @param string $archive The archive slug.
	 * @return bool
	 */
	private static function slug_works( $slug, $archive ) {
		global $wp_rewrite;

		// Too early to tell: use the slug as it is, as before 3.0.
		if ( ! $wp_rewrite instanceof \WP_Rewrite ) {
			return true;
		}

		// WordPress reads an archive slug of '0' as no archive. '#' ends the rule's pattern,
		// and a URL's path; '?' ends a URL's path; '%' is read as the start of a permalink tag
		// such as %staff-member%.
		if ( '' === trim( $slug, '/' ) || in_array( $archive, array( '', '0' ), true ) || false !== strpbrk( $slug, '#?%' ) ) {
			return false;
		}

		$rules = self::rewrite_rules( $slug, $archive );

		return array( 'post_type' => 'staff-member' ) === self::matched_query( $rules, self::requested_path( $archive ) )
			&& array( 'staff-member' => 'staff-member-name' ) === self::matched_query( $rules, self::requested_path( ltrim( $slug, '/' ) . '/staff-member-name' ) );
	}

	/**
	 * The staff post type's rewrite rules, in order, as register_post_type() adds them.
	 *
	 * @since 3.0
	 * @param string $slug    The post type's rewrite slug.
	 * @param string $archive The archive slug.
	 * @return array<string, string> Queries keyed by rule.
	 */
	private static function rewrite_rules( $slug, $archive ) {
		global $wp_rewrite;

		// A copy, so the rewrite tag is only added here. The rules are the same with or without
		// pretty permalinks, except that without them WordPress writes $1 for $matches[1].
		$rewrite          = clone $wp_rewrite;
		$rewrite->matches = 'matches';
		$rewrite->add_rewrite_tag( '%staff-member%', '([^/]+)', 'staff-member=' );

		$rules = array( "$archive/?$" => 'index.php?post_type=staff-member' );
		if ( $rewrite->feeds ) {
			$feeds                              = '(' . trim( implode( '|', $rewrite->feeds ) ) . ')';
			$rules[ "$archive/feed/$feeds/?$" ] = 'index.php?post_type=staff-member&feed=$matches[1]';
			$rules[ "$archive/$feeds/?$" ]      = 'index.php?post_type=staff-member&feed=$matches[1]';
		}
		$rules[ "$archive/{$rewrite->pagination_base}/([0-9]{1,})/?$" ] = 'index.php?post_type=staff-member&paged=$matches[1]';

		return array_merge( $rules, $rewrite->generate_rewrite_rules( "$slug/%staff-member%", EP_PERMALINK ) );
	}

	/**
	 * The query vars (those with a value) from the first rule that matches a path, as in
	 * WP::parse_request(): each rule is tried against the path as the browser sends it
	 * (spaces, quotes, angle brackets, braces, backticks, control characters and non-ASCII
	 * bytes percent-encoded), then url-decoded.
	 *
	 * @since 3.0
	 * @param array<string, string> $rules Queries keyed by rule.
	 * @param string                $path  The path, from requested_path().
	 * @return array<string, string>|null Null if no rule matches.
	 */
	private static function matched_query( $rules, $path ) {
		if ( '' === $path ) {
			return null;
		}

		$sent = preg_replace_callback(
			'/[\x00-\x20"<>`{}\x7f-\xff]/',
			function ( $matches ) {
				return rawurlencode( $matches[0] );
			},
			$path
		);

		foreach ( $rules as $rule => $query ) {
			foreach ( array( $sent, urldecode( $sent ) ) as $request ) {
				// A slug can make the pattern invalid; that counts as no match.
				if ( 1 === @preg_match( "#^$rule#", $request, $matches ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					parse_str( \WP_MatchesMapRegex::apply( preg_replace( '!^.+\?!', '', $query ), $matches ), $vars );
					return array_filter(
						$vars,
						function ( $value ) {
							return '' !== $value;
						}
					);
				}
			}
		}

		return null;
	}

	/**
	 * The path WordPress matches for a link to home_url( "/$path/" ): browsers drop tabs and
	 * line breaks, read a backslash as '/' and resolve "." and ".." segments, and WordPress
	 * ignores the slashes at the ends.
	 *
	 * @since 3.0
	 * @param string $path The path in the link (without '#', '?' or '%').
	 * @return string
	 */
	private static function requested_path( $path ) {
		$path     = str_replace( array( "\t", "\n", "\r" ), '', $path );
		$path     = str_replace( '\\', '/', '/' . $path . '/' );
		$segments = array();

		foreach ( explode( '/', $path ) as $segment ) {
			if ( '..' === $segment ) {
				array_pop( $segments );
			} elseif ( '.' !== $segment ) {
				$segments[] = $segment;
			}
		}

		return trim( implode( '/', $segments ), '/' );
	}

	/**
	 * Maybe flush rewrite rules
	 *
	 * @since 2.0
	 */
	public function maybe_flush_rewrite_rules() {

		if ( get_option( '_staff_listing_flush_rewrite_rules_flag' ) ) {

			// Flush the rewrite rules.
			flush_rewrite_rules();

			// Remove our flag.
			delete_option( '_staff_listing_flush_rewrite_rules_flag' );

		}

	}


	/**
	 * Register plugin shortcode(s)
	 *
	 * @since 1.17
	 */
	public function staff_member_register_shortcodes() {

		add_shortcode( 'simple-staff-list', array( $this, 'staff_member_simple_staff_list_shortcode_callback' ) );

	}

	/**
	 * Callback for [simple-staff-list]
	 *
	 * @since 1.17
	 * @param array $atts Array of attributes passed in with the shortcode.
	 * @return string The staff list.
	 */
	public function staff_member_simple_staff_list_shortcode_callback( $atts = array() ) {

		global $sslp_sc_output;

		$this->simple_staff_list_shortcode_atts = shortcode_atts( $this->simple_staff_list_shortcode_atts_defaults, $atts, 'simple-staff-list' );

		$output = ( new Shortcode() )->render( $this->simple_staff_list_shortcode_atts );

		// Before 3.0 the output was passed back in this global, so code that reads it after the
		// shortcode runs still finds the latest list there.
		$sslp_sc_output = $output;

		return $output;

	}

}
