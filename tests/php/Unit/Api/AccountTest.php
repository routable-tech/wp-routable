<?php
/**
 * Tests for the GET /v1/account adapter.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Api;

use Routable\Woo\Vendor\Routable\Exception\AuthenticationException;
use Routable\Woo\Vendor\Routable\Exception\NotFoundException;
use Routable\Woo\Vendor\Routable\RoutableClient;
use Routable\Woo\Api\Account;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;

final class AccountTest extends TestCase {

	private FakeApi $api;

	protected function setUp(): void {
		parent::setUp();
		$this->api = new FakeApi();
	}

	/**
	 * The adapter over the fake API, as ClientFactory builds it.
	 *
	 * @param string $secret_key The key.
	 */
	private function account( string $secret_key = 'sk_test_abc123' ): Account {
		return ( new ClientFactory( new Options( array() ), $this->api ) )->account_for( 'https://api.example.com', $secret_key );
	}

	public function testRetrievesTheAccountWithTheKey(): void {
		$this->api->json( 'GET /account', FakeApi::account( array( 'mode' => 'lite' ) ) );

		$info = $this->account()->retrieve();

		$this->assertSame( 'acct_1', $info->id );
		$this->assertSame( 'Example Shop', $info->name );
		$this->assertSame( 'lite', $info->mode );
		$this->assertFalse( $info->livemode );
		$request = $this->api->last();
		$this->assertSame( 'GET', $request->method );
		$this->assertSame( 'https://api.example.com/v1/account', $request->url );
		$this->assertSame( 'Bearer sk_test_abc123', $request->header( 'Authorization' ) );
		$this->assertStringStartsWith( 'routable-php/', (string) $request->header( 'User-Agent' ) );
		$this->assertNull( $request->body );
	}

	public function testItWrapsTheSdksPublicAccountService(): void {
		$this->api->json( 'GET /account', FakeApi::account( array( 'livemode' => true ) ) );
		$client = new RoutableClient(
			'sk_live_abc123',
			array(
				'base_url'    => 'https://api.example.com/v1',
				'http_client' => $this->api,
			)
		);

		$info = ( new Account( $client ) )->retrieve();

		$this->assertTrue( $info->livemode );
		$this->assertSame( 'pro', $info->mode );
	}

	public function testABadKeyIsTheSdksAuthenticationError(): void {
		$this->api->error( 'GET /account', 401, 'authentication_error', 'invalid_api_key' );

		$this->expectException( AuthenticationException::class );

		$this->account( 'sk_test_bad' )->retrieve();
	}

	public function testAnEndpointWithoutTheRouteIsNotFound(): void {
		$this->expectException( NotFoundException::class );

		$this->account()->retrieve();
	}

	public function testAnAnswerThatIsNotAnAccountIsRefused(): void {
		$this->api->json( 'GET /account', array( 'object' => 'payment' ) );

		$this->expectException( \UnexpectedValueException::class );

		$this->account()->retrieve();
	}

	public function testAnUnknownModeIsRefused(): void {
		$this->api->json( 'GET /account', FakeApi::account( array( 'mode' => 'something_new' ) ) );

		$this->expectException( \UnexpectedValueException::class );

		$this->account()->retrieve();
	}

	public function testABodyThatIsNotJsonIsRefused(): void {
		$this->api->raw( 'GET /account', '<html>hello</html>' );

		$this->expectException( \UnexpectedValueException::class );

		$this->account()->retrieve();
	}

	public function testTheKeyNeverShowsInDebugOutput(): void {
		$dump = print_r( $this->account(), true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- What a debug dump shows.

		$this->assertStringNotContainsString( 'sk_test_abc123', $dump );
	}
}
