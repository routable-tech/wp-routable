<?php
/**
 * Tests for Money.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Routable\Woo\Payments\Money;

final class MoneyTest extends TestCase {

	/**
	 * @return iterable<string, array{string, int}>
	 */
	public static function exponents(): iterable {
		yield 'euro' => array( 'EUR', 2 );
		yield 'lower case' => array( 'usd', 2 );
		yield 'yen' => array( 'JPY', 0 );
		yield 'won' => array( 'KRW', 0 );
		yield 'cfa franc' => array( 'XOF', 0 );
		yield 'dinar bh' => array( 'BHD', 3 );
		yield 'dinar kw' => array( 'kwd', 3 );
		yield 'rial om' => array( 'OMR', 3 );
		yield 'unknown' => array( 'ZZZ', 2 );
	}

	#[DataProvider( 'exponents' )]
	public function testDecimals( string $currency, int $expected ): void {
		$this->assertSame( $expected, Money::decimals( $currency ) );
	}

	/**
	 * @return iterable<string, array{float|int|string, string, int}>
	 */
	public static function to_minor_cases(): iterable {
		yield 'string' => array( '49.99', 'EUR', 4999 );
		yield 'float' => array( 49.99, 'EUR', 4999 );
		yield 'float error' => array( 0.1 + 0.2, 'EUR', 30 );
		yield 'float 19.99' => array( 19.99, 'EUR', 1999 );
		yield 'int' => array( 50, 'EUR', 5000 );
		yield 'one decimal' => array( '5.5', 'EUR', 550 );
		yield 'no decimals' => array( '7', 'EUR', 700 );
		yield 'leading dot' => array( '.5', 'EUR', 50 );
		yield 'trailing dot' => array( '3.', 'EUR', 300 );
		yield 'half up' => array( '1.005', 'EUR', 101 );
		yield 'below half' => array( '1.0049', 'EUR', 100 );
		yield 'woo six decimals' => array( '16.528925', 'EUR', 1653 );
		yield 'carry' => array( '9.995', 'EUR', 1000 );
		yield 'carry into new digit' => array( '99.999', 'EUR', 10000 );
		yield 'negative' => array( '-2.50', 'EUR', -250 );
		yield 'negative half away' => array( '-1.005', 'EUR', -101 );
		yield 'negative float' => array( -2.5, 'EUR', -250 );
		yield 'zero' => array( '0', 'EUR', 0 );
		yield 'negative zero' => array( '-0.001', 'EUR', 0 );
		yield 'yen' => array( '1500', 'JPY', 1500 );
		yield 'yen rounds' => array( '1500.5', 'JPY', 1501 );
		yield 'dinar' => array( '1.2345', 'BHD', 1235 );
		yield 'spaces' => array( ' 12.30 ', 'EUR', 1230 );
		yield 'plus sign' => array( '+4.00', 'EUR', 400 );
		yield 'big' => array( '9999999.99', 'EUR', 999999999 );
	}

	#[DataProvider( 'to_minor_cases' )]
	public function testToMinor( float|int|string $amount, string $currency, int $expected ): void {
		$this->assertSame( $expected, Money::to_minor( $amount, $currency ) );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function not_numbers(): iterable {
		yield 'empty' => array( '' );
		yield 'letters' => array( 'abc' );
		yield 'comma' => array( '1,50' );
		yield 'two dots' => array( '1.2.3' );
		yield 'exponent' => array( '1e5' );
		yield 'only sign' => array( '-' );
		yield 'only dot' => array( '.' );
	}

	#[DataProvider( 'not_numbers' )]
	public function testToMinorRefusesWhatIsNotANumber( string $amount ): void {
		$this->expectException( \InvalidArgumentException::class );

		Money::to_minor( $amount, 'EUR' );
	}

	public function testToMinorRefusesNonFiniteFloats(): void {
		$this->expectException( \InvalidArgumentException::class );

		Money::to_minor( INF, 'EUR' );
	}

	/**
	 * @return iterable<string, array{int, string, string}>
	 */
	public static function from_minor_cases(): iterable {
		yield 'euro' => array( 4999, 'EUR', '49.99' );
		yield 'cents only' => array( 5, 'EUR', '0.05' );
		yield 'zero' => array( 0, 'EUR', '0.00' );
		yield 'negative' => array( -250, 'EUR', '-2.50' );
		yield 'negative cents' => array( -5, 'EUR', '-0.05' );
		yield 'yen' => array( 1500, 'JPY', '1500' );
		yield 'dinar' => array( 1235, 'BHD', '1.235' );
	}

	#[DataProvider( 'from_minor_cases' )]
	public function testFromMinor( int $minor, string $currency, string $expected ): void {
		$this->assertSame( $expected, Money::from_minor( $minor, $currency ) );
	}

	public function testRoundTrip(): void {
		foreach ( array( '0.01', '10.10', '123.45', '-7.07' ) as $amount ) {
			$this->assertSame( $amount, Money::from_minor( Money::to_minor( $amount, 'EUR' ), 'EUR' ) );
		}
	}
}
