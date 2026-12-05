<?php
/**
 * WooCommerce amounts to the API's minor units.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

/**
 * Owner: builder 2.
 *
 * ISO 4217 exponents: 0 (JPY, KRW, ...), 3 (BHD, KWD, ...), else 2. Rounds half away from zero on the decimal string,
 * never through float multiplication: `1.005` is 101 cents, `16.528925` (a WooCommerce line subtotal) 1653.
 */
final class Money {

	/** Currencies without minor units. */
	private const ZERO_DECIMAL = array( 'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/** Currencies with three decimals. */
	private const THREE_DECIMAL = array( 'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' );

	/**
	 * Not instantiable.
	 */
	private function __construct() {}

	/**
	 * The currency's minor unit exponent.
	 *
	 * @param string $currency ISO 4217, any case.
	 */
	public static function decimals( string $currency ): int {
		$currency = strtoupper( trim( $currency ) );
		if ( in_array( $currency, self::ZERO_DECIMAL, true ) ) {
			return 0;
		}

		return in_array( $currency, self::THREE_DECIMAL, true ) ? 3 : 2;
	}

	/**
	 * An amount in minor units: `49.99` EUR → 4999.
	 *
	 * @param float|int|string $amount   WooCommerce's amount.
	 * @param string           $currency ISO 4217.
	 * @throws \InvalidArgumentException Not a plain decimal number.
	 */
	public static function to_minor( float|int|string $amount, string $currency ): int {
		if ( is_float( $amount ) ) {
			if ( ! is_finite( $amount ) ) {
				throw new \InvalidArgumentException( 'The amount is not a finite number.' );
			}
			$amount = sprintf( '%.10F', $amount );
		}
		$amount = trim( (string) $amount );
		if ( 1 !== preg_match( '/^([+-]?)(\d*)(?:\.(\d*))?$/D', $amount, $parts ) || '' === $parts[2] . ( $parts[3] ?? '' ) ) {
			throw new \InvalidArgumentException( 'The amount is not a decimal number.' );
		}

		$decimals = self::decimals( $currency );
		$fraction = $parts[3] ?? '';
		$kept     = substr( str_pad( $fraction, $decimals, '0' ), 0, $decimals );
		$next     = $fraction[ $decimals ] ?? '0';
		$minor    = (int) ltrim( ( '' === $parts[2] ? '0' : $parts[2] ) . $kept, '0' );
		if ( $next >= '5' ) {
			++$minor;
		}

		return '-' === $parts[1] && 0 !== $minor ? -$minor : $minor;
	}

	/**
	 * Minor units back to a decimal string: 4999 EUR → `49.99`.
	 *
	 * @param int    $minor    Minor units.
	 * @param string $currency ISO 4217.
	 */
	public static function from_minor( int $minor, string $currency ): string {
		$decimals = self::decimals( $currency );
		$sign     = $minor < 0 ? '-' : '';
		$digits   = str_pad( (string) abs( $minor ), $decimals + 1, '0', STR_PAD_LEFT );
		if ( 0 === $decimals ) {
			return $sign . $digits;
		}

		return $sign . substr( $digits, 0, -$decimals ) . '.' . substr( $digits, -$decimals );
	}
}
