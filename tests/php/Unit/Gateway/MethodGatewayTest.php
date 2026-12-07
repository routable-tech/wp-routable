<?php
/**
 * Tests for the gateways of the methods besides card, and the Routable gateway as Card, when the shop chooses methods.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Gateway;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Gateway\Gateway;
use Routable\Woo\Gateway\MethodGateway;
use Routable\Woo\Plugin;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Unit\Admin\AdminTestCase;

final class MethodGatewayTest extends AdminTestCase {

	/** A connected shop, enabled, choosing methods. */
	private const CHOOSING = array(
		Options::ENABLED          => 'yes',
		Options::ENDPOINT         => self::ENDPOINT,
		Options::SECRET_KEY       => self::SECRET,
		Options::ACCOUNT_ID       => 'acct_1',
		Options::CHECKOUT_METHODS => 'choose',
	);

	/**
	 * Saves settings.
	 *
	 * @param array<string, string> $settings Saved settings.
	 */
	private function settings( array $settings ): void {
		$this->store[ Options::OPTION ] = $settings;
	}

	/**
	 * @return iterable<string, array{string, string, string}>
	 */
	public static function methods(): iterable {
		yield 'paypal' => array( 'paypal', 'routable_paypal', 'PayPal' );
		yield 'klarna' => array( 'klarna', 'routable_klarna', 'Klarna' );
		yield 'ideal' => array( 'ideal', 'routable_ideal', 'iDEAL | Wero' );
		yield 'bancontact' => array( 'bancontact', 'routable_bancontact', 'Bancontact' );
		yield 'p24' => array( 'p24', 'routable_p24', 'P24' );
		yield 'trustly' => array( 'trustly', 'routable_trustly', 'Trustly' );
	}

	#[DataProvider( 'methods' )]
	public function testItsIdTitleAndIcon( string $method, string $id, string $title ): void {
		$this->settings( self::CHOOSING );
		$gateway = new MethodGateway( $method );

		$this->assertSame( $id, $gateway->id );
		$this->assertSame( $title, $gateway->get_title() );
		$this->assertSame( $method, $gateway->checkout_method() );
		$this->assertFalse( $gateway->has_fields() );
		$this->assertTrue( $gateway->supports( 'refunds' ) );
		$icon = $gateway->get_icon();
		$this->assertStringContainsString( 'assets/logos/' . $method . '.svg', $icon );
		$this->assertStringContainsString( 'alt="' . $title . '"', $icon );
		$this->assertStringContainsString( $title, $gateway->get_description() );
	}

	public function testANameThatIsntAMethodIsRefused(): void {
		$this->expectException( \InvalidArgumentException::class );
		new MethodGateway( 'card' );
	}

	/**
	 * @return iterable<string, array{array<string, string>, bool}>
	 */
	public static function availability(): iterable {
		yield 'ticked, choosing' => array( self::CHOOSING + array( 'method_paypal' => 'yes' ), true );
		yield 'not ticked' => array( self::CHOOSING, false );
		yield 'ticked, one option' => array(
			array(
				Options::CHECKOUT_METHODS => 'one',
				'method_paypal'           => 'yes',
			) + self::CHOOSING,
			false,
		);
		yield 'ticked, Routable off' => array(
			array(
				Options::ENABLED => 'no',
				'method_paypal'  => 'yes',
			) + self::CHOOSING,
			false,
		);
		yield 'ticked, not connected' => array(
			array(
				Options::SECRET_KEY => '',
				'method_paypal'     => 'yes',
			) + self::CHOOSING,
			false,
		);
		yield 'ticked, cards inline: still by redirect' => array(
			array(
				Options::INTEGRATION => 'inline',
				'method_paypal'      => 'yes',
			) + self::CHOOSING,
			true,
		);
	}

	/**
	 * @param array<string, string> $settings Saved settings.
	 * @param bool                  $shown    Whether PayPal is at checkout.
	 */
	#[DataProvider( 'availability' )]
	public function testItsAtCheckoutWhenTickedWhileChoosing( array $settings, bool $shown ): void {
		$this->settings( $settings );

		$this->assertSame( $shown, ( new MethodGateway( 'paypal' ) )->is_available() );
	}

	public function testWooCommercesSwitchTicksItInRoutablesSettings(): void {
		$this->settings( self::CHOOSING );
		$gateway = new MethodGateway( 'klarna' );

		$gateway->update_option( 'enabled', 'yes' );
		$this->assertSame( 'yes', $this->store[ Options::OPTION ]['method_klarna'] );
		$this->assertSame( 'yes', $this->store[ Options::OPTION ][ Options::ENABLED ], 'Routable itself left as it was' );
		$this->assertTrue( ( new MethodGateway( 'klarna' ) )->is_available() );

		$gateway->update_option( 'enabled', 'no' );
		$this->assertSame( 'no', $this->store[ Options::OPTION ]['method_klarna'] );
		$this->assertArrayNotHasKey( 'woocommerce_routable_klarna_settings', $this->store, 'no settings of its own' );
	}

	public function testItsSettingsAreRoutables(): void {
		$this->settings( self::CHOOSING + array( Options::ROUTING_PROFILE => 'rp_eu' ) );

		$this->assertSame( Options::OPTION, ( new MethodGateway( 'paypal' ) )->get_option_key() );
	}

	// The Routable gateway: one option, or Card.

	/**
	 * @return iterable<string, array{array<string, string>, bool, string}>
	 */
	public static function routable(): iterable {
		$connected = array(
			Options::ENABLED    => 'yes',
			Options::ENDPOINT   => self::ENDPOINT,
			Options::SECRET_KEY => self::SECRET,
			Options::ACCOUNT_ID => 'acct_1',
		);
		yield 'one option' => array( $connected, true, '' );
		yield 'choosing, card ticked' => array(
			$connected + array(
				Options::CHECKOUT_METHODS => 'choose',
				'method_card'             => 'yes',
			),
			true,
			'card',
		);
		yield 'choosing, card not ticked' => array(
			$connected + array(
				Options::CHECKOUT_METHODS => 'choose',
				'method_paypal'           => 'yes',
			),
			false,
			'card',
		);
	}

	/**
	 * @param array<string, string> $settings Saved settings.
	 * @param bool                  $shown    Whether it's at checkout.
	 * @param string                $method   What it pays with.
	 */
	#[DataProvider( 'routable' )]
	public function testTheRoutableGatewayIsCardWhileChoosing( array $settings, bool $shown, string $method ): void {
		$this->settings( $settings );
		$gateway = new Gateway();

		$this->assertSame( Plugin::GATEWAY_ID, $gateway->id );
		$this->assertSame( $shown, $gateway->is_available() );
		$this->assertSame( $method, $gateway->checkout_method() );
	}

	public function testEveryMethodBesidesCardHasAGateway(): void {
		$ids = array_map( static fn ( string $m ): string => CheckoutMethods::gateway_id( $m ), array_values( array_diff( CheckoutMethods::ids(), array( 'card' ) ) ) );

		foreach ( $ids as $id ) {
			$this->assertTrue( Plugin::is_gateway( $id ), $id );
		}
		$this->assertSame( array( 'routable_paypal', 'routable_klarna', 'routable_ideal', 'routable_bancontact', 'routable_p24', 'routable_trustly' ), $ids );
	}
}
