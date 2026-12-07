<?php
/**
 * A payment method's own gateway, while the shop chooses methods.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Gateway;

use Routable\Woo\Plugin;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Options;
use Routable\Woo\Settings\PaymentLogos;

/**
 * One per method besides card ({@see CheckoutMethods}), ID `routable_{method}`: its own option at checkout with its
 * logo, paid on the payment page with the method as the payment's `payment_method`, always by redirect. Its settings
 * are Routable's ({@see self::get_option_key()}): it's at checkout while Routable is on and connected, the shop chooses
 * methods, and its tick is on. WooCommerce's on/off switch for it sets that tick. Orders paid with it are Routable
 * orders ({@see Plugin::is_gateway()}): refunds, webhooks and the return page treat them alike.
 *
 * Every method's gateway is always registered, so its orders can be refunded and followed whatever is shown now.
 */
final class MethodGateway extends Gateway {

	/**
	 * Sets the gateway up for one method.
	 *
	 * @param string $method A method besides card.
	 * @throws \InvalidArgumentException Not one.
	 */
	public function __construct( private readonly string $method ) {
		if ( null === CheckoutMethods::logo( $method ) ) {
			throw new \InvalidArgumentException( 'Not a method besides card: ' . $method ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer error, never shown.
		}
		$label    = CheckoutMethods::label( $method );
		$this->id = CheckoutMethods::gateway_id( $method );
		/* translators: %s: the payment method, e.g. PayPal. */
		$this->method_title = sprintf( __( 'Routable: %s', 'wp-routable' ), $label );
		/* translators: %s: the payment method, e.g. PayPal. */
		$this->method_description = sprintf( __( '%s through Routable, shown at checkout when it is ticked in Routable\'s settings.', 'wp-routable' ), $label );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );
		$this->title              = $label;
		/* translators: %s: the payment method, e.g. PayPal. */
		$this->description = sprintf( __( 'You\'ll be taken to %s to pay.', 'wp-routable' ), $label );

		$this->init_form_fields();
		$this->init_settings();
		$this->enabled = CheckoutMethods::is_chosen( $this->services()->options(), $method ) ? 'yes' : 'no';
	}

	/**
	 * Routable's settings, shared: it has none of its own.
	 *
	 * @return string
	 */
	public function get_option_key() {
		return Options::OPTION;
	}

	/**
	 * WooCommerce's switch for this gateway (`enabled`) is the method's tick in Routable's settings; anything else is
	 * never saved from here.
	 *
	 * @param string $key   Setting.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	public function update_option( $key, $value = '' ) {
		if ( 'enabled' !== $key ) {
			return false;
		}
		$on = 'yes' === $value;
		$this->services()->options()->update( array( CheckoutMethods::option( $this->method ) => $on ? 'yes' : 'no' ) );
		$this->enabled = $on && CheckoutMethods::is_chosen( $this->services()->options(), $this->method ) ? 'yes' : 'no';

		return true;
	}

	/**
	 * At checkout when ticked while choosing, Routable on and connected. Always by redirect, so no public key needed.
	 *
	 * @return bool
	 */
	public function is_available() {
		return 'yes' === $this->enabled && CheckoutMethods::at_checkout( $this->services()->options(), $this->method );
	}

	/**
	 * The method.
	 */
	public function checkout_method(): string {
		return $this->method;
	}

	/**
	 * The method's logo, which WooCommerce's classic checkout prints in its label.
	 *
	 * @return string
	 */
	public function get_icon() {
		$logo = (string) CheckoutMethods::logo( $this->method );
		$html = sprintf(
			'<img src="%s" alt="%s" width="38" height="24" class="routable-method-logo" />',
			esc_url( PaymentLogos::url( $logo ) ),
			esc_attr( $this->title )
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as WC_Payment_Gateway::get_icon().
		return (string) apply_filters( 'woocommerce_gateway_icon', $html, $this->id );
	}

	/**
	 * The classic checkout's box: what happens next.
	 */
	public function payment_fields(): void {
		echo wp_kses_post( wpautop( wptexturize( $this->description ) ) );
	}

	/**
	 * Its settings page: where they are.
	 */
	public function admin_options(): void {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . Plugin::GATEWAY_ID );
		printf(
			'<h2>%s</h2><p>%s <a href="%s">%s</a></p>',
			esc_html( $this->method_title ),
			esc_html__( 'Payment methods are set up in Routable\'s settings, under Checkout.', 'wp-routable' ),
			esc_url( $url ),
			esc_html__( 'Open Routable\'s settings', 'wp-routable' )
		);
	}

	/**
	 * Nothing is saved from its own page.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		return false;
	}
}
