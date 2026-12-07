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
 * Card is the Routable gateway itself ({@see Plugin::GATEWAY_ID}): its card fields inline (Pro), else the payment page
 * with `payment_method: card`. Each other method is its own gateway, `routable_{id}`
 * ({@see \Routable\Woo\Gateway\MethodGateway}), always by redirect.
 */
final class CheckoutMethods {

	public const ONE    = 'one';
	public const CHOOSE = 'choose';

	public const CARD = 'card';

	/** Method ID => its name, in display order. Brand names aren't translated; card's label is ({@see self::label()}). */
	private const METHODS = array(
		self::CARD   => 'Card',
		'paypal'     => 'PayPal',
		'klarna'     => 'Klarna',
		'ideal'      => 'iDEAL | Wero',
		'bancontact' => 'Bancontact',
		'p24'        => 'P24',
		'trustly'    => 'Trustly',
	);

	/** The prefix of each method's tick in {@see Options}, and of a method's gateway ID after `routable`. */
	private const OPTION_PREFIX = 'method_';

	/**
	 * Every method, in display order.
	 *
	 * @return list<string>
	 */
	public static function ids(): array {
		return array_keys( self::METHODS );
	}

	/**
	 * A method's name at checkout.
	 *
	 * @param string $id The method.
	 */
	public static function label( string $id ): string {
		return self::CARD === $id ? __( 'Card', 'wp-routable' ) : ( self::METHODS[ $id ] ?? $id );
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
	 * Whether a method besides card is at checkout: chosen, with Routable on and connected. Always by redirect, so no
	 * public key is needed. Its gateway and its Checkout block alike.
	 *
	 * @param Options $options The settings.
	 * @param string  $id      A method besides card.
	 */
	public static function at_checkout( Options $options, string $id ): bool {
		return self::CARD !== $id && self::is_chosen( $options, $id ) && $options->yes( Options::ENABLED ) && $options->is_connected();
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

		return self::CARD !== $id && isset( self::METHODS[ $id ] ) ? $id : null;
	}

	/**
	 * A method's logo ID ({@see PaymentLogos::url()}); null for card, which shows the logos the merchant picked.
	 *
	 * @param string $id The method.
	 */
	public static function logo( string $id ): ?string {
		return self::CARD === $id || ! isset( self::METHODS[ $id ] ) ? null : $id;
	}
}
