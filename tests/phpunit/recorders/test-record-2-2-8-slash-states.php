<?php
/**
 * Records tests/phpunit/fixtures/slash-handling/ on 2.2.8. Not part of the test suite.
 *
 * Each fixture holds a state from SSLP_Slash_States as 2.2.8 builds it: the old options exactly
 * as 2.2.8 stored them, the theme CSS file, the values 2.2.8 reads from them
 * (stripslashes_deep()), and everything 2.2.8 showed: the shortcode, the CSS it loaded, the
 * post type labels and slug, and the Options and Templates pages.
 *
 * To record again (the fixtures are 2.2.8's behavior and should never need it):
 *
 *     git worktree add /tmp/sslp-228 v2.2.8
 *     ln -s "$PWD/vendor" "$PWD/.wp-tests" /tmp/sslp-228/
 *     cp tests/phpunit/includes/trait-sslp-slash-states.php /tmp/sslp-228/tests/phpunit/includes/
 *     cp tests/phpunit/recorders/test-record-2-2-8-slash-states.php /tmp/sslp-228/tests/phpunit/tests/
 *     cd /tmp/sslp-228 && SSLP_RECORD_DIR="$OLDPWD/tests/phpunit/fixtures/slash-handling" vendor/bin/phpunit --filter Record_2_2_8
 *
 * @package Simple_Staff_List
 */

require_once SSLP_TESTS_DIR . '/phpunit/includes/trait-sslp-slash-states.php';

/**
 * Records the slash-handling fixtures.
 */
class SSLP_Test_Record_2_2_8_Slash_States extends SSLP_UnitTestCase {
	use SSLP_Slash_States;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->remove_slash_css_file();
	}

	public function tear_down() {
		$this->remove_slash_css_file();
		parent::tear_down();
	}

	public function data_states() {
		$data = array();
		foreach ( array_keys( self::slash_states() ) as $state ) {
			$data[ $state ] = array( $state );
		}

		return $data;
	}

	/**
	 * @dataProvider data_states
	 *
	 * @param string $state State name.
	 */
	public function test_record( $state ) {
		$dir = getenv( 'SSLP_RECORD_DIR' );
		if ( ! $dir ) {
			$this->markTestSkipped( 'Set SSLP_RECORD_DIR.' );
		}

		$this->use_pretty_permalinks();
		$steps = self::slash_states()[ $state ];
		foreach ( $steps as $step ) {
			$this->run_slash_step( $step );
		}
		$this->add_slash_staff();

		$stored = $this->stored_slash_values();
		$record = array(
			'recorded_on'    => 'Simple Staff List ' . $this->plugin_version() . ', WordPress ' . get_bloginfo( 'version' ),
			'steps'          => $steps,
			'stored'         => $stored,
			'read_by_2_2_8'  => stripslashes_deep( $stored['options'] ),
			'output'         => $this->capture_slash_output(),
		);

		$this->assertSame( '2.2.8', $this->plugin_version() );
		$this->assertNotFalse( file_put_contents( "$dir/$state.json", wp_json_encode( $record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" ) );
	}
}
