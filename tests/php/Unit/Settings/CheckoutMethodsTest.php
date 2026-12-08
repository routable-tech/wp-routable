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
		$this->assertSame( array( 'card', 'paypal', 'klarna', 'ideal', 'bancontact', 'p24', 'trustly' ), CheckoutMethods::ids() );
		$this->assertSame( 'Card', CheckoutMethods::label( 'card' ) );
		$this->assertSame( 'PayPal', CheckoutMethods::label( 'paypal' ) );
		$this->assertSame( 'iDEAL | Wero', CheckoutMethods::label( 'ideal' ) );
		$this->assertSame( 'P24', CheckoutMethods::label( 'p24' ) );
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
			array_fill_keys( array( 'method_card', 'method_paypal', 'method_klarna', 'method_ideal', 'method_bancontact', 'method_p24', 'method_trustly' ), 'yes' ),
			array( 'card', 'paypal', 'klarna', 'ideal', 'bancontact', 'p24', 'trustly' ),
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
		yield 'routable_card (card is routable)' => array( 'routable_card', false );
		yield 'routable_crypto (no such method)' => array( 'routable_crypto', false );
		yield 'another plugin' => array( 'stripe', false );
		yield 'a prefix only' => array( 'routable_', false );
		yield 'empty' => array( '', false );
	}

	#[DataProvider( 'gatewayIds' )]
	public function testWhichGatewaysAreRoutables( string $id, bool $ours ): void {
		$this->assertSame( $ours, Plugin::is_gateway( $id ) );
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
