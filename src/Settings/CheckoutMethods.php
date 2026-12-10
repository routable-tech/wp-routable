<?php
/**
 * The payment methods a shop shows at checkout.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

use Routable\Woo\Plugin;

/**
 * {@see Options::CHECKOUT_METHODS} is `one` (the default: a single Routable option, whose payment page offers every way
 * to pay) or `choose`: each method ticked ({@see self::option()}) is its own option at checkout, with its icon, and the
 * shopper's pick is sent as the payment's `payment_method`, so the payment page skips the choice.
 *
 * Each method is defined once, in {@see Method}: its name, logo, currencies and how long its customer has to pay.
 *
 * Card is the Routable gateway itself ({@see Plugin::GATEWAY_ID}): its card fields inline (Pro), else the payment page
 * with `payment_method: card`. Each other method is its own gateway, `routable_{id}`
 * ({@see \Routable\Woo\Gateway\MethodGateway}), always by redirect.
 */
final class CheckoutMethods {

	public const ONE    = 'one';
	public const CHOOSE = 'choose';

	public const CARD   = 'card';
	public const CRYPTO = 'crypto';

	/** The prefix of each method's tick in {@see Options}, and of a method's gateway ID after `routable`. */
	private const OPTION_PREFIX = 'method_';

	/**
	 * Every method, in display order.
	 *
	 * @return list<string>
	 */
	public static function ids(): array {
		return array_keys( Method::all() );
	}

	/**
	 * A method's name at checkout.
	 *
	 * @param string $id The method.
	 */
	public static function label( string $id ): string {
		return self::CARD === $id ? __( 'Card', 'wp-routable' ) : ( Method::find( $id )->name ?? $id );
	}

	/**
	 * What a method besides card tells the customer at checkout: they go to it, or, paid later, they get its details.
	 *
	 * @param string $id The method.
	 */
	public static function description( string $id ): string {
		if ( self::CRYPTO === $id ) {
			return __( 'You\'ll be taken to the payment page to pay with crypto.', 'wp-routable' );
		}
		$label = self::label( $id );
		if ( Method::find( $id )?->pays_later() ) {
			/* translators: %s: the payment method, e.g. Multibanco. */
			return sprintf( __( 'You\'ll get the details to pay with %s after placing your order.', 'wp-routable' ), $label );
		}

		/* translators: %s: the payment method, e.g. PayPal. */
		return sprintf( __( 'You\'ll be taken to %s to pay.', 'wp-routable' ), $label );
	}

	/**
	 * The {@see Options} key of a method's tick.
	 *
	 * @param string $id The method.
	 */
	public static function option( string $id ): string {
		return self::OPTION_PREFIX . $id;
	}

	/**
	 * Whether the shop shows each chosen method on its own.
	 *
	 * @param Options $options The settings.
	 */
	public static function choosing( Options $options ): bool {
		return self::CHOOSE === $options->get( Options::CHECKOUT_METHODS );
	}

	/**
	 * The methods shown at checkout, in display order: the ticked ones, while choosing; none otherwise.
	 *
	 * @param Options $options The settings.
	 * @return list<string>
	 */
	public static function chosen( Options $options ): array {
		if ( ! self::choosing( $options ) ) {
			return array();
		}

		return array_values( array_filter( self::ids(), static fn ( string $id ): bool => $options->yes( self::option( $id ) ) ) );
	}

	/**
	 * Whether a method is shown at checkout on its own.
	 *
	 * @param Options $options The settings.
	 * @param string  $id      The method.
	 */
	public static function is_chosen( Options $options, string $id ): bool {
		return in_array( $id, self::chosen( $options ), true );
	}

	/**
	 * Whether a method besides card is at checkout: chosen, with Routable on and connected, and paid in the checkout's
	 * currency ({@see Method::accepts()}). Always by redirect, so no public key is needed. Its gateway and its Checkout
	 * block alike.
	 *
	 * @param Options $options  The settings.
	 * @param string  $id       A method besides card.
	 * @param string  $currency The checkout's currency ({@see self::currency()}).
	 */
	public static function at_checkout( Options $options, string $id, string $currency ): bool {
		$method = Method::find( $id );

		return self::CARD !== $id && null !== $method && $method->accepts( $currency ) && self::is_chosen( $options, $id )
			&& $options->yes( Options::ENABLED ) && $options->is_connected();
	}

	/**
	 * The checkout's currency: the order's on its pay page (`order-pay`), as WooCommerce's own gateways read its total
	 * there, else the shop's (`get_woocommerce_currency()`, which currency switchers filter). Upper case.
	 */
	public static function currency(): string {
		$order_id = absint( get_query_var( 'order-pay' ) );
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : null;
		$currency = $order instanceof \WC_Order ? $order->get_currency() : get_woocommerce_currency();

		return strtoupper( (string) $currency );
	}

	/**
	 * A method's gateway ID: card's is the Routable gateway.
	 *
	 * @param string $id The method.
	 */
	public static function gateway_id( string $id ): string {
		return self::CARD === $id ? Plugin::GATEWAY_ID : Plugin::GATEWAY_ID . '_' . $id;
	}

	/**
	 * The method besides card a gateway ID is for; null for any other, card's included.
	 *
	 * @param string $gateway_id A gateway ID.
	 */
	public static function of_gateway( string $gateway_id ): ?string {
		$prefix = Plugin::GATEWAY_ID . '_';
		if ( ! str_starts_with( $gateway_id, $prefix ) ) {
			return null;
		}
		$id = substr( $gateway_id, strlen( $prefix ) );

		return self::CARD !== $id && null !== Method::find( $id ) ? $id : null;
	}

	/**
	 * A method's logo ID ({@see PaymentLogos::url()}); null for card, which shows the logos the merchant picked.
	 *
	 * @param string $id The method.
	 */
	public static function logo( string $id ): ?string {
		return self::CARD === $id || null === Method::find( $id ) ? null : $id;
	}
}
