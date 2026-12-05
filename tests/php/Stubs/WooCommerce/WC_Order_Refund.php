<?php
/**
 * Fake of WooCommerce's WC_Order_Refund.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * A refund: amount, reason, parent order.
 */
class WC_Order_Refund extends WC_Abstract_Order {

	/**
	 * Props.
	 *
	 * @var array<string, mixed>
	 */
	protected $data = array(
		'parent_id'        => 0,
		'status'           => 'completed',
		'currency'         => 'USD',
		'total'            => '0',
		'amount'           => '0',
		'reason'           => '',
		'refunded_by'      => 0,
		'refunded_payment' => false,
	);

	public function get_type() {
		return 'shop_order_refund';
	}

	/**
	 * @return float
	 */
	public function get_amount() {
		return (float) $this->get_prop( 'amount' );
	}

	/**
	 * @param string|float $value Amount (positive).
	 */
	public function set_amount( $value ) {
		$this->set_prop( 'amount', (string) $value );
	}

	public function get_reason() {
		return (string) $this->get_prop( 'reason' );
	}

	/**
	 * @param string $value Merchant's reason.
	 */
	public function set_reason( $value ) {
		$this->set_prop( 'reason', (string) $value );
	}

	public function get_refunded_by() {
		return (int) $this->get_prop( 'refunded_by' );
	}

	/**
	 * @param int $value User ID.
	 */
	public function set_refunded_by( $value ) {
		$this->set_prop( 'refunded_by', (int) $value );
	}

	public function get_refunded_payment() {
		return (bool) $this->get_prop( 'refunded_payment' );
	}

	/**
	 * @param bool $value The gateway refunded it.
	 */
	public function set_refunded_payment( $value ) {
		$this->set_prop( 'refunded_payment', (bool) $value );
	}
}
