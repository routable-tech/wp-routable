<?php
/**
 * Tests for the SDK HttpClient fake: queued answers in order, every request recorded.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Infrastructure;

use Routable\Woo\Vendor\Routable\Exception\InvalidRequestException;
use Routable\Woo\Vendor\Routable\Exception\TransportException;
use Routable\Woo\Vendor\Routable\Http\Request;
use Routable\Woo\Vendor\Routable\Http\Response;
use Routable\Woo\Vendor\Routable\RoutableClient;
use Routable\Woo\Tests\Fakes\FakeHttpClient;
use Routable\Woo\Tests\TestCase;

final class FakeHttpClientTest extends TestCase {

	public function testAnswersInOrderAndRecordsEveryRequest(): void {
		$http = ( new FakeHttpClient() )
			->json( array( 'id' => 'pay_1' ) )
			->json( array( 'id' => 'pay_2' ), 201, array( 'Request-Id' => 'req_2' ) );

		$first  = $http->send( new Request( 'GET', 'https://api.example.com/v1/payments/pay_1' ) );
		$second = $http->send( new Request( 'POST', 'https://api.example.com/v1/payments', array( 'Content-Type' => 'application/json' ), '{"amount":100}' ) );

		$this->assertSame( 200, $first->status );
		$this->assertSame( '{"id":"pay_1"}', $first->body );
		$this->assertSame( 'application/json', $first->header( 'Content-Type' ) );
		$this->assertSame( 201, $second->status );
		$this->assertSame( 'req_2', $second->header( 'request-id' ) );

		$this->assertCount( 2, $http->requests() );
		$this->assertSame( 'GET', $http->request( 0 )->method );
		$this->assertSame( 'POST', $http->last()->method );
		$this->assertSame( '/v1/payments', $http->path( 1 ) );
		$this->assertSame( array( 'amount' => 100 ), $http->body( 1 ) );
		$this->assertSame( 0, $http->pending() );
	}

	public function testRawResponsesAndThrowablesAreQueuedToo(): void {
		$http = ( new FakeHttpClient() )
			->push( new Response( 204 ) )
			->fail( new TransportException( 'Could not connect.' ) );

		$this->assertSame( 204, $http->send( new Request( 'DELETE', 'https://api.example.com/v1/webhook-endpoints/we_1' ) )->status );
		$this->assertSame( 1, $http->pending() );

		$this->expectException( TransportException::class );
		$http->send( new Request( 'GET', 'https://api.example.com/v1/account' ) );
	}

	public function testApiErrorsUseTheApiErrorShape(): void {
		$http = ( new FakeHttpClient() )->error( 400, 'invalid_request_error', 'card_token_used', 'This card token was used already.', 'card_token' );

		$response = $http->send( new Request( 'POST', 'https://api.example.com/v1/payments' ) );

		$this->assertSame( 400, $response->status );
		$this->assertSame(
			array(
				'error' => array(
					'type'       => 'invalid_request_error',
					'code'       => 'card_token_used',
					'message'    => 'This card token was used already.',
					'param'      => 'card_token',
					'request_id' => 'req_fake',
				),
			),
			json_decode( $response->body, true )
		);
	}

	public function testAnEmptyQueueFailsTheTestLoudly(): void {
		$http = new FakeHttpClient();

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'No answer queued for GET /v1/account' );
		$http->send( new Request( 'GET', 'https://api.example.com/v1/account?expand=x' ) );
	}

	public function testABodyThatIsNotJsonReadsAsNull(): void {
		$http = ( new FakeHttpClient() )->json( array() );
		$http->send( new Request( 'GET', 'https://api.example.com/v1/account' ) );

		$this->assertNull( $http->body( 0 ) );
		$this->assertNull( $http->header( 0, 'Idempotency-Key' ) );
	}

	public function testWorksAsTheSdksTransport(): void {
		$http   = ( new FakeHttpClient() )
			->push( new Response( 204 ) )
			->error( 400, 'invalid_request_error', 'parameter_invalid', 'Bad.' );
		$client = new RoutableClient(
			'sk_test_abc',
			array(
				'base_url'    => 'https://api.example.com/v1',
				'http_client' => $http,
				'max_retries' => 0,
			)
		);

		$client->webhookEndpoints->delete( 'we_1' );
		$this->assertSame( 'DELETE', $http->request( 0 )->method );
		$this->assertSame( '/v1/webhook-endpoints/we_1', $http->path( 0 ) );
		$this->assertSame( 'Bearer sk_test_abc', $http->header( 0, 'authorization' ) );

		$this->expectException( InvalidRequestException::class );
		$client->webhookEndpoints->delete( 'we_2' );
	}
}
