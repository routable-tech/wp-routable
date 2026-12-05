<?php
/**
 * Fake of WooCommerce's WC_Order_Item_Product.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * A product line. Totals are decimal strings, as WooCommerce stores them.
 */
class WC_Order_Item_Product extends WC_Order_Item {

	/**
	 * Props.
	 *
	 * @var array<string, mixed>
	 */
	protected $data = array(
		'order_id'     => 0,
		'name'         => '',
		'product_id'   => 0,
		'variation_id' => 0,
		'quantity'     => 1,
		'subtotal'     => '0',
		'subtotal_tax' => '0',
		'total'        => '0',
		'total_tax'    => '0',
	);

	/**
	 * The product, when set.
	 *
	 * @var WC_Product|null
	 */
	private $product = null;

	public function get_type() {
		return 'line_item';
	}

	public function get_quantity() {
		return (int) $this->get_prop( 'quantity' );
	}

	/**
	 * @param int|float $quantity Quantity.
	 */
	public function set_quantity( $quantity ) {
		$this->set_prop( 'quantity', (int) $quantity );
	}

	public function get_subtotal() {
		return (string) $this->get_prop( 'subtotal' );
	}

	/**
	 * @param string|float $value Line subtotal before discounts, excluding tax.
	 */
	public function set_subtotal( $value ) {
		$this->set_prop( 'subtotal', (string) $value );
	}

	public function get_subtotal_tax() {
		return (string) $this->get_prop( 'subtotal_tax' );
	}

	/**
	 * @param string|float $value Tax on the subtotal.
	 */
	public function set_subtotal_tax( $value ) {
		$this->set_prop( 'subtotal_tax', (string) $value );
	}

	public function get_total() {
		return (string) $this->get_prop( 'total' );
	}

	/**
	 * @param string|float $value Line total after discounts, excluding tax.
	 */
	public function set_total( $value ) {
		$this->set_prop( 'total', (string) $value );
	}

	public function get_total_tax() {
		return (string) $this->get_prop( 'total_tax' );
	}

	/**
	 * @param string|float $value Tax on the total.
	 */
	public function set_total_tax( $value ) {
		$this->set_prop( 'total_tax', (string) $value );
	}

	public function get_product_id() {
		return (int) $this->get_prop( 'product_id' );
	}

	/**
	 * @param int $value Product ID.
	 */
	public function set_product_id( $value ) {
		$this->set_prop( 'product_id', (int) $value );
	}

	public function get_variation_id() {
		return (int) $this->get_prop( 'variation_id' );
	}

	/**
	 * @param int $value Variation ID.
	 */
	public function set_variation_id( $value ) {
		$this->set_prop( 'variation_id', (int) $value );
	}

	/**
	 * @param WC_Product $product Product.
	 */
	public function set_product( $product ) {
		$this->product = $product;
		$this->set_product_id( $product->get_id() );
		$this->set_name( $product->get_name() );
	}

	/**
	 * @return WC_Product|false
	 */
	public function get_product() {
		return $this->product ?? false;
	}
}
