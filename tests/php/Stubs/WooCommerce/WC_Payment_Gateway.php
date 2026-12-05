<?php
/**
 * Fake of WooCommerce's WC_Payment_Gateway.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * A payment gateway: the properties and defaults WooCommerce gives it.
 */
abstract class WC_Payment_Gateway extends WC_Settings_API {

	/**
	 * Place order button text.
	 *
	 * @var string|null
	 */
	public $order_button_text;

	/**
	 * Checkout title.
	 *
	 * @var string
	 */
	public $title = '';

	/**
	 * Checkout description.
	 *
	 * @var string
	 */
	public $description = '';

	/**
	 * Chosen at checkout.
	 *
	 * @var bool|null
	 */
	public $chosen;

	/**
	 * Admin title.
	 *
	 * @var string
	 */
	public $method_title = '';

	/**
	 * Admin description.
	 *
	 * @var string
	 */
	public $method_description = '';

	/**
	 * Shows fields at checkout.
	 *
	 * @var bool
	 */
	public $has_fields = false;

	/**
	 * Country restriction.
	 *
	 * @var list<string>
	 */
	public $countries = array();

	/**
	 * Availability mode.
	 *
	 * @var string
	 */
	public $availability = '';

	/**
	 * Icon URL.
	 *
	 * @var string
	 */
	public $icon = '';

	/**
	 * Supported features.
	 *
	 * @var list<string>
	 */
	public $supports = array( 'products' );

	/**
	 * Maximum order total (0 = none).
	 *
	 * @var int|float
	 */
	public $max_amount = 0;

	/**
	 * Transaction link pattern (`%s` = transaction ID).
	 *
	 * @var string
	 */
	public $view_transaction_url = '';

	/**
	 * New payment method label.
	 *
	 * @var string
	 */
	public $new_method_label = '';

	public function get_title() {
		return apply_filters( 'woocommerce_gateway_title', $this->title, $this->id );
	}

	public function get_description() {
		return apply_filters( 'woocommerce_gateway_description', $this->description, $this->id );
	}

	public function get_method_title() {
		return $this->method_title;
	}

	public function get_method_description() {
		return $this->method_description;
	}

	public function get_icon() {
		return '';
	}

	public function has_fields() {
		return (bool) $this->has_fields;
	}

	public function is_available() {
		return 'yes' === $this->enabled;
	}

	/**
	 * @param string $feature Feature.
	 */
	public function supports( $feature ) {
		return (bool) apply_filters( 'woocommerce_payment_gateway_supports', in_array( $feature, $this->supports, true ), $feature, $this );
	}

	/**
	 * @param WC_Order|null $order Order.
	 */
	public function get_return_url( $order = null ) {
		return $order ? $order->get_checkout_order_received_url() : WC_Order::SHOP_URL . '/checkout/order-received/';
	}

	/**
	 * @param WC_Order|null $order Order.
	 */
	public function can_refund_order( $order ) {
		return $order instanceof WC_Order && $this->supports( 'refunds' );
	}

	/**
	 * @param WC_Order $order Order.
	 */
	public function get_transaction_url( $order ) {
		$id = $order->get_transaction_id();

		return '' !== $this->view_transaction_url && '' !== $id ? sprintf( $this->view_transaction_url, $id ) : '';
	}

	public function payment_fields() {
		echo $this->get_description(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public function validate_fields() {
		return true;
	}

	/**
	 * @param int $order_id Order ID.
	 * @return array<string, string>
	 */
	public function process_payment( $order_id ) {
		return array();
	}

	/**
	 * @param int        $order_id Order ID.
	 * @param float|null $amount   Amount.
	 * @param string     $reason   Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		return false;
	}
}
