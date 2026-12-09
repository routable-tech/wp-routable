<?php
/**
 * A voucher the customer pays later, read from their payment and kept on the order.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

use Routable\Woo\Settings\Method;
use Routable\Woo\Vendor\Routable\Resource\Payment;

/**
 * While a payment's `next_action` is `voucher` (Multibanco on Stripe), the customer pays later, at a cash machine or in
 * their bank's app, with these details. Kept on the order ({@see OrderMeta::VOUCHER}) as JSON, and checked again
 * whenever it's read: a field that isn't what a voucher can hold makes it none, so nothing wrong is ever shown. The link
 * is kept only when it's our own go link (`https://{host}/go/{code}`): the gateway's own page never reaches the shopper
 * from here. None of it is secret: it only lets someone pay the merchant.
 */
final class Voucher {

	private const REFERENCE = '/^[A-Za-z0-9][A-Za-z0-9 -]{0,63}$/';
	private const ENTITY    = '/^[0-9]{1,16}$/';
	private const CURRENCY  = '/^[A-Z]{3}$/';
	private const GO_PATH   = '#^/go/[A-Za-z0-9_-]{32,128}$#';

	/**
	 * Builds one from checked fields.
	 *
	 * @param string             $method     The method (a {@see Method} ID).
	 * @param string             $entity     Who is paid, where the method has one (Multibanco's entity); '' for none.
	 * @param string             $reference  What the customer pays to.
	 * @param int                $amount     In the currency's minor unit.
	 * @param string             $currency   ISO 4217, upper case.
	 * @param \DateTimeImmutable $expires_at When it can no longer be paid.
	 * @param string             $url        Our go link to its printable copy; '' for none.
	 */
	private function __construct(
		public readonly string $method,
		public readonly string $entity,
		public readonly string $reference,
		public readonly int $amount,
		public readonly string $currency,
		public readonly \DateTimeImmutable $expires_at,
		public readonly string $url,
	) {}

	/**
	 * The voucher a payment waits on; null when it waits on none, or one that can't be used.
	 *
	 * @param Payment $payment The payment.
	 */
	public static function of_payment( Payment $payment ): ?self {
		$action = $payment->nextAction;
		if ( null === $action || 'voucher' !== $action->type || null === $action->voucher ) {
			return null;
		}
		$voucher = $action->voucher;

		return self::checked( $voucher->paymentMethod->value, (string) $voucher->entity, $voucher->reference, $voucher->amount, $voucher->currency, $voucher->expiresAt, (string) $voucher->url );
	}

	/**
	 * The voucher kept on an order; null for none, or a kept value that isn't one.
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function of_order( \WC_Order $order ): ?self {
		$kept = json_decode( (string) $order->get_meta( OrderMeta::VOUCHER ), true );
		if ( ! is_array( $kept ) || array_is_list( $kept ) ) {
			return null;
		}
		try {
			$expires_at = new \DateTimeImmutable( is_string( $kept['expires_at'] ?? null ) && '' !== $kept['expires_at'] ? $kept['expires_at'] : 'invalid' );
		} catch ( \Exception $e ) {
			return null;
		}

		return self::checked(
			is_string( $kept['method'] ?? null ) ? $kept['method'] : '',
			is_string( $kept['entity'] ?? null ) ? $kept['entity'] : '',
			is_string( $kept['reference'] ?? null ) ? $kept['reference'] : '',
			is_int( $kept['amount'] ?? null ) ? $kept['amount'] : 0,
			is_string( $kept['currency'] ?? null ) ? $kept['currency'] : '',
			$expires_at,
			is_string( $kept['url'] ?? null ) ? $kept['url'] : ''
		);
	}

	/**
	 * Keeps it on the order (not saved: the caller saves).
	 *
	 * @param \WC_Order $order The order.
	 */
	public function save_on( \WC_Order $order ): void {
		$order->update_meta_data(
			OrderMeta::VOUCHER,
			(string) wp_json_encode(
				array(
					'method'     => $this->method,
					'entity'     => $this->entity,
					'reference'  => $this->reference,
					'amount'     => $this->amount,
					'currency'   => $this->currency,
					'expires_at' => $this->expires_at->format( DATE_ATOM ),
					'url'        => $this->url,
				)
			)
		);
	}

	/**
	 * The method's name, e.g. Multibanco.
	 */
	public function method_name(): string {
		return Method::find( $this->method )->name ?? $this->method;
	}

	/**
	 * The amount as text, e.g. `49.99 EUR`.
	 */
	public function amount_text(): string {
		return Money::from_minor( $this->amount, $this->currency ) . ' ' . $this->currency;
	}

	/**
	 * Whether it can no longer be paid at a moment.
	 *
	 * @param \DateTimeImmutable $now The moment.
	 */
	public function expired( \DateTimeImmutable $now ): bool {
		return $now >= $this->expires_at;
	}

	/**
	 * A voucher from fields, or null when one can't be used.
	 *
	 * @param string             $method     The method.
	 * @param string             $entity     The entity, '' for none.
	 * @param string             $reference  The reference.
	 * @param int                $amount     The amount.
	 * @param string             $currency   The currency.
	 * @param \DateTimeImmutable $expires_at Its end.
	 * @param string             $url        Its link, '' for none.
	 */
	private static function checked( string $method, string $entity, string $reference, int $amount, string $currency, \DateTimeImmutable $expires_at, string $url ): ?self {
		if ( null === Method::find( $method ) || 1 !== preg_match( self::REFERENCE, $reference ) || ( '' !== $entity && 1 !== preg_match( self::ENTITY, $entity ) )
			|| $amount <= 0 || 1 !== preg_match( self::CURRENCY, $currency ) ) {
			return null;
		}

		return new self( $method, $entity, $reference, $amount, $currency, $expires_at, self::go_link( $url ) ? $url : '' );
	}

	/**
	 * Whether a URL is our own go link: https, a host, `/go/{code}` and nothing else.
	 *
	 * @param string $url The URL.
	 */
	private static function go_link( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || '' === ( $parts['host'] ?? '' ) ) {
			return false;
		}
		foreach ( array( 'user', 'pass', 'query', 'fragment' ) as $part ) {
			if ( isset( $parts[ $part ] ) ) {
				return false;
			}
		}

		return 1 === preg_match( self::GO_PATH, (string) ( $parts['path'] ?? '' ) );
	}
}
