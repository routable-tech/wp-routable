<?php
/**
 * Fake of WooCommerce's WC_Order_Item_Coupon.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * A coupon line: code, discount and discount tax (positive amounts).
 */
class WC_Order_Item_Coupon extends WC_Order_Item {

	/**
	 * Props.
	 *
	 * @var array<string, mixed>
	 */
	protected $data = array(
		'order_id'     => 0,
		'name'         => '',
		'code'         => '',
		'discount'     => '0',
		'discount_tax' => '0',
	);

	public function get_type() {
		return 'coupon';
	}

	public function get_code() {
		return (string) $this->get_prop( 'code' );
	}

	/**
	 * @param string $value Code (also the name, as WooCommerce does).
	 */
	public function set_code( $value ) {
		$this->set_prop( 'code', (string) $value );
		$this->set_name( (string) $value );
	}

	public function get_discount() {
		return (string) $this->get_prop( 'discount' );
	}

	/**
	 * @param string|float $value Discount excluding tax.
	 */
	public function set_discount( $value ) {
		$this->set_prop( 'discount', (string) $value );
	}

	public function get_discount_tax() {
		return (string) $this->get_prop( 'discount_tax' );
	}

	/**
	 * @param string|float $value Tax on the discount.
	 */
	public function set_discount_tax( $value ) {
		$this->set_prop( 'discount_tax', (string) $value );
	}
}
