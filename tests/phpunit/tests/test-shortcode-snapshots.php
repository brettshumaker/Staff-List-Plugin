<?php
/**
 * Snapshot tests for [simple-staff-list] output.
 *
 * The automated form of tools/snapshot.php: every attribute, both CSS modes and two
 * templates, compared with saved files in tests/phpunit/snapshots/. Shortcode output must
 * stay identical unless a change is an intended, changelogged fix.
 *
 * Regenerate the files with `composer test:update-snapshots` and review the diff.
 *
 * @package Simple_Staff_List
 */

/**
 * Shortcode snapshot tests.
 *
 * @group shortcode
 * @group snapshot
 */
class SSLP_Test_Shortcode_Snapshots extends SSLP_UnitTestCase {

	/**
	 * The template with every tag, as in tools/snapshot.php.
	 */
	const ALL_TAGS_TEMPLATE = '[staff_loop]<div>[staff-name]|[staff-name-slug]|[staff-photo-url]|[staff-position]|[staff-email]|[staff-phone]|[staff-bio]|[staff-facebook]|[staff-twitter]</div>[staff-name-formatted][staff-position-formatted][staff-photo][staff-email-link][staff-bio-formatted][/staff_loop]';

	/**
	 * Staff member used for the id="" case.
	 *
	 * @var int
	 */
	private $first_staff_id;

	public function set_up() {
		parent::set_up();

		$this->use_pretty_permalinks();

		// Groups as on the release test site: one whose slug differs from its name.
		$this->get_or_create_group( 'Leadership' );
		$this->get_or_create_group( 'Support Team', 'support' );

		$this->first_staff_id = $this->create_staff_member(
			array(
				'name'       => 'Jane Doe',
				'menu_order' => 0,
				'position'   => 'Executive Director',
				'email'      => 'jane@example.com',
				'phone'      => '(555) 123-4567',
				'bio'        => "Jane leads the team.\n\nShe has <strong>twenty</strong> years of experience & a <a href=\"https://example.com\">website</a>.",
				'facebook'   => 'facebook.com/janedoe',
				'twitter'    => 'janedoe',
				'groups'     => array( 'Leadership' ),
				'photo'      => true,
			)
		);

		$this->create_staff_member(
			array(
				'name'       => "Sean O'Brien",
				'menu_order' => 1,
				'position'   => 'Support "Lead"',
				'email'      => 'sean.obrien+staff@example.com',
				'phone'      => '+44 20 7946 0958',
				'facebook'   => 'https://www.facebook.com/sean',
				'groups'     => array( 'Support Team' ),
			)
		);

		$this->create_staff_member(
			array(
				'name'       => 'No Meta',
				'menu_order' => 2,
			)
		);

		$this->create_staff_member(
			array(
				'name'       => 'Pat & Lee',
				'menu_order' => 3,
				'position'   => 'Sales & Marketing',
				'bio'        => 'Line one<br>Line two',
				'groups'     => array( 'Leadership', 'Support Team' ),
			)
		);

		// Not published, so never listed.
		$this->create_staff_member(
			array(
				'name'        => 'Draft Person',
				'menu_order'  => 4,
				'post_status' => 'draft',
				'groups'      => array( 'Leadership' ),
			)
		);
	}

	/**
	 * Every combination of shortcode attributes, CSS mode and template.
	 *
	 * @return array
	 */
	public function data_cases() {
		$atts = array(
			'default'       => '',
			'group-name'    => 'group="Leadership"',
			'group-name-lc' => 'group="support team"',
			'group-slug'    => 'group="support"',
			'id'            => 'id={first}',
			'order-desc'    => 'order="DESC"',
			'wrap-class'    => 'wrap_class="my-class"',
			'image-size'    => 'image_size="thumbnail"',
		);

		$cases = array();
		foreach ( array( 'tpl-default', 'tpl-alltags' ) as $template ) {
			foreach ( array( 'css-inline', 'css-external' ) as $css ) {
				foreach ( $atts as $name => $att_string ) {
					$cases[ "$template--$css--$name" ] = array( $template, $css, $att_string );
				}
			}
		}

		return $cases;
	}

	/**
	 * @dataProvider data_cases
	 *
	 * @param string $template   Template case.
	 * @param string $css        CSS mode case.
	 * @param string $att_string Shortcode attributes.
	 */
	public function test_shortcode_output_matches_snapshot( $template, $css, $att_string ) {
		$this->set_template( 'tpl-default' === $template ? get_option( '_staff_listing_default_html' ) : self::ALL_TAGS_TEMPLATE );
		update_option( '_staff_listing_write_external_css', 'css-inline' === $css ? 'no' : 'yes' );

		$output = $this->render_shortcode( str_replace( '{first}', $this->first_staff_id, $att_string ) );

		$this->assertMatchesSnapshot( $this->dataName(), $this->normalize( $output ) );
	}

	/**
	 * Make output stable between runs: decode antispambot() and remove the upload date folder.
	 *
	 * @param string $html Output.
	 * @return string
	 */
	private function normalize( $html ) {
		$html = $this->decode_antispambot( $html );

		// Uploads go in a year/month folder, and a leftover file can make WordPress add -1, -2...
		$html = preg_replace( '#/uploads/\d{4}/\d{2}/#', '/uploads/YYYY/MM/', $html );
		$html = preg_replace( '#canola(?:-\d+)?(-\d+x\d+)?\.jpg#', 'canola$1.jpg', $html );

		return $html;
	}

	/**
	 * Compare output with a saved snapshot file.
	 *
	 * The file is written instead when SSLP_UPDATE_SNAPSHOTS=1, or when it doesn't exist yet
	 * outside CI (in CI a missing file fails the test).
	 *
	 * @param string $name   Snapshot name.
	 * @param string $actual Output.
	 */
	private function assertMatchesSnapshot( $name, $actual ) {
		$file = SSLP_TESTS_DIR . '/phpunit/snapshots/' . $name . '.html';

		$update = '1' === getenv( 'SSLP_UPDATE_SNAPSHOTS' );
		if ( $update || ( ! file_exists( $file ) && ! getenv( 'CI' ) ) ) {
			wp_mkdir_p( dirname( $file ) );
			file_put_contents( $file, $actual ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( ! $update ) {
				$this->markTestIncomplete( "Snapshot $name.html was missing, so it was written. Review it and run the tests again." );
			}
		}

		$this->assertFileExists( $file, "Snapshot $name.html is missing. Run `composer test:update-snapshots` locally and commit it." );
		$this->assertSame( file_get_contents( $file ), $actual, "Output differs from snapshot $name.html." ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
