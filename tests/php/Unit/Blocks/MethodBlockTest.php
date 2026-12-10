<?php
/**
 * Tests for the Checkout block's payment method of each method besides card, and Card's while the shop chooses methods.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Blocks;

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Blocks\MethodBlock;
use Routable\Woo\Blocks\PaymentMethod;
use Routable\Woo\Frontend\Assets;
use Routable\Woo\Plugin;
use Routable\Woo\Services;
use Routable\Woo\Settings\Method;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;

final class MethodBlockTest extends TestCase {

	private const CHOOSING = array(
		Options::ENABLED          => 'yes',
		Options::ENDPOINT         => 'https://api.example.com',
		Options::SECRET_KEY       => 'sk_test_topsecretkey',
		Options::ACCOUNT_ID       => 'acct_1',
		Options::CHECKOUT_METHODS => 'choose',
	);

	/**
	 * Script handles registered.
	 *
	 * @var list<string>
	 */
	private array $registered = array();

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'determine_locale' )->justReturn( 'en_US' );
		Functions\when( 'plugin_dir_path' )->justReturn( '/nowhere/wp-routable/' );
		Functions\when( 'plugin_dir_url' )->justReturn( 'https://shop.example/wp-content/plugins/wp-routable/' );
		Functions\when( 'register_activation_hook' )->justReturn( null );
		Functions\when( 'register_deactivation_hook' )->justReturn( null );
		Plugin::boot( '/nowhere/wp-routable/wp-routable.php' );
		Functions\when( 'wp_script_is' )->alias( fn( string $handle ) => in_array( $handle, $this->registered, true ) );
		Functions\when( 'wp_register_script' )->alias(
			function ( string $handle ): bool {
				$this->registered[] = $handle;
				return true;
			}
		);
		Functions\when( 'wp_style_is' )->justReturn( false );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_style_add_data' )->justReturn( true );
		Functions\when( 'wp_set_script_translations' )->justReturn( true );
		$this->registered = array();
		$this->currency   = 'EUR';
		Functions\when( 'get_query_var' )->justReturn( '' );
		Functions\when( 'get_woocommerce_currency' )->alias( fn (): string => $this->currency );
	}

	/** The shop's currency, as get_woocommerce_currency() answers. */
	private string $currency = 'EUR';

	/**
	 * A method's block over saved settings.
	 *
	 * @param string                $method   The method.
	 * @param array<string, string> $settings Saved settings.
	 */
	private function block( string $method, array $settings ): MethodBlock {
		Functions\when( 'get_option' )->justReturn( $settings );
		$services = new Services();
		$block    = new MethodBlock( $method, $services->options(), new Assets( $services ) );
		$block->initialize();

		return $block;
	}

	/**
	 * @return iterable<string, array{string, string, string}>
	 */
	public static function methods(): iterable {
		yield 'paypal' => array( 'paypal', 'routable_paypal', 'PayPal' );
		yield 'klarna' => array( 'klarna', 'routable_klarna', 'Klarna' );
		yield 'ideal' => array( 'ideal', 'routable_ideal', 'iDEAL | Wero' );
		yield 'trustly' => array( 'trustly', 'routable_trustly', 'Trustly' );
		yield 'afterpay' => array( 'afterpay', 'routable_afterpay', 'Afterpay / Clearpay' );
		yield 'affirm' => array( 'affirm', 'routable_affirm', 'Affirm' );
		yield 'amazon_pay' => array( 'amazon_pay', 'routable_amazon_pay', 'Amazon Pay' );
		yield 'cashapp' => array( 'cashapp', 'routable_cashapp', 'Cash App Pay' );
		yield 'kakao_pay' => array( 'kakao_pay', 'routable_kakao_pay', 'Kakao Pay' );
		yield 'multibanco' => array( 'multibanco', 'routable_multibanco', 'Multibanco' );
		yield 'crypto' => array( 'crypto', 'routable_crypto', 'Crypto' );
	}

	#[DataProvider( 'methods' )]
	public function testItsNameAndData( string $method, string $name, string $title ): void {
		$this->currency = Method::find( $method )?->currencies[0] ?? 'EUR';
		$block          = $this->block( $method, self::CHOOSING + array( 'method_' . $method => 'yes' ) );

		$this->assertSame( $name, $block->get_name() );
		$this->assertTrue( $block->is_active() );
		$data = $block->get_payment_method_data();
		$this->assertSame( $title, $data['title'] );
		$this->assertStringContainsStringIgnoringCase( $title, $data['description'] );
		$this->assertSame( 'https://shop.example/wp-content/plugins/wp-routable/assets/logos/' . $method . '.svg', $data['logo'] );
		$this->assertSame( array( 'products', 'refunds' ), $data['supports'] );
		$this->assertSame( array( Assets::BLOCKS ), $block->get_payment_method_script_handles() );
		$this->assertContains( Assets::BLOCKS, $this->registered );
	}

	public function testItsDataHasNoSecrets(): void {
		$data = $this->block( 'paypal', self::CHOOSING + array( 'method_paypal' => 'yes' ) )->get_payment_method_data();

		$json = (string) json_encode( $data );
		$this->assertStringNotContainsString( 'sk_test', $json );
		$this->assertStringNotContainsString( 'api.example.com', $json );
	}

	/**
	 * @return iterable<string, array{array<string, string>, bool}>
	 */
	public static function activity(): iterable {
		yield 'ticked while choosing' => array( self::CHOOSING + array( 'method_paypal' => 'yes' ), true );
		yield 'not ticked' => array( self::CHOOSING, false );
		yield 'one option' => array(
			array(
				Options::CHECKOUT_METHODS => 'one',
				'method_paypal'           => 'yes',
			) + self::CHOOSING,
			false,
		);
		yield 'Routable off' => array(
			array(
				Options::ENABLED => 'no',
				'method_paypal'  => 'yes',
			) + self::CHOOSING,
			false,
		);
		yield 'not connected' => array(
			array(
				Options::ACCOUNT_ID => '',
				'method_paypal'     => 'yes',
			) + self::CHOOSING,
			false,
		);
	}

	/**
	 * @param array<string, string> $settings Saved settings.
	 * @param bool                  $active   Whether it's at checkout.
	 */
	#[DataProvider( 'activity' )]
	public function testActiveAsItsGatewayIsAvailable( array $settings, bool $active ): void {
		$this->assertSame( $active, $this->block( 'paypal', $settings )->is_active() );
	}

	/**
	 * @return iterable<string, array{string, string, bool}>
	 */
	public static function currencies(): iterable {
		yield 'Multibanco in a euro shop' => array( 'multibanco', 'EUR', true );
		yield 'Multibanco in a dollar shop' => array( 'multibanco', 'USD', false );
		yield 'Kakao Pay in a won shop' => array( 'kakao_pay', 'KRW', true );
		yield 'Kakao Pay in a euro shop' => array( 'kakao_pay', 'EUR', false );
		yield 'Klarna in a won shop' => array( 'klarna', 'KRW', true );
	}

	#[DataProvider( 'currencies' )]
	public function testActiveOnlyInACurrencyTheMethodIsPaidIn( string $method, string $currency, bool $active ): void {
		$this->currency = $currency;

		$this->assertSame( $active, $this->block( $method, self::CHOOSING + array( 'method_' . $method => 'yes' ) )->is_active() );
	}

	public function testAMethodPaidLaterSaysTheCustomerGetsTheDetails(): void {
		$data = $this->block( 'multibanco', self::CHOOSING + array( 'method_multibanco' => 'yes' ) )->get_payment_method_data();

		$this->assertSame( 'You\'ll get the details to pay with Multibanco after placing your order.', $data['description'] );
	}

	public function testANameThatIsntAMethodIsRefused(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->block( 'card', self::CHOOSING );
	}

	/**
	 * @return iterable<string, array{array<string, string>, bool}>
	 */
	public static function cardActivity(): iterable {
		yield 'one option' => array( array( Options::CHECKOUT_METHODS => 'one' ) + self::CHOOSING, true );
		yield 'choosing, card ticked' => array( self::CHOOSING + array( 'method_card' => 'yes' ), true );
		yield 'choosing, card not ticked' => array( self::CHOOSING + array( 'method_paypal' => 'yes' ), false );
	}

	/**
	 * @param array<string, string> $settings Saved settings.
	 * @param bool                  $active   Whether Card's block is at checkout.
	 */
	#[DataProvider( 'cardActivity' )]
	public function testTheRoutableBlockIsCardWhileChoosing( array $settings, bool $active ): void {
		Functions\when( 'get_option' )->justReturn( $settings );
		$services = new Services();

		$this->assertSame( $active, ( new PaymentMethod( $services->options(), new Assets( $services ) ) )->is_active() );
	}

	public function testThePluginRegistersCardAndEveryMethodsBlock(): void {
		Functions\when( 'get_option' )->justReturn( self::CHOOSING );
		$registry = new PaymentMethodRegistry();

		Plugin::instance()->register_blocks( $registry );

		$this->assertSame(
			array( 'routable', 'routable_paypal', 'routable_klarna', 'routable_afterpay', 'routable_affirm', 'routable_amazon_pay', 'routable_cashapp', 'routable_kakao_pay', 'routable_ideal', 'routable_bancontact', 'routable_p24', 'routable_trustly', 'routable_multibanco', 'routable_crypto' ),
			array_keys( $registry->get_all_registered() )
		);
	}
}
