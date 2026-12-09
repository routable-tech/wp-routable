<?php
/**
 * Fake of WooCommerce's WC_Abstract_Order: status, currency, totals and items in memory.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * Shared by orders and refunds.
 */
class WC_Abstract_Order extends WC_Data {

	/**
	 * Last item ID handed out (unique across the test run).
	 *
	 * @var int
	 */
	private static $last_item_id = 0;

	/**
	 * Props. Money props are decimal strings, as WooCommerce stores them.
	 *
	 * @var array<string, mixed>
	 */
	protected $data = array(
		'parent_id'          => 0,
		'status'             => 'pending',
		'currency'           => 'USD',
		'prices_include_tax' => false,
		'discount_total'     => '0',
		'discount_tax'       => '0',
		'shipping_total'     => '0',
		'shipping_tax'       => '0',
		'cart_tax'           => '0',
		'total'              => '0',
		'total_tax'          => '0',
	);

	/**
	 * Item ID => item.
	 *
	 * @var array<int, WC_Order_Item>
	 */
	protected $items = array();

	public function get_type() {
		return 'shop_order';
	}

	public function get_parent_id() {
		return (int) $this->get_prop( 'parent_id' );
	}

	/**
	 * @param int $value Parent order ID.
	 */
	public function set_parent_id( $value ) {
		$this->set_prop( 'parent_id', (int) $value );
	}

	public function get_status() {
		return (string) $this->get_prop( 'status' );
	}

	/**
	 * @param string $new_status Status, with or without `wc-`.
	 * @return array{from: string, to: string}
	 */
	public function set_status( $new_status ) {
		$old = $this->get_status();
		$new = str_starts_with( $new_status, 'wc-' ) ? substr( $new_status, 3 ) : $new_status;
		$this->set_prop( 'status', $new );

		return array(
			'from' => $old,
			'to'   => $new,
		);
	}

	/**
	 * @param string|list<string> $status One status or several.
	 */
	public function has_status( $status ) {
		return is_array( $status ) ? in_array( $this->get_status(), $status, true ) : $this->get_status() === $status;
	}

	/**
	 * When the order was made (WooCommerce's WC_DateTime extends DateTime); null when not set.
	 *
	 * @return \DateTimeInterface|null
	 */
	public function get_date_created() {
		$date = $this->get_prop( 'date_created' );

		return $date instanceof \DateTimeInterface ? $date : null;
	}

	/**
	 * @param \DateTimeInterface|null $date When it was made.
	 */
	public function set_date_created( $date ) {
		$this->set_prop( 'date_created', $date );
	}

	public function get_currency() {
		return (string) $this->get_prop( 'currency' );
	}

	/**
	 * @param string $value ISO 4217 code.
	 */
	public function set_currency( $value ) {
		$this->set_prop( 'currency', strtoupper( (string) $value ) );
	}

	public function get_prices_include_tax() {
		return (bool) $this->get_prop( 'prices_include_tax' );
	}

	/**
	 * @param bool $value Prices entered with tax.
	 */
	public function set_prices_include_tax( $value ) {
		$this->set_prop( 'prices_include_tax', (bool) $value );
	}

	/**
	 * @return float
	 */
	public function get_total() {
		return (float) $this->get_prop( 'total' );
	}

	/**
	 * @param string|float $value Total.
	 */
	public function set_total( $value ) {
		$this->set_prop( 'total', (string) $value );
	}

	public function get_discount_total() {
		return (string) $this->get_prop( 'discount_total' );
	}

	/**
	 * @param string|float $value Discount excluding tax.
	 */
	public function set_discount_total( $value ) {
		$this->set_prop( 'discount_total', (string) $value );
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

	public function get_shipping_total() {
		return (string) $this->get_prop( 'shipping_total' );
	}

	/**
	 * @param string|float $value Shipping excluding tax.
	 */
	public function set_shipping_total( $value ) {
		$this->set_prop( 'shipping_total', (string) $value );
	}

	public function get_shipping_tax() {
		return (string) $this->get_prop( 'shipping_tax' );
	}

	/**
	 * @param string|float $value Tax on shipping.
	 */
	public function set_shipping_tax( $value ) {
		$this->set_prop( 'shipping_tax', (string) $value );
	}

	/**
	 * @return float
	 */
	public function get_cart_tax() {
		return (float) $this->get_prop( 'cart_tax' );
	}

	/**
	 * @param string|float $value Tax on the lines and fees.
	 */
	public function set_cart_tax( $value ) {
		$this->set_prop( 'cart_tax', (string) $value );
	}

	/**
	 * @return float
	 */
	public function get_total_tax() {
		return (float) $this->get_prop( 'total_tax' );
	}

	/**
	 * @param string|float $value All tax.
	 */
	public function set_total_tax( $value ) {
		$this->set_prop( 'total_tax', (string) $value );
	}

	/**
	 * Sum of the product lines' subtotals.
	 *
	 * @return float
	 */
	public function get_subtotal() {
		$subtotal = 0.0;
		foreach ( $this->get_items() as $item ) {
			$subtotal += (float) $item->get_subtotal();
		}

		return $subtotal;
	}

	/**
	 * Adds an item, giving it an ID and this order's ID.
	 *
	 * @param WC_Order_Item $item Item.
	 */
	public function add_item( $item ) {
		if ( 0 === $item->get_id() ) {
			$item->set_id( ++self::$last_item_id );
		}
		$item->set_order_id( $this->get_id() );
		$this->items[ $item->get_id() ] = $item;
	}

	/**
	 * @param string|list<string> $types Item types.
	 * @return array<int, WC_Order_Item>
	 */
	public function get_items( $types = 'line_item' ) {
		$types = (array) $types;

		return array_filter( $this->items, fn ( WC_Order_Item $item ) => in_array( $item->get_type(), $types, true ) );
	}

	/**
	 * @return array<int, WC_Order_Item_Fee>
	 */
	public function get_fees() {
		return $this->get_items( 'fee' );
	}

	/**
	 * @return array<int, WC_Order_Item_Shipping>
	 */
	public function get_shipping_methods() {
		return $this->get_items( 'shipping' );
	}

	/**
	 * @return array<int, WC_Order_Item_Coupon>
	 */
	public function get_coupons() {
		return $this->get_items( 'coupon' );
	}
}
