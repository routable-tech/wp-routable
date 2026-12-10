<?php
/**
 * Tests for the payment methods shown at checkout: one Routable option, or each chosen method on its own.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Settings;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Plugin;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\FormFields;
use Routable\Woo\Settings\Method;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;
use Routable\Woo\Vendor\Routable\Enum\PayMethod;

final class CheckoutMethodsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( 'plugin_dir_path' )->justReturn( '/nowhere/wp-routable/' );
		Functions\when( 'plugin_dir_url' )->justReturn( 'https://shop.example/wp-content/plugins/wp-routable/' );
		Functions\when( 'register_activation_hook' )->justReturn( null );
		Functions\when( 'register_deactivation_hook' )->justReturn( null );
		Plugin::boot( '/nowhere/wp-routable/wp-routable.php' );
	}

	/**
	 * Settings over the defaults.
	 *
	 * @param array<string, string> $values Saved values.
	 */
	private static function options( array $values ): Options {
		return new Options( $values );
	}

	public function testTheMethodsInDisplayOrderWithTheirLabels(): void {
		$this->assertSame( array( 'card', 'paypal', 'klarna', 'afterpay', 'affirm', 'amazon_pay', 'cashapp', 'kakao_pay', 'ideal', 'bancontact', 'p24', 'trustly', 'multibanco', 'crypto' ), CheckoutMethods::ids() );
		$this->assertSame( 'Card', CheckoutMethods::label( 'card' ) );
		$this->assertSame( 'PayPal', CheckoutMethods::label( 'paypal' ) );
		$this->assertSame( 'iDEAL | Wero', CheckoutMethods::label( 'ideal' ) );
		$this->assertSame( 'P24', CheckoutMethods::label( 'p24' ) );
		$this->assertSame( 'Afterpay / Clearpay', CheckoutMethods::label( 'afterpay' ) );
		$this->assertSame( 'Affirm', CheckoutMethods::label( 'affirm' ) );
		$this->assertSame( 'Amazon Pay', CheckoutMethods::label( 'amazon_pay' ) );
		$this->assertSame( 'Cash App Pay', CheckoutMethods::label( 'cashapp' ) );
		$this->assertSame( 'Kakao Pay', CheckoutMethods::label( 'kakao_pay' ) );
		$this->assertSame( 'Multibanco', CheckoutMethods::label( 'multibanco' ) );
		$this->assertSame( 'bitcoin', CheckoutMethods::label( 'bitcoin' ), 'an unknown method keeps its ID' );
	}

	/** Its ids, names and logos are the definitions' ({@see Method}). */
	public function testTheMethodsAreTheDefinitions(): void {
		$this->assertSame( array_keys( Method::all() ), CheckoutMethods::ids() );
		foreach ( Method::all() as $id => $method ) {
			$this->assertSame( $method->name, CheckoutMethods::label( $id ), $id );
			$this->assertSame( 'card' === $id ? null : $id, CheckoutMethods::logo( $id ), $id );
		}
	}

	/** The payment's payment_method is sent only as an SDK PayMethod: a method that isn't one would go unsent. */
	public function testEachMethodIsAPayMethodOfTheSdk(): void {
		foreach ( CheckoutMethods::ids() as $id ) {
			$method = PayMethod::tryFrom( $id );
			$this->assertNotNull( $method, $id );
			$this->assertNotSame( PayMethod::Unknown, $method, $id );
		}
	}

	public function testOneOptionByDefault(): void {
		$options = self::options( array() );

		$this->assertFalse( CheckoutMethods::choosing( $options ) );
		$this->assertSame( array(), CheckoutMethods::chosen( $options ) );
	}

	/**
	 * @return iterable<string, array{array<string, string>, list<string>}>
	 */
	public static function chosen(): iterable {
		yield 'nothing ticked' => array( array(), array() );
		yield 'card only' => array( array( 'method_card' => 'yes' ), array( 'card' ) );
		yield 'card and PayPal' => array(
			array(
				'method_paypal' => 'yes',
				'method_card'   => 'yes',
			),
			array( 'card', 'paypal' ),
		);
		yield 'methods without card, in display order' => array(
			array(
				'method_trustly' => 'yes',
				'method_klarna'  => 'yes',
				'method_ideal'   => 'no',
			),
			array( 'klarna', 'trustly' ),
		);
		yield 'every one' => array(
			array_fill_keys(
				array( 'method_card', 'method_paypal', 'method_klarna', 'method_afterpay', 'method_affirm', 'method_amazon_pay', 'method_cashapp', 'method_ideal', 'method_bancontact', 'method_p24', 'method_trustly' ),
				'yes'
			),
			array( 'card', 'paypal', 'klarna', 'afterpay', 'affirm', 'amazon_pay', 'cashapp', 'ideal', 'bancontact', 'p24', 'trustly' ),
		);
	}

	/**
	 * @param array<string, string> $ticked The ticks.
	 * @param list<string>          $want   What's chosen.
	 */
	#[DataProvider( 'chosen' )]
	public function testChosenAreTheTickedOnesInDisplayOrder( array $ticked, array $want ): void {
		$this->assertSame( $want, CheckoutMethods::chosen( self::options( array( Options::CHECKOUT_METHODS => 'choose' ) + $ticked ) ) );
	}

	public function testTicksCountOnlyWhileChoosing(): void {
		$options = self::options(
			array(
				Options::CHECKOUT_METHODS => 'one',
				'method_paypal'           => 'yes',
			)
		);

		$this->assertSame( array(), CheckoutMethods::chosen( $options ) );
		$this->assertFalse( CheckoutMethods::is_chosen( $options, 'paypal' ) );
	}

	public function testAnUnknownModeIsOneOption(): void {
		$this->assertFalse( CheckoutMethods::choosing( self::options( array( Options::CHECKOUT_METHODS => 'every' ) ) ) );
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function gateways(): iterable {
		yield 'card is the Routable gateway' => array( 'card', 'routable' );
		yield 'paypal' => array( 'paypal', 'routable_paypal' );
		yield 'ideal' => array( 'ideal', 'routable_ideal' );
		yield 'trustly' => array( 'trustly', 'routable_trustly' );
		yield 'kakao_pay' => array( 'kakao_pay', 'routable_kakao_pay' );
		yield 'multibanco' => array( 'multibanco', 'routable_multibanco' );
		yield 'crypto' => array( 'crypto', 'routable_crypto' );
	}

	#[DataProvider( 'gateways' )]
	public function testEachMethodsGatewayAndBack( string $method, string $gateway ): void {
		$this->assertSame( $gateway, CheckoutMethods::gateway_id( $method ) );
		$this->assertSame( 'card' === $method ? null : $method, CheckoutMethods::of_gateway( $gateway ) );
	}

	/**
	 * @return iterable<string, array{string, bool}>
	 */
	public static function gatewayIds(): iterable {
		yield 'routable' => array( 'routable', true );
		yield 'routable_paypal' => array( 'routable_paypal', true );
		yield 'routable_trustly' => array( 'routable_trustly', true );
		yield 'routable_kakao_pay' => array( 'routable_kakao_pay', true );
		yield 'routable_multibanco' => array( 'routable_multibanco', true );
		yield 'routable_crypto' => array( 'routable_crypto', true );
		yield 'routable_card (card is routable)' => array( 'routable_card', false );
		yield 'routable_bitcoin (no such method)' => array( 'routable_bitcoin', false );
		yield 'another plugin' => array( 'stripe', false );
		yield 'a prefix only' => array( 'routable_', false );
		yield 'empty' => array( '', false );
	}

	#[DataProvider( 'gatewayIds' )]
	public function testWhichGatewaysAreRoutables( string $id, bool $ours ): void {
		$this->assertSame( $ours, Plugin::is_gateway( $id ) );
	}

	/**
	 * A connected shop choosing every method.
	 */
	private static function every_method(): Options {
		return self::options(
			array(
				Options::CHECKOUT_METHODS => 'choose',
				Options::ENABLED          => 'yes',
				Options::ENDPOINT         => 'https://api.example.com',
				Options::SECRET_KEY       => 'sk_test_abc',
				Options::ACCOUNT_ID       => 'acct_1',
			) + array_fill_keys( array_map( array( CheckoutMethods::class, 'option' ), CheckoutMethods::ids() ), 'yes' )
		);
	}

	/**
	 * @return iterable<string, array{string, string, bool}>
	 */
	public static function byCurrency(): iterable {
		yield 'Multibanco in EUR' => array( 'multibanco', 'EUR', true );
		yield 'Multibanco in USD' => array( 'multibanco', 'USD', false );
		yield 'Multibanco in GBP' => array( 'multibanco', 'GBP', false );
		yield 'Multibanco in KRW' => array( 'multibanco', 'KRW', false );
		yield 'Kakao Pay in KRW' => array( 'kakao_pay', 'KRW', true );
		yield 'Kakao Pay in EUR' => array( 'kakao_pay', 'EUR', false );
		yield 'Kakao Pay in USD' => array( 'kakao_pay', 'USD', false );
		yield 'crypto in USD' => array( 'crypto', 'USD', true );
		yield 'PayPal in USD' => array( 'paypal', 'USD', true );
		yield 'PayPal in KRW' => array( 'paypal', 'KRW', true );
		yield 'iDEAL in EUR' => array( 'ideal', 'EUR', true );
		yield 'card is never a method gateway' => array( 'card', 'EUR', false );
		yield 'an unknown method' => array( 'bitcoin', 'EUR', false );
	}

	#[DataProvider( 'byCurrency' )]
	public function testAtCheckoutOnlyInACurrencyTheMethodIsPaidIn( string $id, string $currency, bool $want ): void {
		$this->assertSame( $want, CheckoutMethods::at_checkout( self::every_method(), $id, $currency ) );
	}

	public function testEveryMethodBesidesCardIsAtCheckoutInACurrencyItTakes(): void {
		foreach ( Method::all() as $id => $method ) {
			$currency = $method->currencies[0] ?? 'EUR';
			$this->assertSame( 'card' !== $id, CheckoutMethods::at_checkout( self::every_method(), $id, $currency ), $id );
		}
	}

	/**
	 * @return iterable<string, array{array<string, string>}>
	 */
	public static function notAtCheckout(): iterable {
		yield 'one option' => array( array( Options::CHECKOUT_METHODS => 'one' ) );
		yield 'not ticked' => array( array( 'method_multibanco' => 'no' ) );
		yield 'Routable off' => array( array( Options::ENABLED => 'no' ) );
		yield 'not connected' => array( array( Options::SECRET_KEY => '' ) );
	}

	/**
	 * @param array<string, string> $change What differs from a shop choosing every method.
	 */
	#[DataProvider( 'notAtCheckout' )]
	public function testTheRightCurrencyIsNotEnoughOnItsOwn( array $change ): void {
		$options = self::options( $change + self::every_method()->all() );

		$this->assertFalse( CheckoutMethods::at_checkout( $options, 'multibanco', 'EUR' ) );
	}

	public function testTheCurrencyIsTheShopsUpperCased(): void {
		Functions\when( 'get_query_var' )->justReturn( '' );
		Functions\when( 'absint' )->alias( static fn ( $v ): int => abs( (int) $v ) );
		Functions\when( 'get_woocommerce_currency' )->justReturn( 'eur' );

		$this->assertSame( 'EUR', CheckoutMethods::currency() );
	}

	public function testOnAnOrdersPayPageTheCurrencyIsTheOrders(): void {
		$order = new \WC_Order( 77 );
		$order->set_currency( 'KRW' );
		Functions\when( 'get_query_var' )->alias( static fn ( string $name ) => 'order-pay' === $name ? '77' : '' );
		Functions\when( 'absint' )->alias( static fn ( $v ): int => abs( (int) $v ) );
		Functions\when( 'wc_get_order' )->alias( static fn ( $id ) => 77 === (int) $id ? $order : false );
		Functions\when( 'get_woocommerce_currency' )->justReturn( 'EUR' );

		$this->assertSame( 'KRW', CheckoutMethods::currency() );
	}

	public function testAMissingOrderOnThePayPageFallsBackToTheShops(): void {
		Functions\when( 'get_query_var' )->justReturn( '404' );
		Functions\when( 'absint' )->alias( static fn ( $v ): int => abs( (int) $v ) );
		Functions\when( 'wc_get_order' )->justReturn( false );
		Functions\when( 'get_woocommerce_currency' )->justReturn( 'USD' );

		$this->assertSame( 'USD', CheckoutMethods::currency() );
	}

	public function testEachMethodBesidesCardHasItsLogo(): void {
		foreach ( CheckoutMethods::ids() as $id ) {
			$logo = CheckoutMethods::logo( $id );
			if ( 'card' === $id ) {
				$this->assertNull( $logo, 'card shows the logos the merchant picked' );
				continue;
			}
			$this->assertFileExists( __DIR__ . '/../../../../assets/logos/' . $logo . '.svg', $id );
		}
	}

	public function testTheSettingsHaveTheModeAndATickEach(): void {
		$fields = FormFields::fields();

		$this->assertSame( 'one', $fields[ Options::CHECKOUT_METHODS ]['default'] );
		$this->assertSame( array( 'one', 'choose' ), array_keys( $fields[ Options::CHECKOUT_METHODS ]['options'] ) );
		foreach ( CheckoutMethods::ids() as $id ) {
			$field = $fields[ CheckoutMethods::option( $id ) ];
			$this->assertSame( 'checkbox', $field['type'], $id );
			$this->assertSame( 'no', $field['default'], $id );
			$this->assertSame( FormFields::TAB_CHECKOUT, $field['tab'], $id );
			$this->assertSame( CheckoutMethods::label( $id ), $field['label'], $id );
			$this->assertArrayHasKey( CheckoutMethods::option( $id ), Options::DEFAULTS, $id );
		}
		$this->assertArrayHasKey( Options::CHECKOUT_METHODS, Options::DEFAULTS );
	}
}
