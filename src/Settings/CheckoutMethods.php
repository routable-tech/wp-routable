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
 * {@see Options::CHECKOUT_METHODS} is `one` (the default: the payment page offers every way to pay) or `choose`: the
 * Routable option lists the shop's methods ({@see MethodList}), and the one the shopper picks ({@see self::FIELD}) is
 * the payment's `payment_method`, so the payment page skips the choice. With one method there's nothing to pick; with
 * none saved it's `one`.
 *
 * Card is last: its fields on the checkout (inline), else the payment page. Every other method goes to the payment
 * page, which starts it at once. Each method is defined once, in {@see Method}.
 *
 * Before 0.1.5 each method besides card was its own gateway, `routable_{id}`: their orders are still Routable's
 * ({@see self::of_gateway()}).
 */
final class CheckoutMethods {

	public const ONE    = 'one';
	public const CHOOSE = 'choose';

	public const CARD   = 'card';
	public const CRYPTO = 'crypto';

	/** The checkout's field with the shopper's pick. */
	public const FIELD = 'routable_method';

	/**
	 * Every method, in display order.
	 *
	 * @return list<string>
	 */
	public static function ids(): array {
		return array_keys( Method::all() );
	}

	/**
	 * A method's own name.
	 *
	 * @param string $id The method.
	 */
	public static function default_label( string $id ): string {
		return self::CARD === $id ? __( 'Card', 'wp-routable' ) : ( Method::find( $id )->name ?? $id );
	}

	/**
	 * A method's own icon.
	 *
	 * @param string $id The method.
	 */
	public static function default_icon( string $id ): string {
		return PaymentLogos::url( $id );
	}

	/**
	 * A method's name at checkout: the shop's, else its own.
	 *
	 * @param Options $options The settings.
	 * @param string  $id      The method.
	 */
	public static function label( Options $options, string $id ): string {
		$label = self::find( $options, $id )->label ?? '';

		return '' !== $label ? $label : self::default_label( $id );
	}

	/**
	 * A method's icon at checkout: the shop's while it's in the media library, else its own.
	 *
	 * @param Options $options The settings.
	 * @param string  $id      The method.
	 */
	public static function icon( Options $options, string $id ): string {
		$icon = self::find( $options, $id )->icon ?? 0;

		return self::icon_url( $id, $icon );
	}

	/**
	 * An icon's URL.
	 *
	 * @param string $id   The method.
	 * @param int    $icon The shop's icon; 0 for none.
	 */
	public static function icon_url( string $id, int $icon ): string {
		$url = $icon > 0 ? wp_get_attachment_image_url( $icon, 'medium' ) : false;

		return is_string( $url ) && '' !== $url ? $url : self::default_icon( $id );
	}

	/**
	 * What a method tells the customer at checkout: they go to it, or, paid later, they get its details.
	 *
	 * @param Options $options The settings.
	 * @param string  $id      The method.
	 */
	public static function description( Options $options, string $id ): string {
		if ( self::CARD === $id ) {
			return 'inline' === $options->integration() ? '' : __( 'You\'ll be taken to the payment page to pay by card.', 'wp-routable' );
		}
		if ( self::CRYPTO === $id ) {
			return __( 'You\'ll be taken to the payment page to pay with crypto.', 'wp-routable' );
		}
		$label = self::label( $options, $id );
		if ( Method::find( $id )?->pays_later() ) {
			/* translators: %s: the payment method, e.g. Multibanco. */
			return sprintf( __( 'You\'ll get the details to pay with %s after placing your order.', 'wp-routable' ), $label );
		}

		/* translators: %s: the payment method, e.g. PayPal. */
		return sprintf( __( 'You\'ll be taken to %s to pay.', 'wp-routable' ), $label );
	}

	/**
	 * The shop's methods, in its order with card last, whatever is shown now.
	 *
	 * @param Options $options The settings.
	 * @return list<ChosenMethod>
	 */
	public static function configured( Options $options ): array {
		$saved = $options->get( Options::METHOD_LIST );

		return '' === $saved ? MethodList::from_ticks( $options ) : MethodList::parse( $saved );
	}

	/**
	 * Whether the shop shows methods at checkout: it chose to, and picked at least one.
	 *
	 * @param Options $options The settings.
	 */
	public static function choosing( Options $options ): bool {
		return self::CHOOSE === $options->get( Options::CHECKOUT_METHODS ) && array() !== self::configured( $options );
	}

	/**
	 * The methods a checkout shows, in order: the shop's, paid in its currency ({@see Method::accepts()}). Card inline
	 * needs the public key.
	 *
	 * @param Options     $options  The settings.
	 * @param string|null $currency The checkout's currency; null to read it ({@see self::currency()}).
	 * @return list<string>
	 */
	public static function offered( Options $options, ?string $currency = null ): array {
		if ( ! self::choosing( $options ) ) {
			return array();
		}
		$currency ??= self::currency();
		$card       = 'inline' !== $options->integration() || '' !== $options->public_key();

		return array_values(
			array_filter(
				array_map( static fn ( ChosenMethod $m ): string => $m->id, self::configured( $options ) ),
				static fn ( string $id ): bool => self::CARD === $id ? $card : (bool) Method::find( $id )?->accepts( $currency )
			)
		);
	}

	/**
	 * The method picked already when the shopper arrives: card, else the first.
	 *
	 * @param string[] $offered The methods shown ({@see self::offered()}).
	 * @phpstan-param list<string> $offered
	 */
	public static function preselected( array $offered ): string {
		return in_array( self::CARD, $offered, true ) ? self::CARD : ( $offered[0] ?? '' );
	}

	/**
	 * The methods a checkout shows, with what it shows of each.
	 *
	 * @param Options     $options  The settings.
	 * @param string|null $currency The checkout's currency; null to read it ({@see self::currency()}).
	 * @return list<array{id: string, label: string, icon: string, description: string}>
	 */
	public static function to_show( Options $options, ?string $currency = null ): array {
		return array_map(
			static fn ( string $id ): array => array(
				'id'          => $id,
				'label'       => self::label( $options, $id ),
				'icon'        => self::icon( $options, $id ),
				'description' => self::description( $options, $id ),
			),
			self::offered( $options, $currency )
		);
	}

	/**
	 * The one method besides card this checkout shows, when it's the only one: the whole Routable option is that
	 * method. Null otherwise.
	 *
	 * @param Options     $options  The settings.
	 * @param string|null $currency The checkout's currency; null to read it ({@see self::currency()}).
	 */
	public static function only( Options $options, ?string $currency = null ): ?string {
		$offered = self::offered( $options, $currency );

		return 1 === count( $offered ) && self::CARD !== $offered[0] ? $offered[0] : null;
	}

	/**
	 * Whether the Routable option is at checkout: on, connected, and with a way to pay.
	 *
	 * @param Options     $options  The settings.
	 * @param string|null $currency The checkout's currency; null to read it ({@see self::currency()}).
	 */
	public static function at_checkout( Options $options, ?string $currency = null ): bool {
		if ( ! $options->yes( Options::ENABLED ) || ! $options->is_connected() ) {
			return false;
		}
		if ( self::choosing( $options ) ) {
			return array() !== self::offered( $options, $currency );
		}

		return 'redirect' === $options->integration() || '' !== $options->public_key();
	}

	/**
	 * Whether the checkout has the card fields: inline, with card one of the ways to pay.
	 *
	 * @param Options     $options  The settings.
	 * @param string|null $currency The checkout's currency; null to read it ({@see self::currency()}).
	 */
	public static function has_card_fields( Options $options, ?string $currency = null ): bool {
		return 'inline' === $options->integration() && '' !== $options->public_key()
			&& ( ! self::choosing( $options ) || in_array( self::CARD, self::offered( $options, $currency ), true ) );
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
	 * The method an order's gateway was, before 0.1.5 ({@see self}); null for any other gateway, Routable's included.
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
	 * One of the shop's methods; null for none.
	 *
	 * @param Options $options The settings.
	 * @param string  $id      The method.
	 */
	private static function find( Options $options, string $id ): ?ChosenMethod {
		foreach ( self::configured( $options ) as $method ) {
			if ( $method->id === $id ) {
				return $method;
			}
		}

		return null;
	}
}
