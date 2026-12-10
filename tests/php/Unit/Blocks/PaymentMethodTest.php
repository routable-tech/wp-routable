<?php
/**
 * Tests for the Checkout block's payment method.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Blocks;

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Blocks\PaymentMethod;
use Routable\Woo\Frontend\Assets;
use Routable\Woo\Plugin;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;

final class PaymentMethodTest extends TestCase {

	private const PUBLIC_KEY = 'pk_test_abcdefghijklmnopqrstuvwxyz012345';

	private const INLINE = array(
		Options::ENABLED        => 'yes',
		Options::TITLE          => 'Card &amp; more',
		Options::DESCRIPTION    => 'Pay by card.',
		Options::ENDPOINT       => 'https://api.example.com',
		Options::SECRET_KEY     => 'sk_test_topsecretkey',
		Options::PUBLIC_KEY     => self::PUBLIC_KEY,
		Options::ACCOUNT_ID     => 'acct_1',
		Options::ACCOUNT_MODE   => 'pro',
		Options::INTEGRATION    => 'inline',
		Options::WEBHOOK_SECRET => 'whsec_topsecretwebhook',
	);

	/**
	 * Script handles registered.
	 *
	 * @var list<string>
	 */
	private array $registered = array();

	/**
	 * Whether the page is the checkout.
	 */
	private bool $on_checkout = false;

	/**
	 * Whether the page is a checkout endpoint, like the order pay page.
	 */
	private bool $on_endpoint = false;

	/**
	 * The notices in the WooCommerce session.
	 *
	 * @var array<string, list<array{notice: string, data: array<mixed>}>>
	 */
	private array $session_notices = array();

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\when( 'determine_locale' )->justReturn( 'en_US' );
		Functions\when( 'plugin_dir_path' )->justReturn( '/nowhere/wp-routable/' );
		Functions\when( 'plugin_dir_url' )->justReturn( 'https://shop.example/wp-content/plugins/wp-routable/' );
		Functions\when( 'register_activation_hook' )->justReturn( null );
		Functions\when( 'register_deactivation_hook' )->justReturn( null );
		Plugin::boot( '/nowhere/wp-routable/wp-routable.php' );

		Functions\when( 'wp_script_is' )->alias( fn( string $handle ) => in_array( $handle, $this->registered, true ) );
		Functions\when( 'wp_style_is' )->justReturn( false );
		Functions\when( 'wp_register_script' )->alias(
			function ( string $handle ): bool {
				$this->registered[] = $handle;
				return true;
			}
		);
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_style_add_data' )->justReturn( true );
		Functions\when( 'wp_set_script_translations' )->justReturn( true );
		Functions\when( 'wp_kses_post' )->alias( static fn( string $text ) => str_replace( '<script>', '', $text ) );
		Functions\when( 'wptexturize' )->returnArg();
		Functions\when( 'wpautop' )->alias( static fn( string $text ) => '<p>' . $text . '</p>' );
		Functions\when( 'is_checkout' )->alias( fn(): bool => $this->on_checkout );
		Functions\when( 'is_wc_endpoint_url' )->alias( fn(): bool => $this->on_endpoint );
		Functions\when( 'wc_get_notices' )->alias( fn(): array => $this->session_notices );
		Functions\when( 'wc_set_notices' )->alias(
			function ( array $notices ): void {
				$this->session_notices = $notices;
			}
		);
		$this->on_checkout     = false;
		$this->on_endpoint     = false;
		$this->session_notices = array();
	}

	/**
	 * The payment method over the given saved settings, initialised.
	 *
	 * @param array<string, string> $settings Saved settings.
	 */
	private function method( array $settings ): PaymentMethod {
		Functions\when( 'get_option' )->justReturn( $settings );
		$services = new Services();
		$method   = new PaymentMethod( $services->options(), new Assets( $services ) );
		$method->initialize();

		return $method;
	}

	public function testTheBlockGetsTheChosenLogosAndTheirPosition(): void {
		$data = $this->method(
			array_merge(
				self::INLINE,
				array(
					Options::PAYMENT_LOGOS => 'visa',
					Options::LOGO_POSITION => 'before',
				)
			)
		)->get_payment_method_data();

		$this->assertSame(
			array(
				array(
					'id'    => 'visa',
					'label' => 'Visa',
					'url'   => 'https://shop.example/wp-content/plugins/wp-routable/assets/logos/visa.svg',
				),
			),
			$data['logos']
		);
		$this->assertSame( 'before', $data['logoPosition'] );
	}

	public function testTheBlockGetsNoLogosByDefault(): void {
		$data = $this->method( self::INLINE )->get_payment_method_data();

		$this->assertSame( array(), $data['logos'] );
		$this->assertSame( 'after', $data['logoPosition'] );
	}

	public function testItIsNamedAfterTheGateway(): void {
		$this->assertSame( 'routable', $this->method( array() )->get_name() );
	}

	public function testItRegistersWithTheBlocksRegistry(): void {
		$registry = new PaymentMethodRegistry();

		$this->assertTrue( $registry->register( $this->method( array() ) ) );
		$this->assertTrue( $registry->is_registered( 'routable' ) );
	}

	/**
	 * When the method shows in the Checkout block.
	 *
	 * @return array<string, array{array<string, string>, bool}>
	 */
	public static function activeCases(): array {
		$redirect = array_merge( self::INLINE, array( Options::INTEGRATION => 'redirect' ) );

		return array(
			'inline'                        => array( self::INLINE, true ),
			'redirect'                      => array( $redirect, true ),
			'redirect without a public key' => array( array_merge( $redirect, array( Options::PUBLIC_KEY => '' ) ), true ),
			'lite falls back to redirect'   => array(
				array_merge(
					self::INLINE,
					array(
						Options::ACCOUNT_MODE => 'lite',
						Options::PUBLIC_KEY   => '',
					)
				),
				true,
			),
			'inline without a public key'   => array( array_merge( self::INLINE, array( Options::PUBLIC_KEY => '' ) ), false ),
			'disabled'                      => array( array_merge( self::INLINE, array( Options::ENABLED => 'no' ) ), false ),
			'no secret key'                 => array( array_merge( self::INLINE, array( Options::SECRET_KEY => '' ) ), false ),
			'no account'                    => array( array_merge( self::INLINE, array( Options::ACCOUNT_ID => '' ) ), false ),
			'nothing saved'                 => array( array(), false ),
		);
	}

	/**
	 * Active only when enabled, connected and (inline) with a public key, as the gateway's is_available().
	 *
	 * @param array<string, string> $settings Saved settings.
	 * @param bool                  $active   Expected.
	 */
	#[DataProvider( 'activeCases' )]
	public function testIsActive( array $settings, bool $active ): void {
		$this->assertSame( $active, $this->method( $settings )->is_active() );
	}

	public function testTheScriptHandleIsRegisteredWhenAsked(): void {
		$handles = $this->method( self::INLINE )->get_payment_method_script_handles();

		$this->assertSame( array( Assets::BLOCKS ), $handles );
		$this->assertContains( Assets::BLOCKS, $this->registered );
		$this->assertContains( Assets::ELEMENTS, $this->registered );
	}

	public function testItSupportsProductsAndRefunds(): void {
		$this->assertSame( array( 'products', 'refunds' ), $this->method( array() )->get_supported_features() );
	}

	public function testInlineDataIsTheCheckoutDataPlusTitleDescriptionAndFeatures(): void {
		$method = $this->method( self::INLINE );
		$assets = new Assets( new Services() );

		$data = $method->get_payment_method_data();

		$this->assertSame(
			array_merge(
				$assets->checkout_data(),
				array(
					'title'           => 'Card &amp; more',
					'description'     => 'Pay by card.',
					'descriptionHtml' => '<p>Pay by card.</p>',
					'logos'           => array(),
					'logoPosition'    => 'after',
					'methods'         => array(),
					'methodField'     => 'routable_method',
					'preselected'     => '',
					'supports'        => array( 'products', 'refunds' ),
					'notices'         => array(),
				)
			),
			$data
		);
		$this->assertSame( 'inline', $data['integration'] );
		$this->assertSame( self::PUBLIC_KEY, $data['publicKey'] );
	}

	public function testAnEmptyTitleGetsTheDefault(): void {
		$data = $this->method( array_merge( self::INLINE, array( Options::TITLE => '' ) ) )->get_payment_method_data();

		$this->assertSame( 'Online Card Payment', $data['title'] );
	}

	public function testABlankTitleGetsTheSameDefaultAsTheClassicCheckout(): void {
		$data = $this->method( array_merge( self::INLINE, array( Options::TITLE => '  ' ) ) )->get_payment_method_data();

		$this->assertSame( \Routable\Woo\Settings\FormFields::default_title(), $data['title'] );
	}

	public function testTheDescriptionHtmlIsTheClassicCheckoutsSanitisedHtml(): void {
		$settings = array_merge( self::INLINE, array( Options::DESCRIPTION => 'See <a href="https://shop.example/terms/">terms</a><script>x</script>' ) );

		$data = $this->method( $settings )->get_payment_method_data();

		$this->assertSame( '<p>See <a href="https://shop.example/terms/">terms</a>x</script></p>', $data['descriptionHtml'] );
	}

	public function testNoDescriptionIsNoHtml(): void {
		$data = $this->method( array_merge( self::INLINE, array( Options::DESCRIPTION => '' ) ) )->get_payment_method_data();

		$this->assertSame( '', $data['descriptionHtml'] );
	}

	public function testRedirectDataHasNoPublicKey(): void {
		$data = $this->method( array_merge( self::INLINE, array( Options::INTEGRATION => 'redirect' ) ) )->get_payment_method_data();

		$this->assertSame( 'redirect', $data['integration'] );
		$this->assertArrayNotHasKey( 'publicKey', $data );
	}

	public function testNoSecretReachesTheBlock(): void {
		$json = (string) json_encode( $this->method( self::INLINE )->get_payment_method_data() );

		$this->assertStringNotContainsString( 'sk_test_topsecretkey', $json );
		$this->assertStringNotContainsString( 'whsec_topsecretwebhook', $json );
	}

	public function testTheCheckoutPageTakesTheErrorsWaitingInTheSession(): void {
		$this->on_checkout     = true;
		$this->session_notices = array(
			'error'   => array(
				array(
					'notice' => 'Your bank couldn&#039;t verify this payment.',
					'data'   => array(),
				),
			),
			'success' => array(
				array(
					'notice' => 'Added to your cart.',
					'data'   => array(),
				),
			),
		);

		$data = $this->method( self::INLINE )->get_payment_method_data();

		$this->assertSame( array( 'Your bank couldn&#039;t verify this payment.' ), $data['notices'] );
		$this->assertArrayNotHasKey( 'error', $this->session_notices, 'A notice left in the session stops the next Place order before the gateway runs.' );
		$this->assertArrayHasKey( 'success', $this->session_notices );
	}

	/**
	 * Pages where the errors must stay in the session.
	 *
	 * @return array<string, array{bool, bool}>
	 */
	public static function pagesThatLeaveTheErrors(): array {
		return array(
			'the cart'                              => array( false, false ),
			'the order pay page, which prints them' => array( true, true ),
		);
	}

	#[DataProvider( 'pagesThatLeaveTheErrors' )]
	public function testOtherPagesLeaveTheErrors( bool $checkout, bool $endpoint ): void {
		$this->on_checkout     = $checkout;
		$this->on_endpoint     = $endpoint;
		$errors                = array(
			'error' => array(
				array(
					'notice' => 'Declined.',
					'data'   => array(),
				),
			),
		);
		$this->session_notices = $errors;

		$data = $this->method( self::INLINE )->get_payment_method_data();

		$this->assertSame( array(), $data['notices'] );
		$this->assertSame( $errors, $this->session_notices );
	}

	public function testNoErrorsLeaveTheSessionAlone(): void {
		$this->on_checkout = true;
		Functions\expect( 'wc_set_notices' )->never();

		$this->assertSame( array(), $this->method( self::INLINE )->get_payment_method_data()['notices'] );
	}
}
