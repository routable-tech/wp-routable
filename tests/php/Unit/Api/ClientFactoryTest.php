<?php
/**
 * Tests for the SDK client factory.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Api\NotConnectedException;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;

final class ClientFactoryTest extends TestCase {

	private FakeApi $api;

	protected function setUp(): void {
		parent::setUp();
		$this->api = new FakeApi();
	}

	/**
	 * @param array<string, string> $override Settings to change.
	 */
	private static function connected( array $override = array() ): Options {
		return new Options(
			$override + array(
				Options::ENDPOINT     => 'https://api.example.com:8443',
				Options::SECRET_KEY   => 'sk_live_abc123',
				Options::ACCOUNT_ID   => 'acct_1',
				Options::ACCOUNT_MODE => 'pro',
			)
		);
	}

	public function testTheClientUsesTheSavedEndpointKeyAndTransport(): void {
		$this->api->json( 'GET /routing-profiles', FakeApi::page( array() ) );

		$client = ( new ClientFactory( self::connected(), $this->api ) )->client();
		$client->routingProfiles->list();

		$this->assertSame( 'https://api.example.com:8443/v1', $client->baseUrl() );
		$this->assertStringStartsWith( 'https://api.example.com:8443/v1/routing-profiles', $this->api->last()->url );
		$this->assertSame( 'Bearer sk_live_abc123', $this->api->last()->header( 'Authorization' ) );
	}

	public function testTheClientWorksWithoutAnInjectedTransport(): void {
		$client = ( new ClientFactory( self::connected() ) )->client();

		$this->assertSame( 'https://api.example.com:8443/v1', $client->baseUrl() );
	}

	/**
	 * @return array<string, array{array<string, string>}>
	 */
	public static function not_connected(): array {
		return array(
			'nothing saved' => array(
				array(
					Options::ENDPOINT   => '',
					Options::SECRET_KEY => '',
					Options::ACCOUNT_ID => '',
				),
			),
			'no endpoint'   => array( array( Options::ENDPOINT => '' ) ),
			'no key'        => array( array( Options::SECRET_KEY => '' ) ),
			'no account'    => array( array( Options::ACCOUNT_ID => '' ) ),
		);
	}

	/**
	 * @param array<string, string> $override Settings to change.
	 */
	#[DataProvider( 'not_connected' )]
	public function testNoClientWithoutAConnection( array $override ): void {
		$this->expectException( NotConnectedException::class );

		( new ClientFactory( self::connected( $override ), $this->api ) )->client();
	}

	/**
	 * @param array<string, string> $override Settings to change.
	 */
	#[DataProvider( 'not_connected' )]
	public function testNoAccountAdapterWithoutAConnection( array $override ): void {
		$this->expectException( NotConnectedException::class );

		( new ClientFactory( self::connected( $override ), $this->api ) )->account();
	}

	public function testAClientForCredentialsBeingChecked(): void {
		$this->api->json( 'GET /checkout-brands', FakeApi::page( array() ) );

		$client = ( new ClientFactory( new Options( array() ), $this->api ) )->client_for( 'https://api.other.example', 'sk_test_new' );
		$client->checkoutBrands->list();

		$this->assertSame( 'https://api.other.example/v1', $client->baseUrl() );
		$this->assertSame( 'Bearer sk_test_new', $this->api->last()->header( 'Authorization' ) );
	}

	public function testTheSavedAccount(): void {
		$this->api->json( 'GET /account', FakeApi::account() );

		$info = ( new ClientFactory( self::connected(), $this->api ) )->account()->retrieve();

		$this->assertSame( 'acct_1', $info->id );
		$this->assertSame( 'https://api.example.com:8443/v1/account', $this->api->last()->url );
		$this->assertSame( 'Bearer sk_live_abc123', $this->api->last()->header( 'Authorization' ) );
	}

	public function testTheAccountForCredentialsBeingChecked(): void {
		$this->api->json( 'GET /account', FakeApi::account() );

		( new ClientFactory( new Options( array() ), $this->api ) )->account_for( 'https://api.other.example', 'sk_test_new' )->retrieve();

		$this->assertSame( 'https://api.other.example/v1/account', $this->api->last()->url );
		$this->assertSame( 'Bearer sk_test_new', $this->api->last()->header( 'Authorization' ) );
	}

	public function testABadSavedEndpointIsNotConnected(): void {
		$this->expectException( NotConnectedException::class );

		( new ClientFactory( self::connected( array( Options::ENDPOINT => 'not-a-url' ) ), $this->api ) )->client();
	}

	public function testTheWorstCaseCoversEveryTryAndWait(): void {
		$this->assertGreaterThanOrEqual( ClientFactory::TIMEOUT * ( ClientFactory::MAX_RETRIES + 1 ), ClientFactory::WORST_CASE_SECONDS );
	}

	public function testABadOriginIsTheSdksError(): void {
		$this->expectException( \Routable\Woo\Vendor\Routable\Exception\InvalidArgumentException::class );

		( new ClientFactory( new Options( array() ), $this->api ) )->client_for( '', 'sk_test_new' );
	}
}
