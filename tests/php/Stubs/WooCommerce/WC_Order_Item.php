<?php
/**
 * Fake of WooCommerce's WC_Order_Item.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * An order line: name, quantity, the order it belongs to.
 */
class WC_Order_Item extends WC_Data {

	/**
	 * Props.
	 *
	 * @var array<string, mixed>
	 */
	protected $data = array(
		'order_id' => 0,
		'name'     => '',
	);

	public function get_type() {
		return '';
	}

	public function get_order_id() {
		return (int) $this->get_prop( 'order_id' );
	}

	/**
	 * @param int $order_id Order ID.
	 */
	public function set_order_id( $order_id ) {
		$this->set_prop( 'order_id', (int) $order_id );
	}

	public function get_name() {
		return (string) $this->get_prop( 'name' );
	}

	/**
	 * @param string $name Name.
	 */
	public function set_name( $name ) {
		$this->set_prop( 'name', (string) $name );
	}

	public function get_quantity() {
		return 1;
	}
}
