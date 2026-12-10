<?php
/**
 * Tests for the payment methods shown at checkout: the payment page's choice, or the shop's list.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Settings;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Plugin;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Method;
use Routable\Woo\Settings\MethodList;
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
		Functions\when( 'sanitize_text_field' )->alias( static fn ( $v ): string => trim( strip_tags( (string) $v ) ) );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'absint' )->alias( static fn ( $v ): int => abs( (int) $v ) );
		Functions\when( 'get_post_mime_type' )->alias(
			static fn ( $id ) => array(
				7 => 'image/png',
				8 => 'image/svg+xml',
				9 => 'application/pdf',
			)[ $id ] ?? false
		);
		Functions\when( 'wp_get_attachment_image_url' )->alias( static fn ( $id ) => 7 === $id ? 'https://shop.example/pp.png' : false );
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

	private const ALL = array( 'card', 'paypal', 'klarna', 'afterpay', 'affirm', 'amazon_pay', 'cashapp', 'kakao_pay', 'ideal', 'bancontact', 'p24', 'trustly', 'multibanco', 'crypto' );

	/**
	 * A connected shop showing these methods.
	 *
	 * @param list<string>          $ids    The methods, or rows of them.
	 * @param array<string, string> $change What differs.
	 */
	private static function showing( array $ids, array $change = array() ): Options {
		$rows = array_map( static fn ( string|array $m ): array => is_array( $m ) ? $m : array( 'id' => $m ), $ids );

		return self::options(
			$change + array(
				Options::CHECKOUT_METHODS => 'choose',
				Options::METHOD_LIST      => (string) json_encode( $rows ),
				Options::ENABLED          => 'yes',
				Options::ENDPOINT         => 'https://api.example.com',
				Options::SECRET_KEY       => 'sk_test_abc',
				Options::PUBLIC_KEY       => 'pk_test_abc',
				Options::ACCOUNT_ID       => 'acct_1',
				Options::ACCOUNT_MODE     => 'pro',
			)
		);
	}

	/**
	 * @param Options $options The settings.
	 * @return list<string>
	 */
	private static function configured( Options $options ): array {
		return array_column( CheckoutMethods::configured( $options ), 'id' );
	}

	public function testTheMethodsAreTheDefinitionsEachWithALogo(): void {
		$this->assertSame( self::ALL, CheckoutMethods::ids() );
		foreach ( Method::all() as $id => $method ) {
			$this->assertSame( $method->name, CheckoutMethods::default_label( $id ), $id );
			$this->assertFileExists( __DIR__ . '/../../../../assets/logos/' . $id . '.svg' );
			$this->assertStringEndsWith( '/assets/logos/' . $id . '.svg', CheckoutMethods::default_icon( $id ) );
		}
		$this->assertSame( 'bitcoin', CheckoutMethods::default_label( 'bitcoin' ), 'an unknown method keeps its ID' );
	}

	/** The payment's payment_method is sent only as an SDK PayMethod: a method that isn't one would go unsent. */
	public function testEachMethodIsAPayMethodOfTheSdk(): void {
		foreach ( CheckoutMethods::ids() as $id ) {
			$method = PayMethod::tryFrom( $id );
			$this->assertNotNull( $method, $id );
			$this->assertNotSame( PayMethod::Unknown, $method, $id );
		}
	}

	public function testThePaymentPageOffersEveryWayByDefault(): void {
		$options = self::options( array() );

		$this->assertFalse( CheckoutMethods::choosing( $options ) );
		$this->assertSame( array(), CheckoutMethods::offered( $options ) );
	}

	/**
	 * @return iterable<string, array{string, list<string>}>
	 */
	public static function lists(): iterable {
		yield 'the shop\'s order' => array( '[{"id":"klarna"},{"id":"paypal"}]', array( 'klarna', 'paypal' ) );
		yield 'card is last wherever it was' => array( '[{"id":"card"},{"id":"paypal"},{"id":"klarna"}]', array( 'paypal', 'klarna', 'card' ) );
		yield 'an unknown method is dropped' => array( '[{"id":"bitcoin"},{"id":"paypal"}]', array( 'paypal' ) );
		yield 'once each' => array( '[{"id":"paypal"},{"id":"paypal"}]', array( 'paypal' ) );
		yield 'none' => array( '[]', array() );
		yield 'not JSON' => array( 'paypal', array() );
		yield 'odd rows' => array( '["paypal",null,{"label":"x"},{"id":7},{"id":"klarna","label":7,"icon":"x"}]', array( 'klarna' ) );
	}

	/**
	 * @param string       $saved The saved list.
	 * @param list<string> $want  The methods.
	 */
	#[DataProvider( 'lists' )]
	public function testTheSavedList( string $saved, array $want ): void {
		$this->assertSame( $want, self::configured( self::options( array( Options::METHOD_LIST => $saved ) ) ) );
	}

	public function testMethodsTickedInAnOlderVersionCarryOver(): void {
		$ticks = array(
			'method_card'   => 'yes',
			'method_paypal' => 'yes',
			'method_klarna' => 'no',
			'method_ideal'  => 'yes',
		);

		$this->assertSame( array( 'paypal', 'ideal', 'card' ), self::configured( self::options( $ticks ) ) );
		$this->assertSame( array(), self::configured( self::options( $ticks + array( Options::METHOD_LIST => '[]' ) ) ), 'until a list is saved' );
	}

	public function testWithNoneSavedThePaymentPageOffersEveryWay(): void {
		$options = self::showing( array() );

		$this->assertFalse( CheckoutMethods::choosing( $options ) );
		$this->assertTrue( CheckoutMethods::at_checkout( $options, 'EUR' ) );
	}

	public function testAnUnknownModeShowsNoMethods(): void {
		$this->assertFalse( CheckoutMethods::choosing( self::showing( array( 'paypal' ), array( Options::CHECKOUT_METHODS => 'every' ) ) ) );
	}

	/**
	 * @return iterable<string, array{string, list<string>}>
	 */
	public static function byCurrency(): iterable {
		yield 'euros' => array( 'EUR', array( 'paypal', 'multibanco', 'card' ) );
		yield 'won' => array( 'KRW', array( 'paypal', 'kakao_pay', 'card' ) );
		yield 'dollars' => array( 'usd', array( 'paypal', 'card' ) );
	}

	/**
	 * @param string       $currency The checkout's currency.
	 * @param list<string> $want     The methods shown.
	 */
	#[DataProvider( 'byCurrency' )]
	public function testOnlyMethodsPaidInTheCurrencyAreShown( string $currency, array $want ): void {
		$this->assertSame( $want, CheckoutMethods::offered( self::showing( array( 'card', 'paypal', 'kakao_pay', 'multibanco' ) ), $currency ) );
	}

	/**
	 * @return iterable<string, array{array<string, string>, bool}>
	 */
	public static function cardInline(): iterable {
		$inline = array( Options::INTEGRATION => 'inline' );
		yield 'redirect needs no public key' => array( array( Options::PUBLIC_KEY => '' ), true );
		yield 'inline' => array( $inline, true );
		yield 'inline with no public key' => array( $inline + array( Options::PUBLIC_KEY => '' ), false );
		yield 'inline on Lite is redirect' => array(
			$inline + array(
				Options::PUBLIC_KEY   => '',
				Options::ACCOUNT_MODE => 'lite',
			),
			true,
		);
	}

	/**
	 * @param array<string, string> $change The settings.
	 * @param bool                  $shown  Whether card is.
	 */
	#[DataProvider( 'cardInline' )]
	public function testCardIsShownOnlyWhenItCanBePaidWith( array $change, bool $shown ): void {
		$offered = CheckoutMethods::offered( self::showing( array( 'paypal', 'card' ), $change ), 'EUR' );

		$this->assertSame( $shown ? array( 'paypal', 'card' ) : array( 'paypal' ), $offered );
	}

	/**
	 * @return iterable<string, array{list<string>, array<string, string>, bool}>
	 */
	public static function cardFields(): iterable {
		$inline = array( Options::INTEGRATION => 'inline' );
		$one    = array( Options::CHECKOUT_METHODS => 'one' );
		yield 'inline, card shown' => array( array( 'paypal', 'card' ), $inline, true );
		yield 'inline, only card' => array( array( 'card' ), $inline, true );
		yield 'inline, card not shown' => array( array( 'paypal' ), $inline, false );
		yield 'inline, no methods shown' => array( array( 'paypal' ), $inline + $one, true );
		yield 'redirect' => array( array( 'card' ), array(), false );
		yield 'no public key' => array( array( 'card' ), $inline + array( Options::PUBLIC_KEY => '' ), false );
	}

	/**
	 * @param list<string>          $ids    The methods.
	 * @param array<string, string> $change The settings.
	 * @param bool                  $want   Whether the checkout has the card fields.
	 */
	#[DataProvider( 'cardFields' )]
	public function testTheCardFieldsShowWhenCardIsAWayToPay( array $ids, array $change, bool $want ): void {
		$this->assertSame( $want, CheckoutMethods::has_card_fields( self::showing( $ids, $change ), 'EUR' ) );
	}

	/**
	 * @return iterable<string, array{list<string>, array<string, string>, string, bool}>
	 */
	public static function atCheckout(): iterable {
		$inline_no_key = array(
			Options::INTEGRATION => 'inline',
			Options::PUBLIC_KEY  => '',
		);
		yield 'showing methods' => array( array( 'paypal' ), array(), 'EUR', true );
		yield 'none in this currency' => array( array( 'multibanco' ), array(), 'USD', false );
		yield 'off' => array( array( 'paypal' ), array( Options::ENABLED => 'no' ), 'EUR', false );
		yield 'not connected' => array( array( 'paypal' ), array( Options::SECRET_KEY => '' ), 'EUR', false );
		yield 'inline with no key, another method' => array( array( 'paypal', 'card' ), $inline_no_key, 'EUR', true );
		yield 'inline with no key, only card' => array( array( 'card' ), $inline_no_key, 'EUR', false );
		yield 'inline with no key, no methods shown' => array( array(), $inline_no_key, 'EUR', false );
	}

	/**
	 * @param list<string>          $ids      The methods.
	 * @param array<string, string> $change   The settings.
	 * @param string                $currency The currency.
	 * @param bool                  $want     Whether Routable is at checkout.
	 */
	#[DataProvider( 'atCheckout' )]
	public function testRoutableIsAtCheckoutWithAWayToPay( array $ids, array $change, string $currency, bool $want ): void {
		$this->assertSame( $want, CheckoutMethods::at_checkout( self::showing( $ids, $change ), $currency ) );
	}

	public function testTheOnlyMethod(): void {
		$this->assertSame( 'paypal', CheckoutMethods::only( self::showing( array( 'paypal' ) ), 'EUR' ) );
		$this->assertSame( 'paypal', CheckoutMethods::only( self::showing( array( 'paypal', 'multibanco' ) ), 'USD' ), 'the only one in dollars' );
		$this->assertNull( CheckoutMethods::only( self::showing( array( 'card' ) ), 'EUR' ), 'card keeps the shop\'s label' );
		$this->assertNull( CheckoutMethods::only( self::showing( array( 'paypal', 'card' ) ), 'EUR' ) );
	}

	public function testCardIsPickedAlreadyElseTheFirst(): void {
		$this->assertSame( 'card', CheckoutMethods::preselected( array( 'paypal', 'card' ) ) );
		$this->assertSame( 'klarna', CheckoutMethods::preselected( array( 'klarna', 'paypal' ) ) );
		$this->assertSame( '', CheckoutMethods::preselected( array() ) );
	}

	public function testWhatACheckoutShowsOfEach(): void {
		$options = self::showing(
			array(
				array(
					'id'    => 'paypal',
					'label' => 'Pay with PayPal',
					'icon'  => 7,
				),
				array(
					'id'   => 'multibanco',
					'icon' => 404,
				),
				array( 'id' => 'crypto' ),
				array( 'id' => 'card' ),
			)
		);
		$logos   = 'https://shop.example/wp-content/plugins/wp-routable/assets/logos/';

		$this->assertSame(
			array(
				array(
					'id'          => 'paypal',
					'label'       => 'Pay with PayPal',
					'icon'        => 'https://shop.example/pp.png',
					'description' => 'You\'ll be taken to Pay with PayPal to pay.',
				),
				array(
					'id'          => 'multibanco',
					'label'       => 'Multibanco',
					'icon'        => $logos . 'multibanco.svg',
					'description' => 'You\'ll get the details to pay with Multibanco after placing your order.',
				),
				array(
					'id'          => 'crypto',
					'label'       => 'Crypto',
					'icon'        => $logos . 'crypto.svg',
					'description' => 'You\'ll be taken to the payment page to pay with crypto.',
				),
				array(
					'id'          => 'card',
					'label'       => 'Card',
					'icon'        => $logos . 'card.svg',
					'description' => 'You\'ll be taken to the payment page to pay by card.',
				),
			),
			CheckoutMethods::to_show( $options, 'EUR' )
		);
	}

	public function testWhatTheFormPostedIsSaved(): void {
		$posted = array(
			'ids'   => array( 'card', 'paypal', 'klarna', 'bitcoin' ),
			'order' => array( 'klarna', 'trustly', 'paypal', 'card' ),
			'label' => array(
				'klarna'  => ' <b>Pay in 3</b> ',
				'paypal'  => 'PayPal',
				'trustly' => 'Bank',
			),
			'icon'  => array(
				'klarna' => '7',
				'paypal' => '9',
				'card'   => '8',
			),
		);

		$this->assertSame(
			array(
				array( 'klarna', 'Pay in 3', 7 ),
				array( 'paypal', '', 0 ), // Its own name, and a PDF.
				array( 'card', '', 8 ),
			),
			array_map(
				static fn ( $m ): array => array( $m->id, $m->label, $m->icon ),
				MethodList::parse( MethodList::from_post( $posted ) )
			)
		);
	}

	/**
	 * @return iterable<string, array{mixed}>
	 */
	public static function nothingPosted(): iterable {
		yield 'nothing' => array( null );
		yield 'a string' => array( 'paypal' );
		yield 'none picked' => array( array( 'order' => array( 'paypal' ) ) );
		yield 'odd values' => array(
			array(
				'ids'   => 'paypal',
				'order' => array( array( 'paypal' ) ),
				'label' => 'x',
			),
		);
	}

	#[DataProvider( 'nothingPosted' )]
	public function testNoMethodsPicked( mixed $posted ): void {
		$this->assertSame( '[]', MethodList::from_post( $posted ) );
	}

	public function testAPickedMethodWithNoPlaceInTheOrderGoesLast(): void {
		$posted = array(
			'ids'   => array( 'paypal', 'klarna' ),
			'order' => array( 'klarna' ),
		);

		$this->assertSame( array( 'klarna', 'paypal' ), array_column( MethodList::parse( MethodList::from_post( $posted ) ), 'id' ) );
	}

	public function testALongLabelIsCut(): void {
		$posted = array(
			'ids'   => array( 'paypal' ),
			'label' => array( 'paypal' => str_repeat( 'é', 80 ) ),
		);

		$this->assertSame( str_repeat( 'é', 60 ), MethodList::parse( MethodList::from_post( $posted ) )[0]->label );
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
}
