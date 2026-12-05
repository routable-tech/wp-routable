<?php
/**
 * Fake of WooCommerce's WC_Order_Item_Shipping.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * A shipping line.
 */
class WC_Order_Item_Shipping extends WC_Order_Item {

	/**
	 * Props.
	 *
	 * @var array<string, mixed>
	 */
	protected $data = array(
		'order_id'  => 0,
		'name'      => '',
		'method_id' => '',
		'total'     => '0',
		'total_tax' => '0',
	);

	public function get_type() {
		return 'shipping';
	}

	public function get_method_id() {
		return (string) $this->get_prop( 'method_id' );
	}

	/**
	 * @param string $value Method ID.
	 */
	public function set_method_id( $value ) {
		$this->set_prop( 'method_id', (string) $value );
	}

	public function get_total() {
		return (string) $this->get_prop( 'total' );
	}

	/**
	 * @param string|float $value Total excluding tax.
	 */
	public function set_total( $value ) {
		$this->set_prop( 'total', (string) $value );
	}

	public function get_total_tax() {
		return (string) $this->get_prop( 'total_tax' );
	}

	/**
	 * @param string|float $value Tax.
	 */
	public function set_total_tax( $value ) {
		$this->set_prop( 'total_tax', (string) $value );
	}
}
