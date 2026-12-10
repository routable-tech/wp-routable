<?php
/**
 * Tests for the gateway's settings screen.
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
use Routable\Woo\Gateway\Gateway;
use Routable\Woo\Services;
use Routable\Woo\Settings\Appearance;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Unit\Api\FakeApi;

final class SettingsScreenTest extends AdminTestCase {

	private const PROFILE = 'rp_9xK2mN4pQ7rS1tUv3wY6zB8c';

	private const BRAND = 'cb_4Hq8mN2pQ7rS1tUv3wY6zB8c';

	protected function setUp(): void {
		parent::setUp();
		unset( $GLOBALS['hide_save_button'] );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['hide_save_button'] );
		parent::tearDown();
	}

	private function screen(): SettingsScreen {
		return new SettingsScreen( new Services( $this->api ) );
	}

	/**
	 * Opens the screen on a tab.
	 *
	 * @param string $tab The tab, or '' for none.
	 */
	private function open( string $tab = '' ): void {
		$_GET = array(
			'page'    => 'wc-settings',
			'tab'     => 'checkout',
			'section' => 'routable',
		);
		if ( '' !== $tab ) {
			$_GET[ SettingsScreen::TAB_ARG ] = $tab;
		}
		$_REQUEST = $_POST + $_GET;
	}

	private function render( string $tab = '' ): string {
		$this->open( $tab );
		$gateway = new Gateway();

		return $this->capture( fn () => $this->screen()->render( $gateway ) );
	}

	public function testRegisterAddsItsHooks(): void {
		$screen = $this->screen();

		$screen->register();

		$this->assertNotFalse( has_action( 'admin_init', array( $screen, 'handle_action' ) ) );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( $screen, 'enqueue' ) ) );
		$this->assertNotFalse( has_action( 'admin_notices', array( $screen, 'setup_notice' ) ) );
	}

	public function testUrls(): void {
		$this->assertSame( 'https://shop.example/wp-admin/admin.php?page=wc-settings&tab=checkout&section=routable&routable_tab=webhooks', SettingsScreen::url( 'webhooks' ) );
		$this->assertSame( 'https://shop.example/wp-admin/admin.php?page=wc-settings&tab=checkout&section=routable', SettingsScreen::url() );
	}

	/**
	 * @return array<string, array{bool, string, string}>
	 */
	public static function tabs(): array {
		return array(
			'connected, checkout'     => array( true, 'checkout', 'checkout' ),
			'connected, webhooks'     => array( true, 'webhooks', 'webhooks' ),
			'connected, advanced'     => array( true, 'advanced', 'advanced' ),
			'connected, none'         => array( true, '', 'connection' ),
			'connected, unknown'      => array( true, 'billing', 'connection' ),
			'not connected, checkout' => array( false, 'checkout', 'connection' ),
			'not connected, advanced' => array( false, 'advanced', 'connection' ),
		);
	}

	#[DataProvider( 'tabs' )]
	public function testCurrentTab( bool $connected, string $asked, string $expected ): void {
		if ( $connected ) {
			$this->connect_shop();
		}
		$this->open( $asked );

		$this->assertSame( $expected, $this->screen()->current_tab() );
	}

	public function testAProAccountSeesThePublicKey(): void {
		$this->connect_shop();

		$html = $this->render();

		$this->assertStringContainsString( 'name="' . ConnectForm::PUBLIC_KEY . '"', $html );
		$this->assertStringContainsString( self::PUBLIC, $html );
	}

	public function testALiteAccountNeverSeesThePublicKey(): void {
		$this->connect_shop( array( Options::ACCOUNT_MODE => 'lite' ) );

		$html = $this->render();

		$this->assertStringNotContainsString( 'name="' . ConnectForm::PUBLIC_KEY . '"', $html );
		$this->assertStringNotContainsString( self::PUBLIC, $html );
	}

	/**
	 * A form without the public key: what happens to the saved one.
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function hidden_public_key(): array {
		$test = 'pk_test_' . str_repeat( 'a', 32 );

		return array(
			'same endpoint, same environment' => array( 'https://api.example.com/', self::SECRET, $test, $test ),
			'same endpoint, saved key'        => array( 'https://api.example.com/', '', $test, $test ),
			'another environment'             => array( 'https://api.example.com/', 'sk_live_abc123', $test, '' ),
			'another endpoint'                => array( 'https://api.other.example/', self::SECRET, $test, '' ),
		);
	}

	#[DataProvider( 'hidden_public_key' )]
	public function testAFormWithoutThePublicKeyKeepsItOnlyForTheSameConnection( string $endpoint, string $secret, string $saved, string $expected ): void {
		$this->connect_shop(
			array(
				Options::ACCOUNT_MODE => 'lite',
				Options::PUBLIC_KEY   => $saved,
			)
		);
		$this->api->json(
			'GET /account',
			FakeApi::account(
				array(
					'mode'     => 'lite',
					'livemode' => str_starts_with( $secret, 'sk_live_' ),
				)
			)
		);
		$this->post_form(
			array(
				'routable_action'       => 'connect',
				ConnectForm::ENDPOINT   => $endpoint,
				ConnectForm::SECRET_KEY => $secret,
			),
			'routable_settings'
		);
		$this->open();

		$this->redirected( fn () => $this->screen()->handle_action() );

		$this->assertSame( $expected, $this->saved( Options::PUBLIC_KEY ) );
		$this->assertSame( 'success', $this->flashed()[0]['type'] );
	}

	public function testTheConnectionTabBeforeConnecting(): void {
		$html = $this->render();

		$this->assertStringContainsString( 'name="' . ConnectForm::ENDPOINT . '"', $html );
		$this->assertStringContainsString( 'name="' . ConnectForm::SECRET_KEY . '"', $html );
		$this->assertStringNotContainsString( 'name="' . ConnectForm::PUBLIC_KEY . '"', $html, 'The mode is not known yet.' );
		$this->assertStringContainsString( 'value="connect"', $html );
		$this->assertStringContainsString( 'name="_routable_nonce" value="nonce-routable_settings"', $html );
		$this->assertStringContainsString( 'page=wp-routable-setup', $html );
		$this->assertStringNotContainsString( 'value="disconnect"', $html );
		$this->assertStringNotContainsString( 'routable_tab=checkout', $html, 'Other tabs are not links before connecting.' );
		$this->assertTrue( $GLOBALS['hide_save_button'] );
	}

	public function testTheConnectionTabWhenConnectedNeverPrintsTheSecretKey(): void {
		$this->connect_shop( array( Options::ACCOUNT_MODE => 'lite' ) );

		$html = $this->render( 'connection' );

		$this->assertStringContainsString( 'Example Shop', $html );
		$this->assertStringContainsString( 'Lite', $html );
		$this->assertStringContainsString( 'Test', $html );
		$this->assertStringContainsString( 'value="' . self::ENDPOINT . '"', $html );
		$this->assertStringContainsString( 'value="disconnect"', $html );
		$this->assertStringContainsString( 'value="refresh"', $html );
		$this->assertStringContainsString( 'routable_tab=checkout', $html );
		$this->assertStringNotContainsString( self::SECRET, $html );
		$this->assertStringNotContainsString( 'whsec_', $html );
	}

	public function testAFailedConnectShowsTheMessageAndWhatWasTyped(): void {
		$this->connect_shop();
		$this->transients['routable_notice_7'] = array(
			'notices' => array(
				array(
					'type'    => 'error',
					'message' => 'This secret key was not accepted.',
				),
			),
			'field'   => 'secret_key',
			'old'     => array(
				ConnectForm::ENDPOINT   => 'api.typed.example',
				ConnectForm::PUBLIC_KEY => 'pk_test_typed',
			),
		);

		$html = $this->render();

		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'This secret key was not accepted.', $html );
		$this->assertStringContainsString( 'value="api.typed.example"', $html );
		$this->assertStringContainsString( 'value="pk_test_typed"', $html );
		$this->assertMatchesRegularExpression( '/name="' . ConnectForm::SECRET_KEY . '"[^>]*aria-invalid="true"/', $html );
		$this->assertArrayNotHasKey( 'routable_notice_7', $this->transients, 'A notice shows once.' );
	}

	public function testTheCheckoutTabFillsThePickersAndRendersTheIntegrationChoice(): void {
		$this->connect_shop( array( Options::ROUTING_PROFILE => 'rp_gone1234' ) );
		$this->api
			->json( 'GET /routing-profiles', FakeApi::page( array( FakeApi::routing_profile( self::PROFILE, 'Europe' ) ) ) )
			->json( 'GET /checkout-brands', FakeApi::page( array( FakeApi::checkout_brand( self::BRAND, 'Main' ) ) ) );
		$gateway = new Gateway();
		$this->open( 'checkout' );

		$html = $this->capture( fn () => $this->screen()->render( $gateway ) );

		$generated = $gateway->get_generated_settings();
		$fields    = array_merge( ...$generated );
		$this->assertArrayNotHasKey( Options::INTEGRATION, $fields, 'The integration radios are rendered by the screen.' );
		$this->assertArrayHasKey( Options::ENABLED, $fields );
		$this->assertArrayNotHasKey( Options::COLOR_PRIMARY, $fields, 'On the Card fields tab.' );
		$this->assertSame(
			array(
				''            => 'Account default',
				self::PROFILE => 'Europe',
				'rp_gone1234' => 'rp_gone1234',
			),
			$fields[ Options::ROUTING_PROFILE ]['options']
		);
		$this->assertSame(
			array(
				''          => 'Account default',
				self::BRAND => 'Main',
			),
			$fields[ Options::CHECKOUT_BRAND ]['options']
		);
		$this->assertStringContainsString( 'name="' . CheckoutSettings::name( Options::INTEGRATION ) . '" value="inline"', $html );
		$this->assertStringNotContainsString( 'disabled', $html );
		$this->assertArrayNotHasKey( 'hide_save_button', $GLOBALS );
	}

	public function testInlineIsDisabledWithANoteForLite(): void {
		$this->connect_shop( array( Options::ACCOUNT_MODE => 'lite' ) );
		$this->api->json( 'GET /routing-profiles', FakeApi::page( array() ) )->json( 'GET /checkout-brands', FakeApi::page( array() ) );

		$html = $this->render( 'checkout' );

		$this->assertMatchesRegularExpression( '/value="inline"[^>]*disabled/', $html );
		$this->assertStringContainsString( 'Inline needs a Pro account.', $html );
		$this->assertMatchesRegularExpression( '/value="redirect"[^>]*checked/', $html );
	}

	public function testInlineIsDisabledWithoutAPublicKey(): void {
		$this->connect_shop( array( Options::PUBLIC_KEY => '' ) );
		$this->api->json( 'GET /routing-profiles', FakeApi::page( array() ) )->json( 'GET /checkout-brands', FakeApi::page( array() ) );

		$html = $this->render( 'checkout' );

		$this->assertMatchesRegularExpression( '/value="inline"[^>]*disabled/', $html );
		$this->assertStringContainsString( 'Inline needs the public key. Add it on the Connection tab.', $html );
	}

	public function testTheCheckoutTabStillRendersWhenTheListsFail(): void {
		$this->connect_shop();
		$this->api->error( 'GET /routing-profiles', 401, 'authentication_error' )->error( 'GET /checkout-brands', 401, 'authentication_error' );
		$gateway = new Gateway();
		$this->open( 'checkout' );

		$html = $this->capture( fn () => $this->screen()->render( $gateway ) );

		$fields = array_merge( ...$gateway->get_generated_settings() );
		$this->assertSame( array( '' => 'Account default' ), $fields[ Options::ROUTING_PROFILE ]['options'] );
		$this->assertStringContainsString( 'Routable could not load the list. Please try again.', $html );
		$this->assertStringNotContainsString( 'Raw API message', $html );
	}

	public function testTheWebhooksTabWithoutAnEndpoint(): void {
		$this->connect_shop();

		$html = $this->render( 'webhooks' );

		$this->assertStringContainsString( 'https://shop.example/wp-json/routable/v1/webhook', $html );
		$this->assertStringContainsString( 'Not set up', $html );
		$this->assertStringContainsString( 'value="webhooks_ensure"', $html );
		$this->assertStringContainsString( 'Create webhook', $html );
		$this->assertStringNotContainsString( 'value="webhooks_recreate"', $html );
		$this->assertStringNotContainsString( 'value="webhooks_delete"', $html );
		$this->assertStringNotContainsString( 'Check and repair', $html );
		$this->assertSame( array(), $this->api->requests );
		$this->assertTrue( $GLOBALS['hide_save_button'] );
	}

	public function testTheWebhooksTabWithAnEndpoint(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				Options::WEBHOOK_SECRET      => 'whsec_saved',
			)
		);
		$this->api->json( 'GET /webhook-endpoints/we_1', FakeApi::webhook_endpoint( array( 'status' => 'disabled' ) ) );

		$html = $this->render( 'webhooks' );

		$this->assertStringContainsString( 'Disabled', $html );
		$this->assertStringContainsString( 'value="webhooks_recreate"', $html );
		$this->assertStringContainsString( 'data-routable-confirm="confirmRecreate"', $html );
		$this->assertStringContainsString( 'value="webhooks_delete" data-routable-confirm="confirmDeleteWebhook"', $html );
		$this->assertStringNotContainsString( 'Create webhook', $html );
		$this->assertStringNotContainsString( 'whsec_saved', $html );
	}

	public function testDeleteWebhook(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				Options::WEBHOOK_SECRET      => 'whsec_saved',
			)
		);
		$this->api->raw( 'DELETE /webhook-endpoints/we_1', '', 204 );
		$this->post_form( array( 'routable_action' => 'webhooks_delete' ), 'routable_settings' );
		$this->open( 'webhooks' );

		$url = $this->redirected( fn () => $this->screen()->handle_action() );

		$this->assertStringContainsString( 'routable_tab=webhooks', $url );
		$this->assertSame( '', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( '', $this->saved( Options::WEBHOOK_SECRET ) );
		$this->assertSame( 'Webhook deleted.', $this->flashed()[0]['message'] );
		$this->assertSame( 'pro', $this->saved( Options::ACCOUNT_MODE ), 'The connection stays.' );
	}

	public function testARefusedDeleteKeepsTheWebhookAndSaysSo(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				Options::WEBHOOK_SECRET      => 'whsec_saved',
			)
		);
		$this->api->unreachable( 'DELETE /webhook-endpoints/we_1' );
		$this->post_form( array( 'routable_action' => 'webhooks_delete' ), 'routable_settings' );
		$this->open( 'webhooks' );

		$this->redirected( fn () => $this->screen()->handle_action() );

		$this->assertSame( 'we_1', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( 'error', $this->flashed()[0]['type'] );
		$this->assertSame( 'Could not reach Routable. Please try again.', $this->flashed()[0]['message'] );
	}

	public function testTheWebhooksTabWhenTheStatusFails(): void {
		$this->connect_shop( array( Options::WEBHOOK_ENDPOINT_ID => 'we_1' ) );
		$this->api->error( 'GET /webhook-endpoints/we_1', 401, 'authentication_error' );

		$html = $this->render( 'webhooks' );

		$this->assertStringContainsString( 'The secret key was refused. Check it on the Connection tab.', $html );
	}

	public function testTheAdvancedTab(): void {
		$this->connect_shop();
		$gateway = new Gateway();
		$this->open( 'advanced' );

		$html = $this->capture( fn () => $this->screen()->render( $gateway ) );

		$this->assertSame(
			array( Options::DEBUG_LOG, Options::LOG_REQUESTS, Options::LOG_RESPONSES, Options::LOG_WEBHOOKS, Options::KEEP_DATA ),
			array_keys( array_merge( ...$gateway->get_generated_settings() ) )
		);
		$this->assertStringContainsString( 'page=wc-status', $html );
		$this->assertStringContainsString( 'page=wp-routable-setup', $html );
	}

	/**
	 * The Card fields tab, and when it says it isn't in use.
	 *
	 * @return array<string, array{0: array<string, string>, 1: bool}>
	 */
	public static function card_fields_use(): array {
		return array(
			'card fields'    => array( array( Options::INTEGRATION => 'inline' ), false ),
			'redirect'       => array( array( Options::INTEGRATION => 'redirect' ), true ),
			'a Lite account' => array(
				array(
					Options::INTEGRATION  => 'inline',
					Options::ACCOUNT_MODE => 'lite',
				),
				true,
			),
		);
	}

	/**
	 * Its fields, and the note.
	 *
	 * @param array<string, string> $settings The settings.
	 * @param bool                  $note     Whether the note shows.
	 */
	#[DataProvider( 'card_fields_use' )]
	public function testTheCardFieldsTabShowsItsFields( array $settings, bool $note ): void {
		$this->connect_shop( $settings );
		$gateway = new Gateway();
		$this->open( 'card_fields' );

		$html = $this->capture( fn () => $this->screen()->render( $gateway ) );

		$this->assertSame(
			array_merge( array( Options::APPEARANCE_THEME ), array_keys( Appearance::COLORS ), array_keys( Appearance::DARK_COLORS ) ),
			array_keys( array_merge( ...$gateway->get_generated_settings() ) )
		);
		$this->assertSame( $note, str_contains( $html, 'This shop is not using Inline.' ) );
	}

	public function testSavingTheCardFieldsTab(): void {
		$this->connect_shop( array( Options::SEND_ITEMS => 'yes' ) );
		$this->post_form(
			self::named(
				array(
					Options::APPEARANCE_THEME => 'dark',
					Options::COLOR_PRIMARY    => '#ABCDEF',
				)
			),
			'woocommerce-settings',
			'_wpnonce'
		);
		$this->open( 'card_fields' );

		$this->assertTrue( $this->screen()->save( new Gateway() ) );

		$options = Options::load();
		$this->assertSame( 'dark', $options->get( Options::APPEARANCE_THEME ) );
		$this->assertSame( '#abcdef', $options->get( Options::COLOR_PRIMARY ) );
		$this->assertSame( 'yes', $options->get( Options::SEND_ITEMS ), 'Only the current tab is saved.' );
	}

	public function testSavingTheCheckoutTab(): void {
		$this->connect_shop();
		$this->open( 'checkout' );
		$this->post_form(
			self::named(
				array(
					Options::ENABLED          => '1',
					Options::TITLE            => 'Card',
					Options::DESCRIPTION      => 'Pay securely.',
					Options::INTEGRATION      => 'inline',
					Options::ROUTING_PROFILE  => self::PROFILE,
					Options::CHECKOUT_BRAND   => self::BRAND,
					Options::APPEARANCE_THEME => 'dark',
					Options::COLOR_PRIMARY    => '#ABCDEF',
					Options::DEBUG_LOG        => '1',
				)
			),
			'woocommerce-settings',
			'_wpnonce'
		);
		$this->open( 'checkout' );

		$this->assertTrue( $this->screen()->save( new Gateway() ) );

		$options = Options::load();
		$this->assertSame( 'yes', $options->get( Options::ENABLED ) );
		$this->assertSame( 'Pay securely.', $options->get( Options::DESCRIPTION ) );
		$this->assertSame( 'inline', $options->get( Options::INTEGRATION ) );
		$this->assertSame( self::PROFILE, $options->get( Options::ROUTING_PROFILE ) );
		$this->assertSame( self::BRAND, $options->get( Options::CHECKOUT_BRAND ) );
		$this->assertSame( 'auto', $options->get( Options::APPEARANCE_THEME ), 'On the Card fields tab.' );
		$this->assertSame( '', $options->get( Options::COLOR_PRIMARY ), 'On the Card fields tab.' );
		$this->assertSame( 'no', $options->get( Options::SEND_ITEMS ) );
		$this->assertSame( 'no', $options->get( Options::DEBUG_LOG ), 'Only the current tab is saved.' );
		$this->assertSame( self::SECRET, $options->secret_key(), 'Connection settings are untouched.' );
		$this->assertSame( array(), $this->flashed() );
	}

	public function testSavingLeavesErrorsForTheNextPage(): void {
		$this->connect_shop( array( Options::ACCOUNT_MODE => 'lite' ) );
		$this->post_form(
			self::named(
				array(
					Options::INTEGRATION => 'inline',
				)
			),
			'woocommerce-settings',
			'_wpnonce'
		);
		$this->open( 'checkout' );

		$this->assertTrue( $this->screen()->save( new Gateway() ) );

		$this->assertSame( 'redirect', $this->saved( Options::INTEGRATION ) );
		$this->assertSame(
			array(
				array(
					'type'    => 'error',
					'message' => 'Inline needs a Pro account.',
				),
			),
			$this->flashed()
		);
	}

	public function testABadColourOnTheCardFieldsTabIsAnError(): void {
		$this->connect_shop();
		$this->post_form( self::named( array( Options::COLOR_BORDER => 'blue' ) ), 'woocommerce-settings', '_wpnonce' );
		$this->open( 'card_fields' );

		$this->assertTrue( $this->screen()->save( new Gateway() ) );

		$this->assertSame(
			array(
				array(
					'type'    => 'error',
					'message' => 'Border colour (light): enter a colour like #1a2b3c.',
				),
			),
			$this->flashed()
		);
	}

	public function testSavingTheAdvancedTab(): void {
		$this->connect_shop();
		$this->post_form( array( CheckoutSettings::name( Options::DEBUG_LOG ) => '1' ), 'woocommerce-settings', '_wpnonce' );
		$this->open( 'advanced' );

		$this->assertTrue( $this->screen()->save( new Gateway() ) );

		$this->assertSame( 'yes', $this->saved( Options::DEBUG_LOG ) );
		$this->assertSame( 'yes', $this->saved( Options::SEND_ITEMS ), 'The Checkout tab is untouched.' );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function log_switches(): iterable {
		yield 'requests' => array( Options::LOG_REQUESTS );
		yield 'responses' => array( Options::LOG_RESPONSES );
		yield 'webhooks' => array( Options::LOG_WEBHOOKS );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'log_switches' )]
	public function testEachLogSwitchSavesAloneOnTheAdvancedTab( string $key ): void {
		$this->connect_shop();
		$this->post_form( array( CheckoutSettings::name( $key ) => '1' ), 'woocommerce-settings', '_wpnonce' );
		$this->open( 'advanced' );

		$this->assertTrue( $this->screen()->save( new Gateway() ) );

		foreach ( array( Options::DEBUG_LOG, Options::LOG_REQUESTS, Options::LOG_RESPONSES, Options::LOG_WEBHOOKS ) as $switch ) {
			$this->assertSame( $switch === $key ? 'yes' : 'no', $this->saved( $switch ), $switch );
		}
	}

	/**
	 * @return array<string, array{string, list<string>, string}>
	 */
	public static function refused_saves(): array {
		return array(
			'connection tab'    => array( 'connection', array( 'manage_woocommerce' ), 'woocommerce-settings' ),
			'webhooks tab'      => array( 'webhooks', array( 'manage_woocommerce' ), 'woocommerce-settings' ),
			'no capability'     => array( 'checkout', array(), 'woocommerce-settings' ),
			'bad nonce'         => array( 'checkout', array( 'manage_woocommerce' ), 'something-else' ),
			'no capability adv' => array( 'advanced', array( 'manage_options' ), 'woocommerce-settings' ),
		);
	}

	/**
	 * @param string       $tab          The tab.
	 * @param list<string> $capabilities The user's capabilities.
	 * @param string       $nonce        The nonce action posted.
	 */
	#[DataProvider( 'refused_saves' )]
	public function testSavesThatChangeNothing( string $tab, array $capabilities, string $nonce ): void {
		$this->connect_shop();
		$before             = $this->store;
		$this->capabilities = $capabilities;
		$this->post_form(
			array( ConnectForm::ENDPOINT => 'api.evil.example' ) + self::named(
				array(
					Options::ENABLED   => '1',
					Options::DEBUG_LOG => '1',
				)
			),
			$nonce,
			'_wpnonce'
		);
		$this->open( $tab );

		$this->assertFalse( $this->screen()->save( new Gateway() ) );
		$this->assertSame( $before, $this->store );
	}

	public function testActionsOnOtherPagesAreIgnored(): void {
		$this->post_form( array( 'routable_action' => 'disconnect' ), 'routable_settings' );
		$_GET = array( 'page' => 'wc-settings' );

		$this->screen()->handle_action();

		$this->addToAssertionCount( 1 );
	}

	public function testAGetIsIgnored(): void {
		$this->open();
		$_GET['routable_action'] = 'disconnect';

		$this->screen()->handle_action();

		$this->addToAssertionCount( 1 );
	}

	public function testActionsNeedTheCapability(): void {
		$this->connect_shop();
		$this->capabilities = array( 'edit_posts' );
		$this->post_form( array( 'routable_action' => 'disconnect' ), 'routable_settings' );
		$this->open();

		try {
			$this->screen()->handle_action();
			$this->fail( 'Expected wp_die.' );
		} catch ( Died $e ) {
			$this->assertTrue( Options::load()->is_connected() );
		}
	}

	public function testActionsNeedTheNonce(): void {
		$this->connect_shop();
		$this->post_form( array( 'routable_action' => 'disconnect' ), 'another_action' );
		$this->open();

		$this->expectException( Died::class );

		$this->screen()->handle_action();
	}

	public function testConnect(): void {
		$this->api->json( 'GET /account', FakeApi::account() );
		$this->post_form(
			array(
				'routable_action'       => 'connect',
				ConnectForm::ENDPOINT   => 'api.example.com',
				ConnectForm::SECRET_KEY => self::SECRET,
				ConnectForm::PUBLIC_KEY => self::PUBLIC,
			),
			'routable_settings'
		);
		$this->open();

		$url = $this->redirected( fn () => $this->screen()->handle_action() );

		$this->assertSame( SettingsScreen::url( 'connection' ), $url );
		$this->assertTrue( Options::load()->is_connected() );
		$this->assertSame(
			array(
				array(
					'type'    => 'success',
					'message' => 'Connected to Example Shop.',
				),
			),
			$this->flashed()
		);
	}

	public function testAFailedConnectKeepsWhatWasTypedButNeverTheSecretKey(): void {
		$this->api->error( 'GET /account', 401, 'authentication_error' );
		$this->post_form(
			array(
				'routable_action'       => 'connect',
				ConnectForm::ENDPOINT   => 'api.example.com',
				ConnectForm::SECRET_KEY => 'sk_test_wrong',
				ConnectForm::PUBLIC_KEY => self::PUBLIC,
			),
			'routable_settings'
		);
		$this->open();

		$this->redirected( fn () => $this->screen()->handle_action() );

		$flash = $this->transients['routable_notice_7'];
		$this->assertSame( 'secret_key', $flash['field'] );
		$this->assertSame( 'api.example.com', $flash['old'][ ConnectForm::ENDPOINT ] );
		$this->assertStringNotContainsString( 'sk_test_wrong', (string) json_encode( $flash ) );
		$this->assertFalse( Options::load()->is_connected() );
	}

	public function testAnEmptySecretKeyReusesTheSavedOneOnTheSameEndpoint(): void {
		$this->connect_shop();
		$this->api->json( 'GET /account', FakeApi::account() );
		$new_public = 'pk_test_' . str_repeat( 'b', 32 );
		$this->post_form(
			array(
				'routable_action'       => 'connect',
				ConnectForm::ENDPOINT   => 'https://api.example.com/',
				ConnectForm::SECRET_KEY => '',
				ConnectForm::PUBLIC_KEY => $new_public,
			),
			'routable_settings'
		);
		$this->open();

		$this->redirected( fn () => $this->screen()->handle_action() );

		$this->assertSame( 'Bearer ' . self::SECRET, $this->api->last()->header( 'Authorization' ) );
		$this->assertSame( $new_public, $this->saved( Options::PUBLIC_KEY ) );
	}

	public function testTheSavedSecretKeyIsNeverSentToAnotherEndpoint(): void {
		$this->connect_shop();
		$this->post_form(
			array(
				'routable_action'       => 'connect',
				ConnectForm::ENDPOINT   => 'api.evil.example',
				ConnectForm::SECRET_KEY => '',
				ConnectForm::PUBLIC_KEY => '',
			),
			'routable_settings'
		);
		$this->open();

		$this->redirected( fn () => $this->screen()->handle_action() );

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( self::ENDPOINT, $this->saved( Options::ENDPOINT ) );
		$this->assertSame( 'Enter a secret key that starts with sk_test_ or sk_live_.', $this->flashed()[0]['message'] );
	}

	public function testRefresh(): void {
		$this->connect_shop();
		$this->api->json( 'GET /account', FakeApi::account( array( 'name' => 'New Name' ) ) );
		$this->post_form( array( 'routable_action' => 'refresh' ), 'routable_settings' );
		$this->open();

		$this->assertSame( SettingsScreen::url( 'connection' ), $this->redirected( fn () => $this->screen()->handle_action() ) );

		$this->assertSame( 'New Name', $this->saved( Options::ACCOUNT_NAME ) );
		$this->assertSame( 'success', $this->flashed()[0]['type'] );
	}

	public function testARefreshThatFails(): void {
		$this->connect_shop();
		$this->api->error( 'GET /account', 401, 'authentication_error' );
		$this->post_form( array( 'routable_action' => 'refresh' ), 'routable_settings' );
		$this->open();

		$this->redirected( fn () => $this->screen()->handle_action() );

		$this->assertSame(
			array(
				array(
					'type'    => 'error',
					'message' => 'This secret key was not accepted.',
				),
			),
			$this->flashed()
		);
	}

	public function testDisconnectDeletesTheWebhookEndpointFirst(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				Options::WEBHOOK_SECRET      => 'whsec_1',
				Options::ENABLED             => 'yes',
			)
		);
		$this->api->raw( 'DELETE /webhook-endpoints/we_1', '', 204 );
		$this->post_form( array( 'routable_action' => 'disconnect' ), 'routable_settings' );
		$this->open();

		$this->assertSame( SettingsScreen::url( 'connection' ), $this->redirected( fn () => $this->screen()->handle_action() ) );

		$this->assertSame( 'DELETE', $this->api->last()->method );
		$this->assertSame( 'Bearer ' . self::SECRET, $this->api->last()->header( 'Authorization' ) );
		$options = Options::load();
		$this->assertFalse( $options->is_connected() );
		$this->assertSame( '', $options->get( Options::WEBHOOK_SECRET ) );
		$this->assertSame( 'no', $options->get( Options::ENABLED ) );
		$this->assertSame( 'Disconnected.', $this->flashed()[0]['message'] );
	}

	public function testSetUpWebhooks(): void {
		$this->connect_shop();
		$this->api
			->json( 'GET /webhook-endpoints', FakeApi::page( array() ) )
			->json( 'POST /webhook-endpoints', FakeApi::webhook_endpoint( array( 'secret' => 'whsec_new' ) ) );
		$this->post_form( array( 'routable_action' => 'webhooks_ensure' ), 'routable_settings' );
		$this->open( 'webhooks' );

		$this->assertSame( SettingsScreen::url( 'webhooks' ), $this->redirected( fn () => $this->screen()->handle_action() ) );

		$this->assertSame( 'we_1', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( 'whsec_new', $this->saved( Options::WEBHOOK_SECRET ) );
		$this->assertSame( 'Webhooks are set up.', $this->flashed()[0]['message'] );
		$this->assertStringNotContainsString( 'whsec_new', (string) json_encode( $this->transients ) );
	}

	public function testWebhooksOnAnHttpSite(): void {
		$this->connect_shop();
		Functions\when( 'rest_url' )->justReturn( 'http://shop.example/wp-json/routable/v1/webhook' );
		$this->post_form( array( 'routable_action' => 'webhooks_ensure' ), 'routable_settings' );
		$this->open( 'webhooks' );

		$this->redirected( fn () => $this->screen()->handle_action() );

		$this->assertSame( 'error', $this->flashed()[0]['type'] );
		$this->assertStringContainsString( 'https', $this->flashed()[0]['message'] );
	}

	/**
	 * Posts the connection form.
	 *
	 * @param string $endpoint The endpoint.
	 * @param string $secret   The secret key.
	 */
	private function submit_connection( string $endpoint, string $secret ): void {
		$this->post_form(
			array(
				'routable_action'       => 'connect',
				ConnectForm::ENDPOINT   => $endpoint,
				ConnectForm::SECRET_KEY => $secret,
				ConnectForm::PUBLIC_KEY => '',
			),
			'routable_settings'
		);
		$this->open();

		$this->redirected( fn () => $this->screen()->handle_action() );
	}

	/**
	 * What the fake API sends when the shop gets its new webhook.
	 */
	private function expect_new_webhook(): void {
		$this->api
			->json( 'GET /webhook-endpoints', FakeApi::page( array() ) )
			->json(
				'POST /webhook-endpoints',
				FakeApi::webhook_endpoint(
					array(
						'id'     => 'we_new',
						'secret' => 'whsec_new',
					)
				)
			);
	}

	/**
	 * The request of a method and path, with its key.
	 *
	 * @param string $call e.g. `DELETE /webhook-endpoints/we_old`.
	 */
	private function key_of( string $call ): string {
		[ $method, $path ] = explode( ' ', $call, 2 );
		foreach ( $this->api->requests as $request ) {
			if ( $request->method === $method && str_ends_with( $request->url, $path ) ) {
				return $request->header( 'Authorization' );
			}
		}
		$this->fail( 'Never called: ' . $call );
	}

	/**
	 * A new key on the same account: its webhook goes and a new one is made. The new key deletes it, as the old may be
	 * revoked already.
	 */
	public function testANewSecretKeyReplacesTheWebhook(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_old',
				Options::WEBHOOK_SECRET      => 'whsec_old',
			)
		);
		$this->api
			->json( 'GET /account', FakeApi::account() )
			->raw( 'DELETE /webhook-endpoints/we_old', '', 204 );
		$this->expect_new_webhook();

		$this->submit_connection( self::ENDPOINT, 'sk_test_rolled' );

		$this->assertSame( 'Bearer sk_test_rolled', $this->key_of( 'DELETE /webhook-endpoints/we_old' ) );
		$this->assertSame( 'we_new', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( 'whsec_new', $this->saved( Options::WEBHOOK_SECRET ) );
		$this->assertSame( array( 'success', 'success' ), array_column( $this->flashed(), 'type' ) );
	}

	/**
	 * Another account's key: the old account's webhook is deleted with the old key, which only it can do.
	 */
	public function testAnotherAccountsKeyDeletesTheOldWebhookWithTheOldKey(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_old',
				Options::WEBHOOK_SECRET      => 'whsec_old',
			)
		);
		$this->api
			->json( 'GET /account', FakeApi::account( array( 'id' => 'acct_2' ) ) )
			->raw( 'DELETE /webhook-endpoints/we_old', '', 204 );
		$this->expect_new_webhook();

		$this->submit_connection( self::ENDPOINT, 'sk_test_other' );

		$this->assertSame( 'Bearer ' . self::SECRET, $this->key_of( 'DELETE /webhook-endpoints/we_old' ) );
		$this->assertSame( 'we_new', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
	}

	/**
	 * The old key no longer works and the account is another's: nothing can delete it, so the merchant is told. The
	 * shop still gets its new webhook.
	 */
	public function testAnOldWebhookThatCantBeDeletedIsReported(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_old',
				Options::WEBHOOK_SECRET      => 'whsec_old',
			)
		);
		$this->api
			->json( 'GET /account', FakeApi::account( array( 'id' => 'acct_2' ) ) )
			->error( 'DELETE /webhook-endpoints/we_old', 401, 'authentication_error' );
		$this->expect_new_webhook();

		$this->submit_connection( self::ENDPOINT, 'sk_test_other' );

		$this->assertSame( 'we_new', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( array( 'success', 'warning', 'success' ), array_column( $this->flashed(), 'type' ) );
	}

	public function testAnOldWebhookAlreadyGoneIsFine(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_old',
				Options::WEBHOOK_SECRET      => 'whsec_old',
			)
		);
		$this->api
			->json( 'GET /account', FakeApi::account() )
			->error( 'DELETE /webhook-endpoints/we_old', 404, 'invalid_request_error', 'resource_missing' );
		$this->expect_new_webhook();

		$this->submit_connection( self::ENDPOINT, 'sk_test_rolled' );

		$this->assertSame( 'we_new', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( array( 'success', 'success' ), array_column( $this->flashed(), 'type' ) );
	}

	public function testTheSameKeyLeavesTheWebhookAlone(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_old',
				Options::WEBHOOK_SECRET      => 'whsec_old',
			)
		);
		$this->api->json( 'GET /account', FakeApi::account() );

		$this->submit_connection( self::ENDPOINT, self::SECRET );

		$this->assertCount( 1, $this->api->requests );
		$this->assertSame( 'we_old', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( 'whsec_old', $this->saved( Options::WEBHOOK_SECRET ) );
	}

	public function testANewKeyWithNoWebhookMakesNone(): void {
		$this->connect_shop();
		$this->api->json( 'GET /account', FakeApi::account() );

		$this->submit_connection( self::ENDPOINT, 'sk_test_rolled' );

		$this->assertCount( 1, $this->api->requests );
		$this->assertSame( '', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
	}

	public function testARefusedKeyLeavesTheWebhookAlone(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_old',
				Options::WEBHOOK_SECRET      => 'whsec_old',
			)
		);
		$this->api->error( 'GET /account', 401, 'authentication_error' );

		$this->submit_connection( self::ENDPOINT, 'sk_test_bad' );

		$this->assertCount( 1, $this->api->requests );
		$this->assertSame( 'we_old', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( self::SECRET, $this->saved( Options::SECRET_KEY ) );
	}

	public function testRecreateWebhooks(): void {
		$this->connect_shop(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_old',
				Options::WEBHOOK_SECRET      => 'whsec_old',
			)
		);
		$this->api
			->raw( 'DELETE /webhook-endpoints/we_old', '', 204 )
			->json( 'GET /webhook-endpoints', FakeApi::page( array() ) )
			->json(
				'POST /webhook-endpoints',
				FakeApi::webhook_endpoint(
					array(
						'id'     => 'we_new',
						'secret' => 'whsec_new',
					)
				)
			);
		$this->post_form( array( 'routable_action' => 'webhooks_recreate' ), 'routable_settings' );
		$this->open( 'webhooks' );

		$this->redirected( fn () => $this->screen()->handle_action() );

		$this->assertSame( 'we_new', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( 'success', $this->flashed()[0]['type'] );
	}

	public function testAnUnknownActionJustRedirects(): void {
		$this->connect_shop();
		$this->post_form( array( 'routable_action' => 'explode' ), 'routable_settings' );
		$this->open( 'checkout' );

		$this->assertSame( SettingsScreen::url( 'checkout' ), $this->redirected( fn () => $this->screen()->handle_action() ) );
		$this->assertSame( array(), $this->flashed() );
	}

	/**
	 * @return array<string, array{bool, string, list<string>, bool}>
	 */
	public static function setup_notices(): array {
		return array(
			'plugins, not connected' => array( false, 'plugins', array( 'manage_woocommerce' ), true ),
			'dashboard'              => array( false, 'dashboard', array( 'manage_woocommerce' ), true ),
			'woocommerce settings'   => array( false, 'woocommerce_page_wc-settings', array( 'manage_woocommerce' ), true ),
			'connected'              => array( true, 'plugins', array( 'manage_woocommerce' ), false ),
			'no capability'          => array( false, 'plugins', array( 'activate_plugins' ), false ),
			'another screen'         => array( false, 'edit-post', array( 'manage_woocommerce' ), false ),
		);
	}

	/**
	 * @param bool         $connected    Whether connected.
	 * @param string       $screen       The screen ID.
	 * @param list<string> $capabilities The user's capabilities.
	 * @param bool         $shown        Whether the notice shows.
	 */
	#[DataProvider( 'setup_notices' )]
	public function testSetupNotice( bool $connected, string $screen, array $capabilities, bool $shown ): void {
		if ( $connected ) {
			$this->connect_shop();
		}
		$this->capabilities = $capabilities;
		Functions\when( 'get_current_screen' )->justReturn( (object) array( 'id' => $screen ) );

		$html = $this->capture( fn () => $this->screen()->setup_notice() );

		if ( $shown ) {
			$this->assertStringContainsString( 'Routable is not connected yet.', $html );
			$this->assertStringContainsString( 'page=wp-routable-setup', $html );
		} else {
			$this->assertSame( '', $html );
		}
	}

	public function testNoSetupNoticeOnTheScreenItself(): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) array( 'id' => 'woocommerce_page_wc-settings' ) );
		$this->open();

		$this->assertSame( '', $this->capture( fn () => $this->screen()->setup_notice() ) );
	}

	public function testTheAdminBundleLoadsOnThisScreenOnly(): void {
		Functions\when( 'wp_enqueue_media' )->justReturn( null );
		$this->connect_shop();
		$scripts = array();
		Functions\when( 'wp_enqueue_style' )->justReturn( null );
		Functions\when( 'wp_set_script_translations' )->justReturn( true );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_enqueue_script' )->alias(
			function ( string $handle ) use ( &$scripts ): void {
				$scripts[] = $handle;
			}
		);
		$inline = '';
		Functions\when( 'wp_add_inline_script' )->alias(
			function ( string $handle, string $js ) use ( &$inline ): bool {
				$inline = $js;

				return true;
			}
		);

		$_GET = array( 'page' => 'wc-settings' );
		$this->screen()->enqueue();
		$this->assertSame( array(), $scripts );

		$this->open( 'checkout' );
		$this->screen()->enqueue();
		$this->assertSame( array( 'wp-routable-admin' ), $scripts );
		$this->assertStringStartsWith( 'window.routableAdmin = {"isPro":true,"hasPublicKey":true,', $inline );
		$this->assertStringNotContainsString( self::SECRET, $inline );
	}
}
