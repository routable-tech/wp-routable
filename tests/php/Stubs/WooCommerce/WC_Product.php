<?php
/**
 * Fake of WooCommerce's WC_Product.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * A product: name, SKU, price.
 */
class WC_Product extends WC_Data {

	/**
	 * Props.
	 *
	 * @var array<string, mixed>
	 */
	protected $data = array(
		'name'  => '',
		'sku'   => '',
		'price' => '',
	);

	public function get_name() {
		return (string) $this->get_prop( 'name' );
	}

	/**
	 * @param string $name Name.
	 */
	public function set_name( $name ) {
		$this->set_prop( 'name', (string) $name );
	}

	public function get_sku() {
		return (string) $this->get_prop( 'sku' );
	}

	/**
	 * @param string $sku SKU.
	 */
	public function set_sku( $sku ) {
		$this->set_prop( 'sku', (string) $sku );
	}

	public function get_price() {
		return (string) $this->get_prop( 'price' );
	}

	/**
	 * @param string|float $price Price.
	 */
	public function set_price( $price ) {
		$this->set_prop( 'price', (string) $price );
	}
}
