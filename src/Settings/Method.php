<?php
/**
 * What the plugin knows about each payment method: one definition per method, used everywhere.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

/**
 * A payment method the shop can show at checkout ({@see CheckoutMethods}). Adding a method is one entry in
 * {@see self::all()}, its logo file (`assets/logos/{id}.svg`, the payment page's own) and its entry in the Checkout
 * block's list (`assets/src/blocks/index.js`); the tests check all three agree.
 *
 * - `id`: the API's `payment_method`, the method's gateway (`routable_{id}`), its tick (`method_{id}`) and its logo.
 * - `name`: the brand's name at checkout, never translated.
 * - `currencies`: the only currencies it can be paid in (ISO 4217, upper case), when it has such a limit; empty for a
 *   method the gateways take in many currencies, where the API's answer decides. A method isn't offered at a checkout
 *   in any other currency.
 * - `pays_within_days`: how long after the order its customer may still pay, for a method paid later (a voucher paid at
 *   a cash machine or in a bank's app, or coins still confirming): WooCommerce mustn't cancel its order as unpaid before then, and an order with a
 *   voucher waits on hold. 0 for a method paid at checkout.
 */
final class Method {

	/**
	 * Builds a definition.
	 *
	 * @param string   $id               The API's `payment_method`.
	 * @param string   $name             The brand's name.
	 * @param string[] $currencies       The only currencies it's paid in; empty for no such limit.
	 * @param int      $pays_within_days Days its customer has to pay after the order; 0 when paid at checkout.
	 */
	private function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly array $currencies = array(),
		public readonly int $pays_within_days = 0,
	) {}

	/**
	 * Every method, by ID, in display order.
	 *
	 * @return array<string, self>
	 */
	public static function all(): array {
		static $all = null;
		if ( null === $all ) {
			$all = array();
			foreach ( self::definitions() as $method ) {
				$all[ $method->id ] = $method;
			}
		}

		return $all;
	}

	/**
	 * A method by ID; null for none.
	 *
	 * @param string $id The ID.
	 */
	public static function find( string $id ): ?self {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * Whether it can be paid in a currency.
	 *
	 * @param string $currency ISO 4217, any case.
	 */
	public function accepts( string $currency ): bool {
		return array() === $this->currencies || in_array( strtoupper( trim( $currency ) ), $this->currencies, true );
	}

	/**
	 * Whether its customer pays after checkout (a voucher), so its order waits for days.
	 */
	public function pays_later(): bool {
		return $this->pays_within_days > 0;
	}

	/**
	 * The definitions, in display order.
	 *
	 * Multibanco: Stripe's voucher can be paid for 7 days and a payment made at the end can take 4 more to arrive;
	 * Airwallex's page lasts 7 days. So 11. Crypto: coins sent in time can take hours to confirm. So 1.
	 *
	 * @return list<self>
	 */
	private static function definitions(): array {
		return array(
			new self( CheckoutMethods::CARD, 'Card' ),
			new self( 'paypal', 'PayPal' ),
			new self( 'klarna', 'Klarna' ),
			new self( 'afterpay', 'Afterpay / Clearpay' ),
			new self( 'affirm', 'Affirm' ),
			new self( 'amazon_pay', 'Amazon Pay' ),
			new self( 'cashapp', 'Cash App Pay' ),
			new self( 'kakao_pay', 'Kakao Pay', array( 'KRW' ) ),
			new self( 'ideal', 'iDEAL | Wero' ),
			new self( 'bancontact', 'Bancontact' ),
			new self( 'p24', 'P24' ),
			new self( 'trustly', 'Trustly' ),
			new self( 'multibanco', 'Multibanco', array( 'EUR' ), 11 ),
			new self( CheckoutMethods::CRYPTO, 'Crypto', array(), 1 ),
		);
	}
}
