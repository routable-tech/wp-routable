<?php
/**
 * Tests for the plugin's bootstrap: which hooks it adds, and when.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Gateway\Gateway;
use Routable\Woo\Gateway\MethodGateway;
use Routable\Woo\Plugin;
use Routable\Woo\Tests\TestCase;

final class PluginTest extends TestCase {

	private const FILE = '/var/www/wp-content/plugins/wp-routable/wp-routable.php';

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'plugin_basename' )->justReturn( 'wp-routable/wp-routable.php' );
		Functions\when( 'plugin_dir_path' )->justReturn( '/var/www/wp-content/plugins/wp-routable/' );
		Functions\when( 'plugin_dir_url' )->justReturn( 'https://shop.example/wp-content/plugins/wp-routable/' );
	}

	/**
	 * Boots with the activation hooks stubbed (only testBootAddsTheEarlyHooksOnly checks them).
	 */
	private function boot(): Plugin {
		Functions\when( 'register_activation_hook' )->justReturn( null );
		Functions\when( 'register_deactivation_hook' )->justReturn( null );

		return Plugin::boot( self::FILE );
	}

	public function testBootAddsTheEarlyHooksOnly(): void {
		Functions\expect( 'register_activation_hook' )->once()->with( self::FILE, array( Plugin::class, 'activate' ) );
		Functions\expect( 'register_deactivation_hook' )->once()->with( self::FILE, array( Plugin::class, 'deactivate' ) );

		$plugin = Plugin::boot( self::FILE );

		$this->assertSame( $plugin, Plugin::instance() );
		$this->assertNotFalse( has_action( 'before_woocommerce_init', array( $plugin, 'declare_compatibility' ) ) );
		$this->assertNotFalse( has_action( 'plugins_loaded', array( $plugin, 'init' ) ) );
		$this->assertFalse( has_filter( 'woocommerce_payment_gateways' ) );
	}

	public function testPathsAndUrlsHangOffThePluginFile(): void {
		$plugin = $this->boot();

		$this->assertSame( self::FILE, $plugin->file() );
		$this->assertSame( 'wp-routable/wp-routable.php', $plugin->basename() );
		$this->assertSame( '/var/www/wp-content/plugins/wp-routable/templates/confirm.php', $plugin->path( 'templates/confirm.php' ) );
		$this->assertSame( 'https://shop.example/wp-content/plugins/wp-routable/build/blocks.js', $plugin->url( '/build/blocks.js' ) );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function urls(): array {
		return array(
			'a file'                        => array( 'https://shop.example/wp-content/plugins/wp-routable/', 'build/blocks.js', 'https://shop.example/wp-content/plugins/wp-routable/build/blocks.js' ),
			'a leading slash'               => array( 'https://shop.example/wp-content/plugins/wp-routable/', '/build/blocks.js', 'https://shop.example/wp-content/plugins/wp-routable/build/blocks.js' ),
			'the folder'                    => array( 'https://shop.example/wp-content/plugins/wp-routable/', '', 'https://shop.example/wp-content/plugins/wp-routable/' ),
			'WordPress gives no folder URL' => array( '', 'build/blocks.js', '/build/blocks.js' ),
			'no folder URL and no file'     => array( '', '', '/' ),
		);
	}

	#[DataProvider( 'urls' )]
	public function testAUrlIsNeverEmpty( string $folder, string $relative, string $want ): void {
		$plugin = $this->boot();
		Functions\when( 'plugin_dir_url' )->justReturn( $folder );

		$this->assertSame( $want, $plugin->url( $relative ) );
	}

	public function testWithoutWooCommerceOnlyANoticeIsAdded(): void {
		$plugin = $this->boot();

		$plugin->init();

		$this->assertNotFalse( has_action( 'admin_notices', array( $plugin, 'missing_woocommerce_notice' ) ) );
		$this->assertFalse( has_filter( 'woocommerce_payment_gateways', array( $plugin, 'add_gateway' ) ) );
		$this->assertFalse( has_action( 'rest_api_init' ) );
	}

	public function testWithWooCommerceTheGatewayBlocksAndComponentsAreHooked(): void {
		do_action( 'woocommerce_loaded' );
		$plugin = $this->boot();

		$plugin->init();

		$this->assertNotFalse( has_filter( 'woocommerce_payment_gateways', array( $plugin, 'add_gateway' ) ) );
		$this->assertNotFalse( has_action( 'woocommerce_blocks_payment_method_type_registration', array( $plugin, 'register_blocks' ) ) );
		$this->assertNotFalse( has_filter( 'plugin_action_links_wp-routable/wp-routable.php', array( $plugin, 'action_links' ) ) );
		$this->assertNotFalse( has_action( 'init', array( $plugin, 'load_textdomain' ) ) );
		$this->assertFalse( has_action( 'admin_notices', array( $plugin, 'missing_woocommerce_notice' ) ) );
	}

	public function testEveryComponentIsRegistrable(): void {
		$components = $this->boot()->services()->components();

		$this->assertNotEmpty( $components );
		foreach ( $components as $component ) {
			$this->assertInstanceOf( Registrable::class, $component );
		}
	}

	public function testOrdersPaidLaterAreLookedAfter(): void {
		$classes = array_map( 'get_class', $this->boot()->services()->components() );

		$this->assertContains( \Routable\Woo\Payments\PayLaterOrders::class, $classes );
	}

	public function testAddGatewayAppendsTheGatewayClassAndEveryMethodsGateway(): void {
		Functions\stubTranslationFunctions();
		Functions\when( 'get_option' )->justReturn( false );

		$gateways = $this->boot()->add_gateway( array( 'WC_Gateway_BACS' ) );

		$this->assertSame( array( 'WC_Gateway_BACS', Gateway::class ), array_slice( $gateways, 0, 2 ) );
		$methods = array_slice( $gateways, 2 );
		$this->assertContainsOnlyInstancesOf( MethodGateway::class, $methods );
		$this->assertSame(
			array( 'routable_paypal', 'routable_klarna', 'routable_afterpay', 'routable_affirm', 'routable_amazon_pay', 'routable_cashapp', 'routable_kakao_pay', 'routable_ideal', 'routable_bancontact', 'routable_p24', 'routable_trustly', 'routable_multibanco', 'routable_crypto' ),
			array_map( static fn ( MethodGateway $g ): string => $g->id, $methods ),
			'always, so their orders can be refunded whatever is shown at checkout now'
		);
		foreach ( $methods as $gateway ) {
			$this->assertFalse( $gateway->is_available(), $gateway->id . ' not at checkout with nothing set up' );
		}
	}

	public function testActionLinksPutSettingsFirst(): void {
		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();
		Functions\when( 'admin_url' )->alias( fn ( string $path ) => 'https://shop.example/wp-admin/' . $path );

		$links = $this->boot()->action_links( array( 'deactivate' => '<a>Deactivate</a>' ) );

		$this->assertSame( array( 'settings', 'deactivate' ), array_keys( $links ) );
		$this->assertStringContainsString( 'href="https://shop.example/wp-admin/admin.php?page=wc-settings&tab=checkout&section=routable"', $links['settings'] );
		$this->assertStringContainsString( '>Settings<', $links['settings'] );
	}

	public function testTheTextDomainLoadsFromLanguages(): void {
		Functions\expect( 'load_plugin_textdomain' )->once()->with( 'wp-routable', false, 'wp-routable/languages' );

		$this->boot()->load_textdomain();
	}

	public function testActivateMakesTheInstallIdAndQueuesTheWizard(): void {
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\expect( 'update_option' )->once()->andReturn( true );
		Functions\expect( 'set_transient' )->once()->with( Plugin::WIZARD_TRANSIENT, 1, 60 )->andReturn( true );

		Plugin::activate();
	}

	public function testDeactivateKeepsTheSettings(): void {
		Functions\expect( 'delete_option' )->never();
		Functions\expect( 'delete_transient' )->once()->with( Plugin::WIZARD_TRANSIENT )->andReturn( true );
		Functions\expect( 'wp_clear_scheduled_hook' )->once()->with( \Routable\Woo\Api\AccountCheck::HOOK );

		Plugin::deactivate();
	}

	public function testTheGatewayFilterIsNotAddedTwice(): void {
		do_action( 'woocommerce_loaded' );
		$plugin = $this->boot();
		Filters\expectAdded( 'woocommerce_payment_gateways' )->once();

		$plugin->init();
		$plugin->init();
	}
}
