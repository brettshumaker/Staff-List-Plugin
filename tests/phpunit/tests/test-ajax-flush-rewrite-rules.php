<?php
/**
 * The Options page's rewrite-rule flush (wp_ajax_sslp_flush_rewrite_rules).
 *
 * @package Simple_Staff_List
 */

/**
 * Flush handler tests.
 *
 * @group admin
 * @group options
 */
class SSLP_Test_Ajax_Flush_Rewrite_Rules extends SSLP_Ajax_UnitTestCase {

	/**
	 * Store sentinel rules so a flush is visible.
	 */
	private function plant_rules() {
		update_option( 'rewrite_rules', array( 'sslp-sentinel' => 'index.php' ) );
	}

	private function rules_were_flushed() {
		$rules = get_option( 'rewrite_rules' );
		return ! is_array( $rules ) || ! isset( $rules['sslp-sentinel'] );
	}

	public function test_flushes_the_rules() {
		$this->_setRole( 'editor' );
		$this->plant_rules();
		$_POST['security'] = wp_create_nonce( 'sslp_flush_rewrite_rules' );

		$this->assertSame( array( 'success' => true ), $this->ajax_json( 'sslp_flush_rewrite_rules' ) );
		$this->assertTrue( $this->rules_were_flushed() );
	}

	/**
	 * @dataProvider data_rejected_requests
	 *
	 * @param string      $role  Role.
	 * @param string|null $nonce 'valid', 'bad' or null.
	 */
	public function test_rejected_requests_do_not_flush( $role, $nonce ) {
		$this->_setRole( $role );
		$this->plant_rules();
		if ( 'valid' === $nonce ) {
			$_POST['security'] = wp_create_nonce( 'sslp_flush_rewrite_rules' );
		} elseif ( 'bad' === $nonce ) {
			$_POST['security'] = 'bad';
		}

		$this->assertSame( array( 'success' => false ), $this->ajax_json( 'sslp_flush_rewrite_rules' ) );
		$this->assertFalse( $this->rules_were_flushed() );
	}

	public function data_rejected_requests() {
		return array(
			'no nonce'  => array( 'administrator', null ),
			'bad nonce' => array( 'administrator', 'bad' ),
			'author'    => array( 'author', 'valid' ),
		);
	}
}
