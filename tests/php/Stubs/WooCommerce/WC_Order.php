<?php
/**
 * Fake of WooCommerce's WC_Order (HPOS-safe API only: no post meta, no direct DB).
 *
 * Test helpers: get_save_count(), get_added_notes(), get_payment_complete_count(), add_refund().
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * An order in memory.
 *
 * @method string get_billing_first_name()
 * @method string get_billing_last_name()
 * @method string get_billing_email()
 * @method string get_billing_country()
 */
class WC_Order extends WC_Abstract_Order {

	/** Base URL of the fake shop. */
	public const SHOP_URL = 'https://shop.example';

	/** Address fields reachable as get_/set_billing_* and get_/set_shipping_*. */
	private const ADDRESS_FIELDS = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );

	/**
	 * Order-only props.
	 *
	 * @var array<string, mixed>
	 */
	private $order_data = array(
		'order_key'            => '',
		'customer_id'          => 0,
		'payment_method'       => '',
		'payment_method_title' => '',
		'transaction_id'       => '',
		'customer_ip_address'  => '',
		'customer_user_agent'  => '',
		'customer_note'        => '',
		'billing'              => array(),
		'shipping'             => array(),
	);

	/**
	 * Notes added.
	 *
	 * @var list<array{note: string, customer: bool}>
	 */
	private $notes = array();

	/**
	 * Refunds.
	 *
	 * @var list<WC_Order_Refund>
	 */
	private $refunds = array();

	/**
	 * Times payment_complete() ran.
	 *
	 * @var int
	 */
	private $payment_complete_count = 0;

	/**
	 * get_/set_billing_* and get_/set_shipping_*.
	 *
	 * @param string       $name      Method.
	 * @param array<mixed> $arguments Arguments.
	 * @return mixed
	 * @throws BadMethodCallException For any other method.
	 */
	public function __call( $name, $arguments ) {
		if ( 1 === preg_match( '/^(get|set)_(billing|shipping)_(.+)$/', $name, $match ) && in_array( $match[3], self::ADDRESS_FIELDS, true ) ) {
			list( , $verb, $group, $field ) = $match;
			if ( 'set' === $verb ) {
				$this->order_data[ $group ][ $field ] = (string) ( $arguments[0] ?? '' );
				return null;
			}

			return $this->order_data[ $group ][ $field ] ?? '';
		}
		throw new BadMethodCallException( 'WC_Order fake has no method ' . $name . '().' );
	}

	/**
	 * @param string $key Order-only prop.
	 * @return mixed
	 */
	private function order_prop( $key ) {
		return $this->order_data[ $key ];
	}

	public function get_order_number() {
		return (string) $this->get_id();
	}

	public function get_order_key() {
		return (string) $this->order_prop( 'order_key' );
	}

	/**
	 * @param string $value Order key.
	 */
	public function set_order_key( $value ) {
		$this->order_data['order_key'] = (string) $value;
	}

	/**
	 * @param string $key Key to check.
	 */
	public function key_is_valid( $key ) {
		return '' !== $this->get_order_key() && hash_equals( $this->get_order_key(), (string) $key );
	}

	public function get_customer_id() {
		return (int) $this->order_prop( 'customer_id' );
	}

	/**
	 * @param int $value User ID.
	 */
	public function set_customer_id( $value ) {
		$this->order_data['customer_id'] = (int) $value;
	}

	public function get_user_id() {
		return $this->get_customer_id();
	}

	public function get_payment_method() {
		return (string) $this->order_prop( 'payment_method' );
	}

	/**
	 * @param string $value Gateway ID.
	 */
	public function set_payment_method( $value ) {
		$this->order_data['payment_method'] = (string) $value;
	}

	public function get_payment_method_title() {
		return (string) $this->order_prop( 'payment_method_title' );
	}

	/**
	 * @param string $value Title.
	 */
	public function set_payment_method_title( $value ) {
		$this->order_data['payment_method_title'] = (string) $value;
	}

	public function get_transaction_id() {
		return (string) $this->order_prop( 'transaction_id' );
	}

	/**
	 * @param string $value Transaction ID.
	 */
	public function set_transaction_id( $value ) {
		$this->order_data['transaction_id'] = (string) $value;
	}

	public function get_customer_ip_address() {
		return (string) $this->order_prop( 'customer_ip_address' );
	}

	/**
	 * @param string $value IP.
	 */
	public function set_customer_ip_address( $value ) {
		$this->order_data['customer_ip_address'] = (string) $value;
	}

	public function get_customer_user_agent() {
		return (string) $this->order_prop( 'customer_user_agent' );
	}

	/**
	 * @param string $value User agent.
	 */
	public function set_customer_user_agent( $value ) {
		$this->order_data['customer_user_agent'] = (string) $value;
	}

	public function get_customer_note() {
		return (string) $this->order_prop( 'customer_note' );
	}

	/**
	 * @param string $value Note.
	 */
	public function set_customer_note( $value ) {
		$this->order_data['customer_note'] = (string) $value;
	}

	/**
	 * Pending or failed with something to pay (WooCommerce's default rule).
	 */
	public function needs_payment() {
		return $this->has_status( array( 'pending', 'failed' ) ) && $this->get_total() > 0;
	}

	public function is_paid() {
		return $this->has_status( array( 'processing', 'completed' ) );
	}

	/**
	 * Marks the order paid: transaction ID, `processing`, one save.
	 *
	 * @param string $transaction_id Transaction ID.
	 */
	public function payment_complete( $transaction_id = '' ) {
		if ( '' !== $transaction_id ) {
			$this->set_transaction_id( $transaction_id );
		}
		$this->set_status( 'processing' );
		++$this->payment_complete_count;
		$this->save();

		return true;
	}

	/**
	 * Test helper: how many times payment_complete() ran.
	 */
	public function get_payment_complete_count(): int {
		return $this->payment_complete_count;
	}

	/**
	 * Sets the status, adds the note (when given) and saves.
	 *
	 * @param string $new_status    Status.
	 * @param string $note          Note.
	 * @param bool   $manual_update Unused.
	 */
	public function update_status( $new_status, $note = '', $manual_update = false ) {
		$this->set_status( $new_status );
		if ( '' !== $note ) {
			$this->add_order_note( $note );
		}
		$this->save();

		return true;
	}

	/**
	 * @param string   $note             Note.
	 * @param int|bool $is_customer_note Sent to the customer.
	 * @param bool     $added_by_user    Unused.
	 * @return int The note's ID.
	 */
	public function add_order_note( $note, $is_customer_note = 0, $added_by_user = false ) {
		$this->notes[] = array(
			'note'     => (string) $note,
			'customer' => (bool) $is_customer_note,
		);

		return count( $this->notes );
	}

	/**
	 * Test helper: the notes added, in order.
	 *
	 * @return list<array{note: string, customer: bool}>
	 */
	public function get_added_notes(): array {
		return $this->notes;
	}

	/**
	 * Test helper: attaches a refund.
	 *
	 * @param WC_Order_Refund $refund Refund.
	 */
	public function add_refund( WC_Order_Refund $refund ): void {
		$refund->set_parent_id( $this->get_id() );
		$this->refunds[] = $refund;
	}

	/**
	 * @return list<WC_Order_Refund>
	 */
	public function get_refunds() {
		return $this->refunds;
	}

	/**
	 * @return float
	 */
	public function get_total_refunded() {
		return (float) array_sum( array_map( fn ( WC_Order_Refund $refund ) => $refund->get_amount(), $this->refunds ) );
	}

	/**
	 * @return float
	 */
	public function get_remaining_refund_amount() {
		return round( $this->get_total() - $this->get_total_refunded(), 6 );
	}

	public function get_checkout_order_received_url() {
		return self::SHOP_URL . '/checkout/order-received/' . $this->get_id() . '/?key=' . rawurlencode( $this->get_order_key() );
	}

	/**
	 * @param bool $on_checkout Unused.
	 */
	public function get_checkout_payment_url( $on_checkout = false ) {
		return self::SHOP_URL . '/checkout/order-pay/' . $this->get_id() . '/?pay_for_order=true&key=' . rawurlencode( $this->get_order_key() );
	}

	public function get_cancel_order_url() {
		return self::SHOP_URL . '/cart/?cancel_order=true&order=' . rawurlencode( $this->get_order_key() ) . '&order_id=' . $this->get_id();
	}

	public function get_view_order_url() {
		return self::SHOP_URL . '/my-account/view-order/' . $this->get_id() . '/';
	}

	public function get_edit_order_url() {
		return self::SHOP_URL . '/wp-admin/admin.php?page=wc-orders&action=edit&id=' . $this->get_id();
	}
}
