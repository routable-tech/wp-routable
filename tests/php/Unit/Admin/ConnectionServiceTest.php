<?php
/**
 * Tests for checking and saving the connection.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Vendor\Routable\Exception\TransportException;
use Routable\Woo\Admin\ConnectionException;
use Routable\Woo\Admin\ConnectionService;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Unit\Api\FakeApi;

final class ConnectionServiceTest extends AdminTestCase {

	private function service(): ConnectionService {
		$options = Options::load();

		return new ConnectionService( $options, new ClientFactory( $options, $this->api ) );
	}

	/**
	 * Connects and returns the exception, failing when none was thrown.
	 *
	 * @param string $endpoint   The endpoint.
	 * @param string $secret     The secret key.
	 * @param string $public_key The public key.
	 */
	private function refused( string $endpoint, string $secret, string $public_key ): ConnectionException {
		try {
			$this->service()->connect( $endpoint, $secret, $public_key );
		} catch ( ConnectionException $e ) {
			return $e;
		}
		$this->fail( 'Expected the connection to be refused.' );
	}

	public function testConnectChecksTheAccountAndSavesEverything(): void {
		$this->api->json( 'GET /account', FakeApi::account() );

		$info = $this->service()->connect( 'http://API.example.com/v1/', ' ' . self::SECRET . ' ', self::PUBLIC );

		$this->assertSame( 'acct_1', $info->id );
		$this->assertSame( 'https://api.example.com/v1/account', $this->api->last()->url );
		$this->assertSame( 'Bearer ' . self::SECRET, $this->api->last()->header( 'Authorization' ) );
		$this->assertSame( self::ENDPOINT, $this->saved( Options::ENDPOINT ) );
		$this->assertSame( self::SECRET, $this->saved( Options::SECRET_KEY ) );
		$this->assertSame( self::PUBLIC, $this->saved( Options::PUBLIC_KEY ) );
		$this->assertSame( 'acct_1', $this->saved( Options::ACCOUNT_ID ) );
		$this->assertSame( 'Example Shop', $this->saved( Options::ACCOUNT_NAME ) );
		$this->assertSame( 'pro', $this->saved( Options::ACCOUNT_MODE ) );
		$this->assertSame( 'no', $this->saved( Options::ACCOUNT_LIVEMODE ) );
		$this->assertTrue( Options::load()->is_connected() );
	}

	public function testALiveConnection(): void {
		$this->api->json( 'GET /account', FakeApi::account( array( 'livemode' => true ) ) );

		$this->service()->connect( 'api.example.com', 'sk_live_abc', 'pk_live_' . str_repeat( 'B', 32 ) );

		$this->assertSame( 'yes', $this->saved( Options::ACCOUNT_LIVEMODE ) );
	}

	public function testThePublicKeyIsOptional(): void {
		$this->api->json( 'GET /account', FakeApi::account() );

		$this->service()->connect( 'api.example.com', self::SECRET, '  ' );

		$this->assertSame( '', $this->saved( Options::PUBLIC_KEY ) );
		$this->assertTrue( Options::load()->is_connected() );
	}

	public function testALiteAccountGoesBackToRedirect(): void {
		$this->save( array( Options::INTEGRATION => 'inline' ) );
		$this->api->json( 'GET /account', FakeApi::account( array( 'mode' => 'lite' ) ) );

		$this->service()->connect( 'api.example.com', self::SECRET, self::PUBLIC );

		$this->assertSame( 'redirect', $this->saved( Options::INTEGRATION ) );
		$this->assertSame( 'lite', $this->saved( Options::ACCOUNT_MODE ) );
	}

	public function testAProAccountKeepsInline(): void {
		$this->save( array( Options::INTEGRATION => 'inline' ) );
		$this->api->json( 'GET /account', FakeApi::account() );

		$this->service()->connect( 'api.example.com', self::SECRET, self::PUBLIC );

		$this->assertSame( 'inline', $this->saved( Options::INTEGRATION ) );
	}

	public function testReconnectingTheSameAccountKeepsItsChoices(): void {
		$this->connect_shop(
			array(
				Options::ROUTING_PROFILE     => 'rp_1',
				Options::CHECKOUT_BRAND      => 'cb_1',
				Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				Options::WEBHOOK_SECRET      => 'whsec_1',
			)
		);
		$this->api->json( 'GET /account', FakeApi::account() );

		$this->service()->connect( 'api.example.com', 'sk_test_rolled', self::PUBLIC );

		$this->assertSame( 'sk_test_rolled', $this->saved( Options::SECRET_KEY ) );
		$this->assertSame( 'rp_1', $this->saved( Options::ROUTING_PROFILE ) );
		$this->assertSame( 'cb_1', $this->saved( Options::CHECKOUT_BRAND ) );
		$this->assertSame( 'we_1', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( 'whsec_1', $this->saved( Options::WEBHOOK_SECRET ) );
	}

	/**
	 * @return array<string, array{string, string, array<string, mixed>}>
	 */
	public static function other_accounts(): array {
		return array(
			'another account'  => array( 'api.example.com', self::SECRET, array( 'id' => 'acct_2' ) ),
			'another endpoint' => array( 'api.other.example', self::SECRET, array() ),
			'another mode'     => array( 'api.example.com', 'sk_live_abc', array( 'livemode' => true ) ),
		);
	}

	/**
	 * @param string               $endpoint The endpoint.
	 * @param string               $secret   The secret key.
	 * @param array<string, mixed> $account  The account answered.
	 */
	#[DataProvider( 'other_accounts' )]
	public function testConnectingSomethingElseClearsTheOldChoices( string $endpoint, string $secret, array $account ): void {
		$this->connect_shop(
			array(
				Options::ROUTING_PROFILE     => 'rp_1',
				Options::CHECKOUT_BRAND      => 'cb_1',
				Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				Options::WEBHOOK_SECRET      => 'whsec_1',
			)
		);
		$this->api->json( 'GET /account', FakeApi::account( $account ) );

		$this->service()->connect( $endpoint, $secret, '' );

		$this->assertSame( '', $this->saved( Options::ROUTING_PROFILE ) );
		$this->assertSame( '', $this->saved( Options::CHECKOUT_BRAND ) );
		$this->assertSame( '', $this->saved( Options::WEBHOOK_ENDPOINT_ID ) );
		$this->assertSame( '', $this->saved( Options::WEBHOOK_SECRET ) );
	}

	/**
	 * @return array<string, array{string, string, string, string, string}>
	 */
	public static function bad_input(): array {
		$pk = 'pk_test_' . str_repeat( 'a', 32 );

		return array(
			'no endpoint'              => array( '', self::SECRET, $pk, 'endpoint', 'Enter the API endpoint, e.g. api.example.com.' ),
			'not an api host'          => array( 'example.com', self::SECRET, $pk, 'endpoint', 'Enter the API endpoint, e.g. api.example.com.' ),
			'no secret key'            => array( 'api.example.com', '', $pk, 'secret_key', 'Enter a secret key that starts with sk_test_ or sk_live_.' ),
			'public key as secret'     => array( 'api.example.com', $pk, $pk, 'secret_key', 'Enter a secret key that starts with sk_test_ or sk_live_.' ),
			'restricted key'           => array( 'api.example.com', 'rk_test_abc', $pk, 'secret_key', 'Enter a secret key that starts with sk_test_ or sk_live_.' ),
			'secret key with a space'  => array( 'api.example.com', 'sk_test_ab c', $pk, 'secret_key', 'Enter a secret key that starts with sk_test_ or sk_live_.' ),
			'secret key symbols'       => array( 'api.example.com', 'sk_test_ab<c', $pk, 'secret_key', 'Enter a secret key that starts with sk_test_ or sk_live_.' ),
			'secret key prefix only'   => array( 'api.example.com', 'sk_test_', $pk, 'secret_key', 'Enter a secret key that starts with sk_test_ or sk_live_.' ),
			'secret as public'         => array( 'api.example.com', self::SECRET, self::SECRET, 'public_key', 'Enter the whole public key from Developers in your Routable dashboard: pk_test_ or pk_live_ followed by 32 letters and digits.' ),
			'public key too short'     => array( 'api.example.com', self::SECRET, 'pk_test_' . str_repeat( 'a', 31 ), 'public_key', 'Enter the whole public key from Developers in your Routable dashboard: pk_test_ or pk_live_ followed by 32 letters and digits.' ),
			'public key too long'      => array( 'api.example.com', self::SECRET, 'pk_test_' . str_repeat( 'a', 33 ), 'public_key', 'Enter the whole public key from Developers in your Routable dashboard: pk_test_ or pk_live_ followed by 32 letters and digits.' ),
			'public key symbols'       => array( 'api.example.com', self::SECRET, 'pk_test_' . str_repeat( '-', 32 ), 'public_key', 'Enter the whole public key from Developers in your Routable dashboard: pk_test_ or pk_live_ followed by 32 letters and digits.' ),
			'test secret, live public' => array( 'api.example.com', self::SECRET, 'pk_live_' . str_repeat( 'a', 32 ), 'public_key', 'The secret key and the public key are from different environments.' ),
			'live secret, test public' => array( 'api.example.com', 'sk_live_abc', $pk, 'public_key', 'The secret key and the public key are from different environments.' ),
		);
	}

	#[DataProvider( 'bad_input' )]
	public function testBadInputIsRefusedBeforeAnyRequest( string $endpoint, string $secret, string $public_key, string $field, string $message ): void {
		$e = $this->refused( $endpoint, $secret, $public_key );

		$this->assertSame( $field, $e->field );
		$this->assertSame( $message, $e->getMessage() );
		$this->assertSame( array(), $this->api->requests );
		$this->assertArrayNotHasKey( Options::OPTION, $this->store );
	}

	/**
	 * @return array<string, array{callable(FakeApi): void, string, string}>
	 */
	public static function api_failures(): array {
		return array(
			'key refused'          => array( static fn ( FakeApi $api ) => $api->error( 'GET /account', 401, 'authentication_error', 'invalid_api_key' ), 'secret_key', 'This secret key was not accepted.' ),
			'key not allowed'      => array( static fn ( FakeApi $api ) => $api->error( 'GET /account', 403, 'permission_error', 'forbidden' ), 'secret_key', 'This secret key cannot read the account. Use a key with full access.' ),
			'no such route'        => array( static fn () => null, 'endpoint', 'No Routable API answered at this endpoint.' ),
			'a web page'           => array( static fn ( FakeApi $api ) => $api->raw( 'GET /account', '<html></html>' ), 'endpoint', 'No Routable API answered at this endpoint.' ),
			'a web page not found' => array( static fn ( FakeApi $api ) => $api->raw( 'GET /account', '<html></html>', 404 ), 'endpoint', 'No Routable API answered at this endpoint.' ),
			'not an account'       => array( static fn ( FakeApi $api ) => $api->json( 'GET /account', array( 'object' => 'list' ) ), 'endpoint', 'No Routable API answered at this endpoint.' ),
			'another API error'    => array( static fn ( FakeApi $api ) => $api->error( 'GET /account', 400, 'invalid_request_error', 'bad' ), '', 'Routable could not check the connection. Please try again.' ),
			'livemode mismatch'    => array( static fn ( FakeApi $api ) => $api->json( 'GET /account', FakeApi::account( array( 'livemode' => true ) ) ), 'secret_key', 'This key does not match the environment of the endpoint.' ),
		);
	}

	/**
	 * @param callable(FakeApi): void $answer  Sets the API's answer.
	 * @param string                  $field   The field marked.
	 * @param string                  $message The message.
	 */
	#[DataProvider( 'api_failures' )]
	public function testApiFailuresSaveNothingAndNeverShowTheRawMessage( callable $answer, string $field, string $message ): void {
		$answer( $this->api );

		$e = $this->refused( 'api.example.com', self::SECRET, self::PUBLIC );

		$this->assertSame( $field, $e->field );
		$this->assertSame( $message, $e->getMessage() );
		$this->assertStringNotContainsString( 'sk_test', $e->getMessage() );
		$this->assertArrayNotHasKey( Options::OPTION, $this->store );
	}

	public function testAnUnreachableEndpoint(): void {
		$this->api->unreachable( 'GET /account' );

		$e = $this->refused( 'api.example.com', self::SECRET, self::PUBLIC );

		$this->assertSame( 'endpoint', $e->field );
		$this->assertSame( 'The endpoint could not be reached. Check it and try again.', $e->getMessage() );
		$this->assertInstanceOf( TransportException::class, $e->getPrevious() );
	}

	public function testRefreshSavesTheAccountAgain(): void {
		$this->connect_shop( array( Options::INTEGRATION => 'inline' ) );
		$this->api->json(
			'GET /account',
			FakeApi::account(
				array(
					'name' => 'Renamed',
					'mode' => 'lite',
				)
			)
		);

		$info = $this->service()->refresh();

		$this->assertSame( 'Renamed', $info->name );
		$this->assertSame( 'Renamed', $this->saved( Options::ACCOUNT_NAME ) );
		$this->assertSame( 'lite', $this->saved( Options::ACCOUNT_MODE ) );
		$this->assertSame( 'redirect', $this->saved( Options::INTEGRATION ) );
		$this->assertSame( 'Bearer ' . self::SECRET, $this->api->last()->header( 'Authorization' ) );
	}

	public function testRefreshNeedsAConnection(): void {
		$this->expectException( ConnectionException::class );
		$this->expectExceptionMessage( 'Connect your Routable account first.' );

		$this->service()->refresh();
	}

	public function testRefreshWithARevokedKey(): void {
		$this->connect_shop();
		$this->api->error( 'GET /account', 401, 'authentication_error', 'invalid_api_key' );

		$this->expectException( ConnectionException::class );
		$this->expectExceptionMessage( 'This secret key was not accepted.' );

		$this->service()->refresh();
	}

	public function testDisconnectClearsKeysAndAccountButKeepsTheEndpoint(): void {
		$this->connect_shop(
			array(
				Options::ENABLED             => 'yes',
				Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				Options::WEBHOOK_SECRET      => 'whsec_1',
				Options::ROUTING_PROFILE     => 'rp_1',
			)
		);

		$this->service()->disconnect();

		$options = Options::load();
		$this->assertFalse( $options->is_connected() );
		$this->assertSame( self::ENDPOINT, $options->endpoint() );
		foreach ( array( Options::SECRET_KEY, Options::PUBLIC_KEY, Options::ACCOUNT_ID, Options::ACCOUNT_NAME, Options::ACCOUNT_MODE, Options::WEBHOOK_ENDPOINT_ID, Options::WEBHOOK_SECRET ) as $key ) {
			$this->assertSame( '', $options->get( $key ), $key );
		}
		$this->assertSame( 'no', $options->get( Options::ACCOUNT_LIVEMODE ) );
		$this->assertSame( 'no', $options->get( Options::ENABLED ) );
		$this->assertSame( 'rp_1', $options->get( Options::ROUTING_PROFILE ) );
		$this->assertSame( 'a1b2c3d4e5f6', $options->install_id() );
	}

	public function testRoutingProfilesListEveryPage(): void {
		$this->connect_shop();
		$this->api
			->json( 'GET /routing-profiles', FakeApi::page( array( FakeApi::routing_profile( 'rp_1', 'Europe' ), FakeApi::routing_profile( 'rp_2', 'US' ) ), true ) )
			->json( 'GET /routing-profiles', FakeApi::page( array( FakeApi::routing_profile( 'rp_3', 'Rest' ) ) ) );

		$this->assertSame(
			array(
				''     => 'Account default',
				'rp_1' => 'Europe',
				'rp_2' => 'US',
				'rp_3' => 'Rest',
			),
			$this->service()->routing_profiles()
		);
		$this->assertCount( 2, $this->api->requests );
		$this->assertStringContainsString( 'starting_after=rp_2', $this->api->last()->url );
	}

	public function testCheckoutBrandsListEveryPage(): void {
		$this->connect_shop();
		$this->api
			->json( 'GET /checkout-brands', FakeApi::page( array( FakeApi::checkout_brand( 'cb_1', 'Main' ) ), true ) )
			->json( 'GET /checkout-brands', FakeApi::page( array( FakeApi::checkout_brand( 'cb_2', 'Outlet' ) ) ) );

		$this->assertSame(
			array(
				''     => 'Account default',
				'cb_1' => 'Main',
				'cb_2' => 'Outlet',
			),
			$this->service()->checkout_brands()
		);
	}

	public function testPickersNeedAConnection(): void {
		try {
			$this->service()->routing_profiles();
			$this->fail( 'Expected a refusal.' );
		} catch ( ConnectionException $e ) {
			$this->assertSame( 'Connect your Routable account first.', $e->getMessage() );
		}

		$this->expectException( ConnectionException::class );
		$this->service()->checkout_brands();
	}

	public function testPickersWhenTheApiFails(): void {
		$this->connect_shop();
		$this->api->error( 'GET /routing-profiles', 401, 'authentication_error', 'invalid_api_key' );
		$this->api->error( 'GET /checkout-brands', 400, 'invalid_request_error', 'bad' );

		try {
			$this->service()->routing_profiles();
			$this->fail( 'Expected a refusal.' );
		} catch ( ConnectionException $e ) {
			$this->assertSame( 'Routable could not load the list. Please try again.', $e->getMessage() );
		}

		$this->expectException( ConnectionException::class );
		$this->expectExceptionMessage( 'Routable could not load the list. Please try again.' );
		$this->service()->checkout_brands();
	}
}
