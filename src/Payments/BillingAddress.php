<?php
/**
 * The order's billing address, as a payment's billing_address.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

/**
 * What WooCommerce has of the billing address, sent with every payment: only the fields the shop collected and the
 * shopper filled in, trimmed and cut to what the API takes; none at all without a country (the one field the API
 * requires). Klarna and Trustly start on its country, so the payment page doesn't ask for it.
 *
 * @phpstan-type AddressParam array{line1?: string, line2?: string, city?: string, region?: string, postal_code?: string, country: string}
 */
final class BillingAddress {

	/** The API's field => [WooCommerce's billing field, the longest the API takes], in the API's order. */
	private const FIELDS = array(
		'line1'       => array( 'address_1', 200 ),
		'line2'       => array( 'address_2', 200 ),
		'city'        => array( 'city', 100 ),
		'region'      => array( 'state', 100 ),
		'postal_code' => array( 'postcode', 20 ),
	);

	/**
	 * The order's billing address; null when it has no country that's a two-letter code.
	 *
	 * @param \WC_Order $order The order.
	 * @return AddressParam|null
	 */
	public static function for_order( \WC_Order $order ): ?array {
		$country = strtoupper( trim( (string) $order->get_billing_country() ) );
		if ( 1 !== preg_match( '/^[A-Z]{2}$/D', $country ) ) {
			return null;
		}
		$address = array();
		foreach ( self::FIELDS as $field => [ $woo, $max ] ) {
			$value = trim( (string) $order->{'get_billing_' . $woo}() );
			if ( '' !== $value ) {
				$address[ $field ] = mb_substr( $value, 0, $max );
			}
		}
		$address['country'] = $country;

		return $address;
	}

	/**
	 * A billing address read back from a saved request, exactly as {@see self::for_order()} built it; null when it
	 * isn't one.
	 *
	 * @param mixed $saved The decoded `billing_address`.
	 * @return AddressParam|null
	 */
	public static function read_back( mixed $saved ): ?array {
		if ( ! is_array( $saved ) || ! is_string( $saved['country'] ?? null ) || 1 !== preg_match( '/^[A-Z]{2}$/D', $saved['country'] ) ) {
			return null;
		}
		$address = array();
		foreach ( array_keys( self::FIELDS ) as $field ) {
			if ( array_key_exists( $field, $saved ) ) {
				if ( ! is_string( $saved[ $field ] ) || '' === $saved[ $field ] ) {
					return null;
				}
				$address[ $field ] = $saved[ $field ];
			}
		}
		if ( count( $saved ) !== count( $address ) + 1 ) {
			return null; // A field it never sends.
		}
		$address['country'] = $saved['country'];

		return $address;
	}
}
