<?php
/**
 * The Order page's Ajax handler (wp_ajax_staff_member_update_post_order).
 *
 * @package Simple_Staff_List
 */

/**
 * Order handler tests.
 *
 * @group admin
 * @group order
 */
class SSLP_Test_Ajax_Order extends SSLP_Ajax_UnitTestCase {

	/**
	 * Three staff members, in creation order.
	 *
	 * @var int[]
	 */
	private $staff = array();

	public function set_up() {
		parent::set_up();
		$this->_setRole( 'administrator' );
		foreach ( array( 'A', 'B', 'C' ) as $i => $name ) {
			$this->staff[] = $this->create_staff_member( array( 'name' => $name, 'menu_order' => $i ) );
		}
	}

	/**
	 * Post the order the way the Order page's JavaScript does: sortable('toArray') gives
	 * the row IDs ("post-12") in their new order.
	 *
	 * @param array       $order Row IDs.
	 * @param string|null $nonce Nonce, or null for a valid one.
	 */
	private function post_order( $order, $nonce = null ) {
		$_POST['order'] = $order;
		$_POST['nonce'] = null === $nonce ? wp_create_nonce( 'sslp-order' ) : $nonce;
	}

	private function menu_orders() {
		$orders = array();
		foreach ( $this->staff as $id ) {
			$orders[] = (int) get_post_field( 'menu_order', $id );
		}
		return $orders;
	}

	public function test_saves_the_new_order() {
		list( $a, $b, $c ) = $this->staff;
		$this->post_order( array( "post-$c", "post-$a", "post-$b" ) );

		$response = $this->ajax_json( 'staff_member_update_post_order' );

		$this->assertSame( array( 'success' => true, 'data' => 'Order updated' ), $response );
		$this->assertSame( array( 1, 2, 0 ), $this->menu_orders() );
	}

	public function test_new_order_is_used_by_the_shortcode() {
		list( $a, $b, $c ) = $this->staff;
		$this->post_order( array( "post-$c", "post-$a", "post-$b" ) );
		$this->ajax_json( 'staff_member_update_post_order' );

		$this->set_template( '[staff_loop][staff-name],[/staff_loop]' );
		update_option( '_staff_listing_write_external_css', 'yes' );

		$this->assertSame( 'C,A,B,', preg_replace( '/\s+/', '', wp_strip_all_tags( preg_replace( '#<!--.*?-->#', '', do_shortcode( '[simple-staff-list]' ) ) ) ) );
	}

	public function test_accepts_ids_without_the_post_prefix() {
		list( $a, $b, $c ) = $this->staff;
		$this->post_order( array( (string) $b, "POST-$c", "post-$a" ) );

		$this->ajax_json( 'staff_member_update_post_order' );

		$this->assertSame( array( 2, 0, 1 ), $this->menu_orders() );
	}

	public function test_uses_the_array_keys_as_the_menu_order() {
		list( $a, $b, $c ) = $this->staff;
		$this->post_order(
			array(
				10 => "post-$a",
				20 => "post-$b",
				5  => "post-$c",
			)
		);

		$this->ajax_json( 'staff_member_update_post_order' );

		$this->assertSame( array( 10, 20, 5 ), $this->menu_orders() );
	}

	public function test_skips_posts_that_are_not_staff_members() {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'menu_order' => 7 ) );
		list( $a ) = $this->staff;
		$this->post_order( array( "post-$page", "post-$a" ) );

		$response = $this->ajax_json( 'staff_member_update_post_order' );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 7, (int) get_post_field( 'menu_order', $page ) );
		$this->assertSame( 1, (int) get_post_field( 'menu_order', $a ) );
	}

	public function test_editors_can_reorder() {
		$this->_setRole( 'editor' );
		list( $a, $b, $c ) = $this->staff;
		$this->post_order( array( "post-$c", "post-$b", "post-$a" ) );

		$response = $this->ajax_json( 'staff_member_update_post_order' );

		$this->assertTrue( $response['success'] );
		$this->assertSame( array( 2, 1, 0 ), $this->menu_orders() );
	}

	/**
	 * @dataProvider data_rejected_requests
	 *
	 * @param string      $role     Role.
	 * @param string|null $nonce    'valid', 'bad' or null for none.
	 * @param mixed       $order    Posted order, or null for none.
	 * @param string      $message  Error message.
	 */
	public function test_rejected_requests_change_nothing( $role, $nonce, $order, $message ) {
		$this->_setRole( $role );
		list( $a, $b, $c ) = $this->staff;
		if ( null !== $order ) {
			$_POST['order'] = 'staff' === $order ? array( "post-$c", "post-$b", "post-$a" ) : $order;
		}
		if ( 'valid' === $nonce ) {
			$_POST['nonce'] = wp_create_nonce( 'sslp-order' );
		} elseif ( 'bad' === $nonce ) {
			$_POST['nonce'] = 'bad';
		}

		$response = $this->ajax_json( 'staff_member_update_post_order' );

		$this->assertSame( array( 'success' => false, 'data' => $message ), $response );
		$this->assertSame( array( 0, 1, 2 ), $this->menu_orders() );
	}

	public function data_rejected_requests() {
		return array(
			'no nonce'            => array( 'administrator', null, 'staff', "Cheatin' uh?" ),
			'bad nonce'           => array( 'administrator', 'bad', 'staff', "Cheatin' uh?" ),
			'author'              => array( 'author', 'valid', 'staff', "Cheatin' uh?" ),
			'subscriber'          => array( 'subscriber', 'valid', 'staff', "Cheatin' uh?" ),
			'no order'            => array( 'administrator', 'valid', null, 'Invalid order.' ),
			'order is not a list' => array( 'administrator', 'valid', 'post-1', 'Invalid order.' ),
		);
	}

	public function test_logged_out_users_are_not_handled() {
		wp_set_current_user( 0 );

		$this->assertFalse( has_action( 'wp_ajax_nopriv_staff_member_update_post_order' ) );
	}
}
