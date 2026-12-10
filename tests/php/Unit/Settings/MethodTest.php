<?php
/**
 * Tests for the payment method definitions: each method's name, logo, currencies and how long its customer has to pay.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Method;
use Routable\Woo\Settings\PaymentLogos;
use Routable\Woo\Tests\TestCase;
use Routable\Woo\Vendor\Routable\Enum\CardSource;
use Routable\Woo\Vendor\Routable\Enum\PayMethod;

final class MethodTest extends TestCase {

	private const ROOT = __DIR__ . '/../../../..';

	/** The payment page's logos, when this plugin sits in the monorepo beside it. */
	private const PAGE_SCRIPT = self::ROOT . '/../../_backend/_checkout_shared/shared.js';

	public function testEveryMethodInDisplayOrder(): void {
		$this->assertSame(
			array( 'card', 'paypal', 'klarna', 'afterpay', 'affirm', 'amazon_pay', 'cashapp', 'kakao_pay', 'ideal', 'bancontact', 'p24', 'trustly', 'multibanco', 'crypto' ),
			array_keys( Method::all() )
		);
	}

	public function testEachIsKeyedByItsOwnId(): void {
		foreach ( Method::all() as $id => $method ) {
			$this->assertSame( $id, $method->id );
			$this->assertSame( $method, Method::find( $id ) );
		}
	}

	public function testAnUnknownMethodIsNone(): void {
		$this->assertNull( Method::find( 'bitcoin' ) );
		$this->assertNull( Method::find( '' ) );
		$this->assertNull( Method::find( 'MULTIBANCO' ) );
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function names(): iterable {
		yield 'card' => array( 'card', 'Card' );
		yield 'paypal' => array( 'paypal', 'PayPal' );
		yield 'afterpay' => array( 'afterpay', 'Afterpay / Clearpay' );
		yield 'cashapp' => array( 'cashapp', 'Cash App Pay' );
		yield 'kakao_pay' => array( 'kakao_pay', 'Kakao Pay' );
		yield 'ideal' => array( 'ideal', 'iDEAL | Wero' );
		yield 'multibanco' => array( 'multibanco', 'Multibanco' );
		yield 'crypto' => array( 'crypto', 'Crypto' );
	}

	#[DataProvider( 'names' )]
	public function testItsName( string $id, string $name ): void {
		$this->assertSame( $name, Method::find( $id )?->name );
	}

	/** The payment's payment_method is sent only as an SDK PayMethod: a method that isn't one would go unsent. */
	public function testEachIsAPayMethodOfTheSdk(): void {
		foreach ( Method::all() as $id => $method ) {
			$pay = PayMethod::tryFrom( $id );
			$this->assertNotNull( $pay, $id );
			$this->assertNotSame( PayMethod::Unknown, $pay, $id );
		}
	}

	/** A payment's cards name the method in progress as a CardSource: a method that isn't one is never recognised. */
	public function testEachBesidesCardIsACardSourceOfTheSdk(): void {
		foreach ( Method::all() as $id => $method ) {
			if ( CheckoutMethods::CARD === $id ) {
				continue;
			}
			$source = CardSource::tryFrom( $id );
			$this->assertNotNull( $source, $id );
			$this->assertNotSame( CardSource::Unknown, $source, $id );
		}
	}

	/**
	 * @return iterable<string, array{string, list<string>}>
	 */
	public static function currencies(): iterable {
		yield 'Multibanco: euros only' => array( 'multibanco', array( 'EUR' ) );
		yield 'Kakao Pay: won only' => array( 'kakao_pay', array( 'KRW' ) );
		yield 'card: no limit here' => array( 'card', array() );
		yield 'PayPal: no limit here' => array( 'paypal', array() );
		yield 'iDEAL: no limit here' => array( 'ideal', array() );
	}

	/**
	 * @param string       $id   The method.
	 * @param list<string> $want Its currencies.
	 */
	#[DataProvider( 'currencies' )]
	public function testItsCurrencies( string $id, array $want ): void {
		$this->assertSame( $want, Method::find( $id )?->currencies );
	}

	/**
	 * @return iterable<string, array{string, string, bool}>
	 */
	public static function accepts(): iterable {
		yield 'Multibanco in EUR' => array( 'multibanco', 'EUR', true );
		yield 'Multibanco in eur (any case)' => array( 'multibanco', 'eur', true );
		yield 'Multibanco in EUR with spaces' => array( 'multibanco', ' EUR ', true );
		yield 'Multibanco in USD' => array( 'multibanco', 'USD', false );
		yield 'Multibanco in KRW' => array( 'multibanco', 'KRW', false );
		yield 'Multibanco in nothing' => array( 'multibanco', '', false );
		yield 'Kakao Pay in KRW' => array( 'kakao_pay', 'KRW', true );
		yield 'Kakao Pay in krw' => array( 'kakao_pay', 'krw', true );
		yield 'Kakao Pay in EUR' => array( 'kakao_pay', 'EUR', false );
		yield 'Kakao Pay in USD' => array( 'kakao_pay', 'USD', false );
		yield 'PayPal in any' => array( 'paypal', 'JPY', true );
		yield 'card in any' => array( 'card', 'KRW', true );
		yield 'card in nothing (no limit)' => array( 'card', '', true );
	}

	#[DataProvider( 'accepts' )]
	public function testWhetherItIsPaidInACurrency( string $id, string $currency, bool $want ): void {
		$this->assertSame( $want, Method::find( $id )?->accepts( $currency ) );
	}

	public function testEveryCurrencyIsAnUpperCaseIsoCode(): void {
		foreach ( Method::all() as $id => $method ) {
			foreach ( $method->currencies as $currency ) {
				$this->assertMatchesRegularExpression( '/^[A-Z]{3}$/', $currency, $id );
			}
		}
	}

	public function testMultibancoIsPaidForElevenDaysAndCryptoForOne(): void {
		foreach ( Method::all() as $id => $method ) {
			$days = array(
				'multibanco' => 11,
				'crypto'     => 1,
			)[ $id ] ?? 0;
			$this->assertSame( $days > 0, $method->pays_later(), $id );
			$this->assertSame( $days, $method->pays_within_days, $id );
		}
	}

	public function testEachBesidesCardHasItsLogoFile(): void {
		foreach ( Method::all() as $id => $method ) {
			if ( CheckoutMethods::CARD !== $id ) {
				$this->assertFileExists( self::ROOT . '/assets/logos/' . $id . '.svg', $id );
			}
		}
	}

	/** A method among the payment logos is named there as at checkout (PayPal isn't one: it's never beside the card label). */
	public function testAMethodAmongThePaymentLogosHasItsName(): void {
		$logos = array_intersect_key( PaymentLogos::choices(), Method::all() );

		$this->assertSame( array( 'amazon_pay', 'cashapp', 'kakao_pay', 'klarna', 'afterpay', 'affirm', 'ideal', 'bancontact', 'p24', 'trustly', 'multibanco', 'crypto' ), array_keys( $logos ) );
		foreach ( $logos as $id => $name ) {
			$this->assertSame( Method::find( $id )?->name, $name, $id );
		}
	}

	/** Each logo is the payment page's own, so the shopper sees the same mark on both. */
	public function testEachLogoIsThePaymentPagesOwn(): void {
		if ( ! is_file( self::PAGE_SCRIPT ) ) {
			$this->markTestSkipped( 'The payment page is not beside this plugin.' );
		}
		$page = (string) file_get_contents( self::PAGE_SCRIPT );
		foreach ( Method::all() as $id => $method ) {
			if ( CheckoutMethods::CARD === $id ) {
				continue;
			}
			$this->assertSame( 1, preg_match( '/^\s+' . preg_quote( $id, '/' ) . ": '([^']+)',$/m", $page, $match ), $id . ' has no logo on the page' );
			$want = '<svg xmlns="http://www.w3.org/2000/svg" width="38" height="24" viewBox="0 0 38 24">' . $match[1] . "</svg>\n";
			$this->assertSame( $want, file_get_contents( self::ROOT . '/assets/logos/' . $id . '.svg' ), $id );
		}
	}

	/** The Checkout block registers each method from its own list: it must name every method besides card, in order. */
	public function testTheCheckoutBlockListsEveryMethodBesidesCard(): void {
		$script = (string) file_get_contents( self::ROOT . '/assets/src/blocks/index.js' );
		$this->assertSame( 1, preg_match( '/const METHODS = \[([^\]]*)\];/', $script, $match ) );
		preg_match_all( "/'([a-z0-9_]+)'/", $match[1], $ids );

		$this->assertSame( array_values( array_diff( array_keys( Method::all() ), array( CheckoutMethods::CARD ) ) ), $ids[1] );
	}
}
