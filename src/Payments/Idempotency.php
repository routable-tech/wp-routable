<?php
/**
 * Idempotency keys for payments.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

/**
 * Owner: builder 2.
 *
 * Keys always carry the site's install ID, so two shops on one Routable account never share one.
 * - Inline: `woo-{install_id}-{order_id}-{otok_…}`. A new token is a new request (the API puts its card on the
 *   order's declined payment when it can); a double submit of the same token replays the first answer. Sent again with another customer because the API refused the first:
 *   `woo-{install_id}-{order_id}-{otok_…}-c{retry}` (a refusal is kept under its key).
 * - Redirect: `woo-{install_id}-{order_id}-r{attempt}`. One payment per order: the same key while the total and
 *   currency are unchanged (replays return the same checkout URL); a change bumps the attempt and the old payment
 *   is cancelled.
 */
final class Idempotency {

	public const PREFIX = 'woo';

	/**
	 * Not instantiable.
	 */
	private function __construct() {}

	/**
	 * The inline key.
	 *
	 * @param string $install_id This site's install ID.
	 * @param int    $order_id   `$order->get_id()`.
	 * @param string $token      The `otok_…` token.
	 * @param int    $retry      0, or how many times its customer was refused.
	 * @throws \LogicException No install ID.
	 */
	public static function inline_key( string $install_id, int $order_id, string $token, int $retry = 0 ): string {
		return self::key( $install_id, $order_id, 0 === $retry ? $token : $token . '-c' . $retry );
	}

	/**
	 * The redirect key.
	 *
	 * @param string $install_id This site's install ID.
	 * @param int    $order_id   `$order->get_id()`.
	 * @param int    $attempt    1, 2, ...
	 * @throws \LogicException No install ID, or an attempt below 1.
	 */
	public static function redirect_key( string $install_id, int $order_id, int $attempt ): string {
		if ( $attempt < 1 ) {
			throw new \LogicException( 'Attempts start at 1.' );
		}

		return self::key( $install_id, $order_id, 'r' . $attempt );
	}

	/**
	 * `amount:currency` in minor units, compared with {@see OrderMeta::PAYMENT_FINGERPRINT}.
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function fingerprint( \WC_Order $order ): string {
		$currency = strtoupper( $order->get_currency() );

		return Money::to_minor( $order->get_total(), $currency ) . ':' . $currency;
	}

	/**
	 * `woo-{install_id}-{order_id}-{suffix}`.
	 *
	 * @param string $install_id This site's install ID.
	 * @param int    $order_id   The order.
	 * @param string $suffix     What tells payments of one order apart.
	 * @throws \LogicException No install ID.
	 */
	private static function key( string $install_id, int $order_id, string $suffix ): string {
		if ( '' === $install_id ) {
			throw new \LogicException( 'The install ID is missing.' );
		}

		return self::PREFIX . '-' . $install_id . '-' . $order_id . '-' . $suffix;
	}
}
