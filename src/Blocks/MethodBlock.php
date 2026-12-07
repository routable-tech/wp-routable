<?php
/**
 * The Checkout block's payment method for a method besides card.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Blocks;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Routable\Woo\Frontend\Assets;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Options;
use Routable\Woo\Settings\PaymentLogos;

/**
 * Named as its gateway (`routable_{method}`, {@see \Routable\Woo\Gateway\MethodGateway}), active when that gateway is at
 * checkout ({@see CheckoutMethods::at_checkout()}). Its script is {@see Assets::BLOCKS}, which registers it from its
 * data, `getSetting( 'routable_{method}_data' )`: `title`, `description`, `logo` (the logo's URL) and `supports`. No
 * fields: Place order goes to the payment page, which starts the method at once.
 */
final class MethodBlock extends AbstractPaymentMethodType {

	/** The gateway's features ({@see \Routable\Woo\Gateway\MethodGateway::$supports}). */
	private const FEATURES = array( 'products', 'refunds' );

	/**
	 * Builds it for one method.
	 *
	 * @param string  $method  A method besides card.
	 * @param Options $options The settings.
	 * @param Assets  $assets  Scripts.
	 * @throws \InvalidArgumentException Not one.
	 */
	public function __construct(
		private readonly string $method,
		private readonly Options $options,
		private readonly Assets $assets,
	) {
		if ( null === CheckoutMethods::logo( $method ) ) {
			throw new \InvalidArgumentException( 'Not a method besides card: ' . $method ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer error, never shown.
		}
		$this->name = CheckoutMethods::gateway_id( $method );
	}

	/**
	 * Nothing to load: its data is built from the settings it was given.
	 */
	public function initialize(): void {
		$this->settings = array();
	}

	/**
	 * Whether its gateway is at checkout.
	 */
	public function is_active(): bool {
		return CheckoutMethods::at_checkout( $this->options, $this->method );
	}

	/**
	 * The block's script handles, registered here.
	 *
	 * @return list<string>
	 */
	public function get_payment_method_script_handles(): array {
		$this->assets->register_scripts();

		return array( Assets::BLOCKS );
	}

	/**
	 * The gateway's features.
	 *
	 * @return list<string>
	 */
	public function get_supported_features(): array {
		return self::FEATURES;
	}

	/**
	 * The data the block's script reads: no settings, no secrets.
	 *
	 * @return array<string, mixed>
	 */
	public function get_payment_method_data(): array {
		$label = CheckoutMethods::label( $this->method );

		return array(
			'title'       => $label,
			/* translators: %s: the payment method, e.g. PayPal. */
			'description' => sprintf( __( 'You\'ll be taken to %s to pay.', 'wp-routable' ), $label ),
			'logo'        => PaymentLogos::url( (string) CheckoutMethods::logo( $this->method ) ),
			'supports'    => $this->get_supported_features(),
		);
	}
}
