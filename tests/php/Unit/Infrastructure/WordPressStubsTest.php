<?php
/**
 * Tests for the WordPress class fakes under tests/php/Stubs/.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Infrastructure;

use Routable\Woo\Tests\TestCase;

final class WordPressStubsTest extends TestCase {

	public function testWpErrorHoldsCodesMessagesAndData(): void {
		$error = new \WP_Error( 'routable_refund', 'Refund failed.', array( 'status' => 400 ) );
		$error->add( 'routable_refund', 'Second line.' );
		$error->add( 'other', 'Other.' );

		$this->assertTrue( $error->has_errors() );
		$this->assertSame( 'routable_refund', $error->get_error_code() );
		$this->assertSame( array( 'routable_refund', 'other' ), $error->get_error_codes() );
		$this->assertSame( 'Refund failed.', $error->get_error_message() );
		$this->assertSame( 'Other.', $error->get_error_message( 'other' ) );
		$this->assertSame( array( 'Refund failed.', 'Second line.' ), $error->get_error_messages( 'routable_refund' ) );
		$this->assertSame( array( 'Refund failed.', 'Second line.', 'Other.' ), $error->get_error_messages() );
		$this->assertSame( array( 'status' => 400 ), $error->get_error_data() );
		$this->assertNull( $error->get_error_data( 'other' ) );
	}

	public function testAnEmptyWpErrorHasNoErrors(): void {
		$error = new \WP_Error();

		$this->assertFalse( $error->has_errors() );
		$this->assertSame( '', $error->get_error_code() );
		$this->assertSame( '', $error->get_error_message() );
	}

	public function testRestRequestHeadersAreCaseAndDashInsensitive(): void {
		$request = new \WP_REST_Request( 'POST', '/routable/v1/webhook' );
		$request->set_header( 'Webhook-Signature', 't=1,v1=abc' );
		$request->set_header( 'Content-Type', 'application/json' );

		$this->assertSame( 't=1,v1=abc', $request->get_header( 'webhook_signature' ) );
		$this->assertSame( 't=1,v1=abc', $request->get_header( 'WEBHOOK-SIGNATURE' ) );
		$this->assertNull( $request->get_header( 'missing' ) );
		$this->assertSame( array( 't=1,v1=abc' ), $request->get_headers()['webhook_signature'] );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( '/routable/v1/webhook', $request->get_route() );
	}

	public function testRestRequestKeepsTheRawBodyAndDecodesJson(): void {
		$request = new \WP_REST_Request( 'POST', '/routable/v1/webhook' );
		$request->set_header( 'content-type', 'application/json; charset=utf-8' );
		$request->set_body( '{"id":"evt_1","type":"payment.succeeded"}' );

		$this->assertSame( '{"id":"evt_1","type":"payment.succeeded"}', $request->get_body() );
		$this->assertSame(
			array(
				'id'   => 'evt_1',
				'type' => 'payment.succeeded',
			),
			$request->get_json_params()
		);
		$this->assertSame( 'evt_1', $request->get_param( 'id' ) );
	}

	public function testRestRequestParamsFollowWordPressOrder(): void {
		$request = new \WP_REST_Request( 'GET', '/routable/v1/orders/42/status' );
		$request->set_url_params( array( 'id' => '42' ) );
		$request->set_query_params(
			array(
				'key' => 'wc_order_abc',
				'id'  => 'from-query',
			)
		);
		$request->set_default_params( array( 'page' => 1 ) );

		$this->assertSame( 'from-query', $request->get_param( 'id' ) );
		$this->assertSame( 'wc_order_abc', $request['key'] );
		$this->assertSame( 1, $request->get_param( 'page' ) );
		$this->assertNull( $request->get_param( 'nope' ) );
		$this->assertTrue( $request->has_param( 'key' ) );
		$this->assertFalse( isset( $request['nope'] ) );
		$this->assertSame( array( 'id' => '42' ), $request->get_url_params() );

		$request['extra'] = 'set';
		$this->assertSame( 'set', $request->get_param( 'extra' ) );
	}

	public function testRestRequestBodyParamsOnlyCountForBodyMethods(): void {
		$post = new \WP_REST_Request( 'POST' );
		$post->set_body_params( array( 'a' => 'body' ) );
		$get = new \WP_REST_Request( 'GET' );
		$get->set_body_params( array( 'a' => 'body' ) );

		$this->assertSame( 'body', $post->get_param( 'a' ) );
		$this->assertNull( $get->get_param( 'a' ) );
	}

	public function testRestResponseCarriesDataStatusAndHeaders(): void {
		$response = new \WP_REST_Response( array( 'received' => true ), 200 );
		$response->header( 'Cache-Control', 'no-store' );

		$this->assertSame( array( 'received' => true ), $response->get_data() );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'Cache-Control' => 'no-store' ), $response->get_headers() );
		$this->assertFalse( $response->is_error() );

		$response->set_status( 400 );
		$response->set_data( array( 'code' => 'invalid_signature' ) );
		$this->assertTrue( $response->is_error() );
		$this->assertSame( array( 'code' => 'invalid_signature' ), $response->get_data() );
	}

	public function testRestResponseHeaderCanAppend(): void {
		$response = new \WP_REST_Response();
		$response->header( 'Vary', 'Accept' );
		$response->header( 'Vary', 'Origin', false );

		$this->assertSame( 'Accept, Origin', $response->get_headers()['Vary'] );
		$this->assertNull( $response->get_data() );
		$this->assertSame( 200, $response->get_status() );
	}

	public function testRestServerMethodConstants(): void {
		$this->assertSame( 'GET', \WP_REST_Server::READABLE );
		$this->assertSame( 'POST', \WP_REST_Server::CREATABLE );
		$this->assertSame( 'POST, PUT, PATCH', \WP_REST_Server::EDITABLE );
		$this->assertSame( 'DELETE', \WP_REST_Server::DELETABLE );
	}
}
