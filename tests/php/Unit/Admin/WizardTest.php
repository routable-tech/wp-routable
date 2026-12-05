<?php
/**
 * Tests for the setup wizard.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Admin;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Admin\CheckoutSettings;
use Routable\Woo\Admin\ConnectForm;
use Routable\Woo\Admin\SettingsScreen;
use Routable\Woo\Admin\Wizard;
use Routable\Woo\Plugin;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Unit\Api\FakeApi;

final class WizardTest extends AdminTestCase {

	private const PROFILE = 'rp_9xK2mN4pQ7rS1tUv3wY6zB8c';

	private const BASE = 'https://shop.example/wp-admin/admin.php?page=wp-routable-setup';

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'is_network_admin' )->justReturn( false );
	}

	private function wizard(): Wizard {
		return new Wizard( new Services( $this->api ) );
	}

	/**
	 * Opens a step.
	 *
	 * @param string $step The step, or '' for none.
	 */
	private function open( string $step = '' ): void {
		$_GET = array( 'page' => Wizard::PAGE );
		if ( '' !== $step ) {
			$_GET['step'] = $step;
		}
		$_REQUEST = $_POST + $_GET;
	}

	/**
	 * Posts a step.
	 *
	 * @param string               $step   The step.
	 * @param array<string, mixed> $fields The fields.
	 */
	private function submit( string $step, array $fields = array() ): string {
		$this->post_form( array( 'routable_step' => $step ) + $fields, Wizard::NONCE_ACTION . '-' . $step );
		$this->open( $step );

		return $this->redirected( fn () => $this->wizard()->handle_post() );
	}

	private function render( string $step = '' ): string {
		$this->open( $step );

		return $this->capture( fn () => $this->wizard()->render() );
	}

	public function testRegisterAddsItsHooks(): void {
		$wizard = $this->wizard();

		$wizard->register();

		$this->assertNotFalse( has_action( 'admin_menu', array( $wizard, 'add_page' ) ) );
		$this->assertNotFalse( has_action( 'admin_head', array( $wizard, 'hide_page' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( $wizard, 'maybe_redirect_after_activation' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( $wizard, 'handle_post' ) ) );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( $wizard, 'enqueue' ) ) );
	}

	public function testThePageIsAHiddenWooCommerceSubpage(): void {
		$wizard = $this->wizard();
		Functions\expect( 'add_submenu_page' )->once()->with( 'woocommerce', 'Routable setup', 'Routable setup', 'manage_woocommerce', Wizard::PAGE, array( $wizard, 'render' ) );
		Functions\expect( 'remove_submenu_page' )->once()->with( 'woocommerce', Wizard::PAGE );

		$wizard->add_page();
		$wizard->hide_page();
	}

	/**
	 * @return array<string, array{array<string, string>, string, string}>
	 */
	public static function urls(): array {
		return array(
			'not connected'         => array( array(), '', 'connect' ),
			'connected'             => array( array( 'connected' => 'yes' ), '', 'checkout' ),
			'webhooks set up'       => array(
				array(
					'connected'                  => 'yes',
					Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				),
				'',
				'done',
			),
			'a step asked for'      => array( array(), 'webhooks', 'webhooks' ),
			'an unknown step asked' => array( array(), 'payments', 'connect' ),
		);
	}

	/**
	 * @param array<string, string> $settings Settings.
	 * @param string                $asked    The step asked.
	 * @param string                $expected The step in the URL.
	 */
	#[DataProvider( 'urls' )]
	public function testUrl( array $settings, string $asked, string $expected ): void {
		if ( isset( $settings['connected'] ) ) {
			unset( $settings['connected'] );
			$this->connect_shop( $settings );
		}

		$this->assertSame( self::BASE . '&step=' . $expected, $this->wizard()->url( $asked ) );
	}

	public function testRenderNeedsTheCapability(): void {
		$this->capabilities = array();

		$this->expectException( Died::class );

		$this->render( 'connect' );
	}

	public function testTheConnectStepShowsThePublicKeyToAProAccount(): void {
		$this->connect_shop();

		$this->assertStringContainsString( 'name="' . ConnectForm::PUBLIC_KEY . '"', $this->render( 'connect' ) );
	}

	public function testTheConnectStepHidesThePublicKeyFromALiteAccount(): void {
		$this->connect_shop( array( Options::ACCOUNT_MODE => 'lite' ) );

		$html = $this->render( 'connect' );

		$this->assertStringNotContainsString( 'name="' . ConnectForm::PUBLIC_KEY . '"', $html );
		$this->assertStringNotContainsString( self::PUBLIC, $html );
	}

	public function testConnectingAProAccountStaysToAskForThePublicKey(): void {
		$this->api->json( 'GET /account', FakeApi::account() );

		$url = $this->submit(
			'connect',
			array(
				ConnectForm::ENDPOINT   => 'api.example.com',
				ConnectForm::SECRET_KEY => self::SECRET,
			)
		);

		$this->assertSame( self::BASE . '&step=connect', $url );
		$this->assertTrue( Options::load()->is_connected() );
	}

	public function testConnectingALiteAccountMovesOn(): void {
		$this->api->json( 'GET /account', FakeApi::account( array( 'mode' => 'lite' ) ) );

		$url = $this->submit(
			'connect',
			array(
				ConnectForm::ENDPOINT   => 'api.example.com',
				ConnectForm::SECRET_KEY => self::SECRET,
			)
		);

		$this->assertSame( self::BASE . '&step=checkout', $url );
	}

	public function testAnEmptyPublicKeyMovesOnOnceItWasAsked(): void {
		$this->connect_shop( array( Options::PUBLIC_KEY => '' ) );
		$this->api->json( 'GET /account', FakeApi::account() );

		$url = $this->submit(
			'connect',
			array(
				ConnectForm::ENDPOINT   => 'api.example.com',
				ConnectForm::SECRET_KEY => '',
				ConnectForm::PUBLIC_KEY => '',
			)
		);

		$this->assertSame( self::BASE . '&step=checkout', $url );
	}

	public function testTheConnectStep(): void {
		$html = $this->render( 'connect' );

		$this->assertStringContainsString( 'name="' . ConnectForm::ENDPOINT . '"', $html );
		$this->assertStringContainsString( 'name="' . ConnectForm::SECRET_KEY . '"', $html );
		$this->assertStringNotContainsString( 'name="' . ConnectForm::PUBLIC_KEY . '"', $html, 'The mode is not known yet.' );
		$this->assertStringContainsString( 'name="routable_step" value="connect"', $html );
		$this->assertStringContainsString( 'value="nonce-routable_wizard-connect"', $html );
		$this->assertStringContainsString( 'aria-current="step"', $html );
	}

	public function testLaterStepsNeedAConnection(): void {
		$html = $this->render( 'checkout' );

		$this->assertStringContainsString( 'name="routable_step" value="connect"', $html );
	}

	public function testTheConnectStepWhenConnectedNeverPrintsTheSecretKey(): void {
		$this->connect_shop();

		$html = $this->render( 'connect' );

		$this->assertStringContainsString( 'value="' . self::ENDPOINT . '"', $html );
		$this->assertStringNotContainsString( self::SECRET, $html );
	}

	public function testTheCheckoutStep(): void {
		$this->connect_shop( array( Options::ROUTING_PROFILE => self::PROFILE ) );
		$this->api
			->json( 'GET /routing-profiles', FakeApi::page( array( FakeApi::routing_profile( self::PROFILE, 'Europe' ) ) ) )
			->json( 'GET /checkout-brands', FakeApi::page( array() ) );

		$html = $this->render( 'checkout' );

		$this->assertStringContainsString( 'name="routable_step" value="checkout"', $html );
		$this->assertStringContainsString( 'name="' . CheckoutSettings::name( Options::INTEGRATION ) . '" value="inline"', $html );
		$this->assertMatchesRegularExpression( '/value="' . self::PROFILE . '" selected/', $html );
		$this->assertStringContainsString( '>Europe<', $html );
		$this->assertStringContainsString( 'id="' . CheckoutSettings::name( Options::COLOR_PRIMARY ) . '"', $html );
		$this->assertStringContainsString( 'id="' . CheckoutSettings::name( Options::COLOR_PRIMARY_DARK ) . '"', $html );
		$this->assertStringContainsString( 'data-routable-color', $html );
		$this->assertStringContainsString( 'id="' . CheckoutSettings::name( Options::CHECKOUT_BRAND ) . '"', $html );
		$this->assertStringContainsString( 'name="' . CheckoutSettings::name( Options::SEND_ITEMS ) . '"', $html );
	}

	public function testTheCheckoutStepForLite(): void {
		$this->connect_shop( array( Options::ACCOUNT_MODE => 'lite' ) );
		$this->api->json( 'GET /routing-profiles', FakeApi::page( array() ) )->json( 'GET /checkout-brands', FakeApi::page( array() ) );

		$html = $this->render( 'checkout' );

		$this->assertMatchesRegularExpression( '/value="inline"[^>]*disabled/', $html );
		$this->assertStringContainsString( 'Inline needs a Pro account.', $html );
	}

	public function testTheCheckoutStepWhenTheListsFail(): void {
		$this->connect_shop();
		$this->api->error( 'GET /routing-profiles', 401, 'authentication_error' )->error( 'GET /checkout-brands', 401, 'authentication_error' );

		$html = $this->render( 'checkout' );

		$this->assertStringContainsString( 'Routable could not load the list. Please try again.', $html );
		$this->assertStringContainsString( 'Account default', $html );
	}

	public function testTheWebhooksStep(): void {
		$this->connect_shop();

		$html = $this->render( 'webhooks' );

		$this->assertStringContainsString( 'https://shop.example/wp-json/routable/v1/webhook', $html );
		$this->assertStringContainsString( 'name="routable_step" value="webhooks"', $html );
		$this->assertStringContainsString( 'step=done', $html, 'The step can be skipped.' );
	}

	public function testTheDoneStep(): void {
		$this->connect_shop();

		$html = $this->render( 'done' );

		$this->assertStringContainsString( 'name="routable_step" value="done"', $html );
		$this->assertStringContainsString( 'name="' . CheckoutSettings::name( Options::ENABLED ) . '"', $html );
		$this->assertStringContainsString( 'Example Shop', $html );
	}

	public function testPostsOnOtherPagesAreIgnored(): void {
		$this->post_form( array( 'routable_step' => 'done' ), Wizard::NONCE_ACTION . '-done' );
		$_GET = array( 'page' => 'wc-settings' );

		$this->wizard()->handle_post();

		$this->assertArrayNotHasKey( Options::OPTION, $this->store );
	}

	public function testPostsNeedTheCapability(): void {
		$this->capabilities = array( 'edit_posts' );

		$this->expectException( Died::class );

		$this->submit( 'done' );
	}

	public function testPostsNeedTheStepsNonce(): void {
		$this->connect_shop();
		$this->post_form( array( 'routable_step' => 'done' ), Wizard::NONCE_ACTION . '-connect' );
		$this->open( 'done' );

		try {
			$this->wizard()->handle_post();
			$this->fail( 'Expected a refusal.' );
		} catch ( Died $e ) {
			$this->assertSame( 'no', $this->saved( Options::WIZARD_DONE ) );
		}
	}

	public function testConnectingGoesOnToCheckout(): void {
		$this->api->json( 'GET /account', FakeApi::account() );

		$url = $this->submit(
			'connect',
			array(
				ConnectForm::ENDPOINT   => 'api.example.com',
				ConnectForm::SECRET_KEY => self::SECRET,
				ConnectForm::PUBLIC_KEY => self::PUBLIC,
			)
		);

		$this->assertSame( self::BASE . '&step=checkout', $url );
		$this->assertTrue( Options::load()->is_connected() );
	}

	public function testAFailedConnectStaysOnTheStep(): void {
		$this->api->error( 'GET /account', 401, 'authentication_error' );

		$url = $this->submit(
			'connect',
			array(
				ConnectForm::ENDPOINT   => 'api.example.com',
				ConnectForm::SECRET_KEY => self::SECRET,
			)
		);

		$this->assertSame( self::BASE . '&step=connect', $url );
		$this->assertSame( 'This secret key was not accepted.', $this->flashed()[0]['message'] );
	}

	public function testStepPostsBeforeConnectingGoBackToConnect(): void {
		$url = $this->submit( 'checkout', array( CheckoutSettings::name( Options::INTEGRATION ) => 'inline' ) );

		$this->assertSame( self::BASE . '&step=connect', $url );
		$this->assertArrayNotHasKey( Options::OPTION, $this->store );
	}

	public function testSavingTheCheckoutStep(): void {
		$this->connect_shop( array( Options::SEND_ITEMS => 'yes' ) );

		$url = $this->submit(
			'checkout',
			self::named(
				array(
					Options::INTEGRATION      => 'inline',
					Options::ROUTING_PROFILE  => self::PROFILE,
					Options::APPEARANCE_THEME => 'light',
					Options::COLOR_TEXT       => '#111',
					Options::ENABLED          => '1',
				)
			)
		);

		$this->assertSame( self::BASE . '&step=webhooks', $url );
		$options = Options::load();
		$this->assertSame( 'inline', $options->get( Options::INTEGRATION ) );
		$this->assertSame( self::PROFILE, $options->get( Options::ROUTING_PROFILE ) );
		$this->assertSame( 'light', $options->get( Options::APPEARANCE_THEME ) );
		$this->assertSame( '#111', $options->get( Options::COLOR_TEXT ) );
		$this->assertSame( 'no', $options->get( Options::SEND_ITEMS ) );
		$this->assertSame( 'no', $options->get( Options::ENABLED ), 'The gateway is turned on at the end only.' );
	}

	public function testACheckoutStepWithErrorsStays(): void {
		$this->connect_shop( array( Options::ACCOUNT_MODE => 'lite' ) );

		$url = $this->submit( 'checkout', array( CheckoutSettings::name( Options::INTEGRATION ) => 'inline' ) );

		$this->assertSame( self::BASE . '&step=checkout', $url );
		$this->assertSame( 'redirect', $this->saved( Options::INTEGRATION ) );
		$this->assertSame( 'Inline needs a Pro account.', $this->flashed()[0]['message'] );
	}

	public function testTheWebhooksStepSetsUpTheEndpoint(): void {
		$this->connect_shop();
		$this->api
			->json( 'GET /webhook-endpoints', FakeApi::page( array() ) )
			->json( 'POST /webhook-endpoints', FakeApi::webhook_endpoint( array( 'secret' => 'whsec_new' ) ) );

		$url = $this->submit( 'webhooks' );

		$this->assertSame( self::BASE . '&step=done', $url );
		$this->assertSame( 'whsec_new', $this->saved( Options::WEBHOOK_SECRET ) );
	}

	public function testAFailedWebhooksStepStays(): void {
		$this->connect_shop();
		Functions\when( 'rest_url' )->justReturn( 'http://shop.example/wp-json/routable/v1/webhook' );

		$url = $this->submit( 'webhooks' );

		$this->assertSame( self::BASE . '&step=webhooks', $url );
		$this->assertSame( 'error', $this->flashed()[0]['type'] );
	}

	public function testFinishing(): void {
		$this->connect_shop();

		$url = $this->submit( 'done', array( CheckoutSettings::name( Options::ENABLED ) => '1' ) );

		$this->assertSame( SettingsScreen::url( 'checkout' ), $url );
		$options = Options::load();
		$this->assertSame( 'yes', $options->get( Options::ENABLED ) );
		$this->assertSame( 'yes', $options->get( Options::WIZARD_DONE ) );
		$this->assertSame( 'Online Card Payment', $options->get( Options::TITLE ), 'A checkout label is set.' );
		$this->assertSame( 'Routable is set up.', $this->flashed()[0]['message'] );
	}

	public function testFinishingWithoutTurningItOnKeepsTheTitle(): void {
		$this->connect_shop( array( Options::TITLE => 'Pay by card' ) );

		$this->submit( 'done' );

		$this->assertSame( 'no', $this->saved( Options::ENABLED ) );
		$this->assertSame( 'yes', $this->saved( Options::WIZARD_DONE ) );
		$this->assertSame( 'Pay by card', $this->saved( Options::TITLE ) );
	}

	public function testAnUnknownStepGoesToTheFirstNotDone(): void {
		$this->connect_shop();

		$this->assertSame( self::BASE . '&step=checkout', $this->submit( 'payments' ) );
	}

	public function testOpensOnceAfterActivation(): void {
		$this->transients[ Plugin::WIZARD_TRANSIENT ] = 1;

		$url = $this->redirected( fn () => $this->wizard()->maybe_redirect_after_activation() );

		$this->assertSame( self::BASE . '&step=connect', $url );
		$this->assertArrayNotHasKey( Plugin::WIZARD_TRANSIENT, $this->transients );
	}

	/**
	 * @return array<string, array{callable(WizardTest): void}>
	 */
	public static function no_activation_redirect(): array {
		return array(
			'no transient'    => array( static fn ( self $t ) => $t->forget_transient() ),
			'ajax'            => array( static fn () => Functions\when( 'wp_doing_ajax' )->justReturn( true ) ),
			'network admin'   => array( static fn () => Functions\when( 'is_network_admin' )->justReturn( true ) ),
			'bulk activation' => array(
				static function (): void {
					$_GET['activate-multi'] = 'true';
				},
			),
			'no capability'   => array( static fn ( self $t ) => $t->drop_capabilities() ),
			'already done'    => array( static fn ( self $t ) => $t->finish_wizard() ),
		);
	}

	/**
	 * @param callable(WizardTest): void $arrange Sets the case up.
	 */
	#[DataProvider( 'no_activation_redirect' )]
	public function testNoActivationRedirect( callable $arrange ): void {
		$this->transients[ Plugin::WIZARD_TRANSIENT ] = 1;
		$arrange( $this );

		$this->wizard()->maybe_redirect_after_activation();

		$this->assertArrayNotHasKey( Plugin::WIZARD_TRANSIENT, $this->transients );
	}

	public function forget_transient(): void {
		unset( $this->transients[ Plugin::WIZARD_TRANSIENT ] );
	}

	public function drop_capabilities(): void {
		$this->capabilities = array();
	}

	public function finish_wizard(): void {
		$this->save( array( Options::WIZARD_DONE => 'yes' ) );
	}

	public function testTheAdminBundleLoadsOnTheWizardOnly(): void {
		$scripts = array();
		Functions\when( 'wp_enqueue_style' )->justReturn( null );
		Functions\when( 'wp_set_script_translations' )->justReturn( true );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_add_inline_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->alias(
			function ( string $handle ) use ( &$scripts ): void {
				$scripts[] = $handle;
			}
		);

		$_GET = array( 'page' => 'wc-settings' );
		$this->wizard()->enqueue();
		$this->assertSame( array(), $scripts );

		$this->open( 'checkout' );
		$this->wizard()->enqueue();
		$this->assertSame( array( 'wp-routable-admin' ), $scripts );
	}
}
