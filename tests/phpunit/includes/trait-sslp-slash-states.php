<?php
/**
 * Database states with quotes, apostrophes, backslashes and CSS escapes in every setting, built
 * by the plugin's own code: the activator, the Templates page and the Options page.
 *
 * Used twice:
 *
 * - tests/phpunit/recorders/test-record-2-2-8-slash-states.php ran these steps on 2.2.8 and saved
 *   what 2.2.8 stored and showed in tests/phpunit/fixtures/slash-handling/.
 * - test-slash-handling.php loads those stored values into 3.0, and runs the same steps on 3.0.
 *
 * This file must keep working on 2.2.8, so it uses no 3.0 code.
 *
 * @package Simple_Staff_List
 */

/**
 * Builds and captures the slash-handling states.
 */
trait SSLP_Slash_States {

	/**
	 * Every setting's old option, by sslp_settings key.
	 *
	 * @var array<string, string>
	 */
	protected static $setting_options = array(
		'slug'          => '_staff_listing_custom_slug',
		'name_singular' => '_staff_listing_custom_name_singular',
		'name_plural'   => '_staff_listing_custom_name_plural',
		'template'      => '_staff_listing_custom_html',
		'css'           => '_staff_listing_custom_css',
		'css_output'    => '_staff_listing_write_external_css',
	);

	/**
	 * The steps that build each state, as typed by a site owner.
	 *
	 * Step types: ['empty_database'], ['activate'], ['option', name, value],
	 * ['theme_css', contents], ['post', page, fields, limited user], ['get', page].
	 *
	 * @return array<string, array>
	 */
	protected static function slash_states() {
		$template = <<<'HTML'
[staff_loop]<div class="card" data-team='a "b"'>[staff-name-formatted] <span>C:\Staff\new</span> <code>\\server\share</code> <q>It\'s \"quoted\"</q> [staff-position] [staff-email-link]</div>[/staff_loop]
HTML;

		// The template saved without unfiltered_html goes through wp_kses_post(). Its attribute values
		// hold no quotes: newer WordPress versions rewrite quotes in attributes differently.
		$kses_template = <<<'HTML'
[staff_loop]<div class="card">[staff-name-formatted] <span>C:\Staff\new</span> <code>\\server\share</code> <q>It\'s \"quoted\"</q> [staff-position] [staff-email-link]</div>[/staff_loop]
HTML;

		$css = <<<'CSS'
.staff-member-name:before { content: "\201C"; }
.staff-member-name:after { content: '\'' "\\" "\""; }
.card { font-family: "O'Neil Sans", sans-serif; }
CSS;

		$edited_css = <<<'CSS'
/* Edited in the theme file */
.staff-member-position:before { content: "\2014\00a0"; }
.card q:after { content: '\'s \\'; }
CSS;

		$options = array(
			'staff-listing-slug'          => 'staff\'s-"list"\dir',
			'staff-listing-name-singular' => 'O\'Member "Lead" \ Staff',
			'staff-listing-name-plural'   => 'Our "Team" \\\\ Crew\'s',
		);

		$other_options = array(
			'staff-listing-slug'          => 'people',
			'staff-listing-name-singular' => 'Membre d\'équipe',
			'staff-listing-name-plural'   => 'Back\slash \\\' \"',
		);

		return array(
			'new-install'                      => array(
				array( 'empty_database' ),
				array( 'activate' ),
			),
			'theme-css-file-at-activation'     => array(
				array( 'option', '_staff_listing_write_external_css', 'yes' ),
				array( 'theme_css', $css ),
				array( 'activate' ),
			),
			'saved-on-the-forms'               => array(
				array(
					'post',
					'template',
					array(
						'staff-listing-html' => $template,
						'staff-listing-css'  => $css,
					),
					false,
				),
				array( 'post', 'options', $options, false ),
			),
			'saved-with-external-css'          => array(
				array(
					'post',
					'template',
					array(
						'staff-listing-html' => $template,
						'staff-listing-css'  => $css,
						'write-external-css' => 'yes',
					),
					false,
				),
				array( 'theme_css', $edited_css ),
				array( 'get', 'template' ),
				array( 'post', 'options', $other_options, false ),
			),
			'template-without-unfiltered-html' => array(
				array( 'post', 'template', array( 'staff-listing-html' => $kses_template ), true ),
			),
		);
	}

	/**
	 * The theme file used for external CSS.
	 *
	 * @return string
	 */
	protected function slash_css_file() {
		return get_stylesheet_directory() . '/simple-staff-list-custom.css';
	}

	/**
	 * Remove the theme CSS file.
	 */
	protected function remove_slash_css_file() {
		if ( file_exists( $this->slash_css_file() ) ) {
			unlink( $this->slash_css_file() );
		}
	}

	/**
	 * Run one step.
	 *
	 * @param array $step Step.
	 */
	protected function run_slash_step( $step ) {
		switch ( $step[0] ) {
			case 'empty_database':
				global $wpdb;
				$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_staff\\_listing\\_%' OR option_name IN ( '_simple_staff_list_version', 'sslp_settings' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				wp_cache_flush();
				break;

			case 'activate':
				activate_simple_staff_list();
				break;

			case 'option':
				update_option( $step[1], $step[2] );
				break;

			case 'theme_css':
				file_put_contents( $this->slash_css_file(), $step[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				break;

			case 'post':
				$this->post_slash_form( $step[1], $step[2], $step[3] );
				break;

			case 'get':
				$this->render_admin_page( $step[1] );
				break;
		}
	}

	/**
	 * Submit the Templates or Options page, as the browser sends it (WordPress slashes $_POST).
	 *
	 * @param string $page    'template' or 'options'.
	 * @param array  $fields  Fields as typed.
	 * @param bool   $limited Whether the user lacks unfiltered_html.
	 */
	protected function post_slash_form( $page, $fields, $limited ) {
		$nonces = array(
			'template' => array( 'staff-list-template', 'staff-member-template' ),
			'options'  => array( 'staff-list-options', 'staff-member-options' ),
		);

		$no_unfiltered_html = function ( $caps, $cap ) {
			return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		if ( $limited ) {
			add_filter( 'map_meta_cap', $no_unfiltered_html, 10, 2 );
		}

		$_POST                        = wp_slash( $fields );
		$_POST[ $nonces[ $page ][0] ] = wp_create_nonce( $nonces[ $page ][1] );
		$_REQUEST                     = $_POST;

		try {
			$this->render_admin_page( $page );
		} finally {
			$_POST    = array();
			$_REQUEST = array();
			remove_filter( 'map_meta_cap', $no_unfiltered_html, 10 );
		}
	}

	/**
	 * Staff members with quotes and apostrophes, in a group.
	 */
	protected function add_slash_staff() {
		$this->create_staff_member(
			array(
				'name'       => 'Jane "JD" Doe',
				'position'   => 'Director\'s Assistant',
				'email'      => 'jane@example.com',
				'bio'        => "Jane's bio, with a \\ backslash.",
				'groups'     => array( 'Leadership' ),
				'menu_order' => 0,
			)
		);
		$this->create_staff_member(
			array(
				'name'       => "Sean O'Brien",
				'position'   => 'Support "Lead"',
				'email'      => 'sean@example.com',
				'menu_order' => 1,
			)
		);
	}

	/**
	 * The settings' old options as stored, and the theme CSS file.
	 *
	 * @return array
	 */
	protected function stored_slash_values() {
		$options = array();
		foreach ( self::$setting_options as $option ) {
			$options[ $option ] = get_option( $option );
		}

		return array(
			'options'    => $options,
			'theme_file' => file_exists( $this->slash_css_file() ) ? file_get_contents( $this->slash_css_file() ) : null, // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		);
	}

	/**
	 * Make a rendered admin page comparable: no nonce or referer values, no sidebar.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	protected function normalize_slash_page( $html ) {
		$html = preg_replace( '#(name="staff-list-(?:options|template)" value=")[0-9a-f]{10}"#', '$1NONCE"', $html );
		$html = preg_replace( '#(name="_wp_http_referer" value=")[^"]*"#', '$1"', $html );

		return preg_replace( '#<div class="sslp-sidebar sslp-column last">.*$#s', '', $html );
	}

	/**
	 * Everything the settings affect: the shortcode, the CSS the front end loads, the post
	 * type labels and slug, and the Options and Templates pages (rendered last, because the
	 * Templates page copies the theme file into the CSS option when external CSS is on).
	 *
	 * @return array
	 */
	protected function capture_slash_output() {
		$public = $this->get_public();
		$public->staff_member_init();
		$post_type = get_post_type_object( 'staff-member' );

		$GLOBALS['wp_styles'] = null;
		$public->enqueue_styles();

		return array(
			'shortcode'       => $this->decode_antispambot( $this->render_shortcode() ),
			'shortcode-group' => $this->decode_antispambot( $this->render_shortcode( 'group="Leadership"' ) ),
			'external-css'    => wp_style_is( 'staff-list-custom-css' ),
			'labels'          => (array) $post_type->labels,
			'rewrite-slug'    => $post_type->rewrite['slug'],
			'options-page'    => $this->normalize_slash_page( $this->render_admin_page( 'options' ) ),
			'templates-page'  => $this->normalize_slash_page( $this->render_admin_page( 'template' ) ),
		);
	}
}
