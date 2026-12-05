<?php
/**
 * Fake of WooCommerce's WC_Order_Item_Fee.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * A fee line (negative for a discount fee).
 */
class WC_Order_Item_Fee extends WC_Order_Item {

	/**
	 * Props.
	 *
	 * @var array<string, mixed>
	 */
	protected $data = array(
		'order_id'   => 0,
		'name'       => '',
		'tax_status' => 'taxable',
		'total'      => '0',
		'total_tax'  => '0',
	);

	public function get_type() {
		return 'fee';
	}

	public function get_tax_status() {
		return (string) $this->get_prop( 'tax_status' );
	}

	/**
	 * @param string $value `taxable` or `none`.
	 */
	public function set_tax_status( $value ) {
		$this->set_prop( 'tax_status', (string) $value );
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
