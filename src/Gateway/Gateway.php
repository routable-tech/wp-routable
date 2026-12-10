<?php
/**
 * The WooCommerce payment gateway.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Gateway;

use Routable\Woo\Admin\CheckoutSettings;
use Routable\Woo\Admin\MethodsField;
use Routable\Woo\Admin\View;
use Routable\Woo\Frontend\Assets;
use Routable\Woo\Payments\PaymentException;
use Routable\Woo\Payments\PaymentProcessor;
use Routable\Woo\Plugin;
use Routable\Woo\Services;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\FormFields;
use Routable\Woo\Settings\Options;
use Routable\Woo\Settings\PaymentLogos;

/**
 * Shared: a thin delegate, changed only through the integrator. Settings and admin screens are builder 1's
 * ({@see \Routable\Woo\Admin\SettingsScreen}), payments and refunds builder 2's ({@see PaymentProcessor},
 * {@see \Routable\Woo\Payments\Refunds}), the checkout fields builder 3's ({@see \Routable\Woo\Frontend\Assets}).
 *
 * WooCommerce makes it with no arguments, so it takes the container from {@see Plugin::instance()}.
 */
class Gateway extends \WC_Payment_Gateway {

	/**
	 * Sets the gateway up and hooks its settings save.
	 */
	public function __construct() {
		$this->id                 = Plugin::GATEWAY_ID;
		$this->method_title       = __( 'Routable', 'wp-routable' );
		$this->method_description = __( 'Card payments through Routable.', 'wp-routable' );
		$this->has_fields         = true;
		$this->supports           = array( 'products', 'refunds' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = FormFields::title_or_default( (string) $this->get_option( Options::TITLE ) );
		$this->description = $this->get_option( Options::DESCRIPTION );
		$this->enabled     = $this->get_option( Options::ENABLED );

		add_action(
			'woocommerce_update_options_payment_gateways_' . $this->id,
			function (): void {
				$this->process_admin_options();
			}
		);
	}

	/**
	 * The settings fields (every tab).
	 */
	public function init_form_fields(): void {
		$this->form_fields = FormFields::fields();
	}

	/**
	 * The settings screen.
	 */
	public function admin_options(): void {
		$this->services()->settings_screen()->render( $this );
	}

	/**
	 * The logo picker's table row: WooCommerce's settings API calls it for {@see FormFields::TYPE_LOGOS} fields.
	 *
	 * @param string               $key   The setting.
	 * @param array<string, mixed> $field The field.
	 */
	public function generate_routable_logos_html( string $key, array $field ): string {
		$saved      = PaymentLogos::parse( (string) $this->get_option( $key ) );
		$categories = array();
		foreach ( PaymentLogos::categories() as $category ) {
			$choices = array();
			foreach ( $category['choices'] as $id => $label ) {
				$choices[] = array(
					'id'      => $id,
					'label'   => $label,
					'url'     => PaymentLogos::url( $id ),
					'checked' => in_array( $id, $saved, true ),
				);
			}
			$categories[] = array(
				'label'   => $category['label'],
				'choices' => $choices,
			);
		}

		return View::html(
			'logos-row',
			array(
				'name'       => CheckoutSettings::name( $key ),
				'title'      => (string) ( $field['title'] ?? '' ),
				'categories' => $categories,
			)
		);
	}

	/**
	 * The methods to show's table row: WooCommerce's settings API calls it for {@see FormFields::TYPE_METHODS} fields.
	 *
	 * @param string               $key   The setting.
	 * @param array<string, mixed> $field The field.
	 */
	public function generate_routable_methods_html( string $key, array $field ): string {
		return MethodsField::html( $this->services()->options(), $key, (string) ( $field['title'] ?? '' ) );
	}

	/**
	 * Saves the settings screen's current tab.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		return $this->services()->settings_screen()->save( $this );
	}

	/**
	 * At checkout when on, connected, and with a way to pay ({@see CheckoutMethods::at_checkout()}).
	 *
	 * @return bool
	 */
	public function is_available() {
		return parent::is_available() && CheckoutMethods::at_checkout( $this->services()->options() );
	}

	/**
	 * The checkout label; in the admin, always the shop's.
	 *
	 * @return string
	 */
	public function get_title() {
		$options = $this->services()->options();
		$only    = CheckoutMethods::only( $options );

		return null === $only || is_admin() ? parent::get_title() : CheckoutMethods::label( $options, $only );
	}

	/**
	 * The checkout label: the shop's, or the method's when it's the only one.
	 *
	 * @param Options $options The settings.
	 */
	public static function checkout_title( Options $options ): string {
		$only = CheckoutMethods::only( $options );

		return null === $only ? FormFields::title_or_default( $options->get( Options::TITLE ) ) : CheckoutMethods::label( $options, $only );
	}

	/**
	 * The logos WooCommerce's classic checkout prints in the label.
	 *
	 * @return string
	 */
	public function get_icon() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as WC_Payment_Gateway::get_icon().
		return (string) apply_filters( 'woocommerce_gateway_icon', Assets::logos_html( $this->services()->options() ), $this->id );
	}

	/**
	 * The classic checkout's fields.
	 */
	public function payment_fields(): void {
		$this->services()->assets()->payment_fields();
	}

	/**
	 * Pays an order (classic checkout and the Checkout block both end here).
	 *
	 * @param int $order_id The order.
	 * @return array{result: string, redirect?: string}
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wc_add_notice( __( 'This order could not be found. Please try again.', 'wp-routable' ), 'error' );

			return array( 'result' => 'failure' );
		}

		$method = $this->picked_method( $order );
		if ( null === $method ) {
			wc_add_notice( __( 'Please choose how to pay.', 'wp-routable' ), 'error' );

			return array( 'result' => 'failure' );
		}

		$token = '';
		if ( '' === $method || CheckoutMethods::CARD === $method ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce (or the Store API its own) before calling.
			$token = isset( $_POST[ PaymentProcessor::TOKEN_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ PaymentProcessor::TOKEN_FIELD ] ) ) : '';
		}
		if ( '' !== $method ) {
			// "PayPal" rather than the Routable option's label: on the order, its emails and the order list.
			$order->set_payment_method_title( CheckoutMethods::label( $this->services()->options(), $method ) );
		}

		try {
			return $this->services()->processor()->process( $order, $token, $method );
		} catch ( PaymentException $e ) {
			wc_add_notice( esc_html( $e->getMessage() ), 'error' );

			return array( 'result' => 'failure' );
		}
	}

	/**
	 * What an order is paid with (the payment's `payment_method`): the method the shopper picked among those shown for
	 * the order's currency, or the only one; '' when the payment page offers every way to pay; null when none was picked.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function picked_method( \WC_Order $order ): ?string {
		$options = $this->services()->options();
		if ( ! CheckoutMethods::choosing( $options ) ) {
			return '';
		}
		$offered = CheckoutMethods::offered( $options, (string) $order->get_currency() );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As the token's.
		$picked = isset( $_POST[ CheckoutMethods::FIELD ] ) && is_string( $_POST[ CheckoutMethods::FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ CheckoutMethods::FIELD ] ) ) : '';
		if ( '' === $picked && 1 === count( $offered ) ) {
			return $offered[0];
		}

		return in_array( $picked, $offered, true ) ? $picked : null;
	}

	/**
	 * Refunds through Routable.
	 *
	 * @param int        $order_id The order.
	 * @param float|null $amount   The amount; null for the rest.
	 * @param string     $reason   The merchant's reason.
	 * @return bool|\WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return new \WP_Error( 'routable_refund', __( 'This order could not be found.', 'wp-routable' ) );
		}

		return $this->services()->refunds()->refund( $order, null === $amount ? null : (float) $amount, (string) $reason );
	}

	/**
	 * The container.
	 */
	protected function services(): Services {
		return Plugin::instance()->services();
	}
}
