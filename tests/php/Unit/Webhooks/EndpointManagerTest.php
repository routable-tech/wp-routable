<?php
/**
 * Tests for EndpointManager.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Webhooks;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Unit\Api\FakeApi;
use Routable\Woo\Tests\Unit\Payments\PaymentsTestCase;
use Routable\Woo\Webhooks\EndpointManager;

final class EndpointManagerTest extends PaymentsTestCase {

	private const URL = 'https://shop.example/wp-json/routable/v1/webhook';

	/** A newly created endpoint's fields. */
	private const NEW_ENDPOINT = array(
		'id'     => 'we_2',
		'secret' => 'whsec_new',
	);

	/**
	 * Every value saved with update_option, in order.
	 *
	 * @var list<array<string, string>>
	 */
	private array $saved = array();

	private string $rest_url = self::URL;

	protected function setUp(): void {
		parent::setUp();
		$this->saved    = array();
		$this->rest_url = self::URL;
		Functions\when( 'rest_url' )->alias(
			function ( string $path ): string {
				$this->assertSame( 'routable/v1/webhook', $path );

				return $this->rest_url;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( string $name, $value ): bool {
				$this->assertSame( Options::OPTION, $name );
				$this->saved[] = $value;

				return true;
			}
		);
	}

	/**
	 * The manager over the fake API.
	 *
	 * @param array<string, string> $override Settings to change.
	 */
	private function manager( array $override = array() ): EndpointManager {
		$none    = array(
			Options::WEBHOOK_ENDPOINT_ID => '',
			Options::WEBHOOK_SECRET      => '',
		);
		$options = $this->options( $override + $none );

		return new EndpointManager( $options, $this->clients( $options ), $this->logger( $options ) );
	}

	/**
	 * A manager whose endpoint is saved.
	 *
	 * @param string $secret The saved secret.
	 */
	private function saved_manager( string $secret = 'whsec_saved' ): EndpointManager {
		return $this->manager(
			array(
				Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				Options::WEBHOOK_SECRET      => $secret,
			)
		);
	}

	/**
	 * The last settings saved.
	 *
	 * @return array<string, string>
	 */
	private function last_saved(): array {
		$this->assertNotSame( array(), $this->saved, 'Nothing was saved.' );

		return $this->saved[ count( $this->saved ) - 1 ];
	}

	/**
	 * The method and path of every request.
	 *
	 * @return list<string>
	 */
	private function routes(): array {
		return array_map(
			static fn ( $request ): string => $request->method . ' ' . preg_replace( '#^.*?/v1#', '', (string) parse_url( $request->url, PHP_URL_PATH ) ),
			$this->api->requests
		);
	}

	public function testUrlIsTheRestRoute(): void {
		$this->assertSame( self::URL, $this->manager()->url() );
	}

	public function testEventsAreTheOnesThePluginActsOn(): void {
		foreach ( EndpointManager::EVENTS as $event ) {
			$this->assertNotSame( \Routable\Woo\Vendor\Routable\Enum\EventType::Unknown, \Routable\Woo\Vendor\Routable\Enum\EventType::fromApi( $event ), $event );
		}
		$this->assertContains( 'payment.succeeded', EndpointManager::EVENTS );
		$this->assertContains( 'payment.partially_paid', EndpointManager::EVENTS );
		$this->assertContains( 'payment.late_payment', EndpointManager::EVENTS );
		$this->assertContains( 'refund.failed', EndpointManager::EVENTS );
		$this->assertContains( 'dispute.opened', EndpointManager::EVENTS );
		$this->assertContains( 'dispute.won', EndpointManager::EVENTS );
		$this->assertContains( 'dispute.lost', EndpointManager::EVENTS );
	}

	public function testAnHttpSiteIsRefusedWithoutACall(): void {
		$this->rest_url = 'http://shop.example/wp-json/routable/v1/webhook';

		try {
			$this->manager()->ensure();
			$this->fail( 'No exception.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'https', $e->getMessage() );
		}
		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array(), $this->saved );
	}

	public function testNotConnectedIsAShortMessage(): void {
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Connect your Routable account first.' );

		$this->manager( array( Options::SECRET_KEY => '' ) )->ensure();
	}

	public function testCreatesTheEndpointAndSavesItsSecret(): void {
		$this->api->json( 'GET /webhook-endpoints', FakeApi::page( array() ) );
		$this->api->json( 'POST /webhook-endpoints', self::endpoint_json( array( 'secret' => 'whsec_new' ) ), 201 );

		$endpoint = $this->manager()->ensure();

		$this->assertSame( 'we_1', $endpoint->id );
		$this->assertSame( array( 'GET /webhook-endpoints', 'POST /webhook-endpoints' ), $this->routes() );
		$this->assertSame(
			array(
				'url'            => self::URL,
				'enabled_events' => EndpointManager::EVENTS,
				'description'    => 'WooCommerce',
			),
			$this->last_body()
		);
		$this->assertSame( 'we_1', $this->last_saved()[ Options::WEBHOOK_ENDPOINT_ID ] );
		$this->assertSame( 'whsec_new', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
		$this->assertStringNotContainsString( 'whsec_new', $this->log_text() );
	}

	public function testASavedEnabledEndpointAtThisUrlIsKept(): void {
		$this->api->json( 'GET /webhook-endpoints/we_1', self::endpoint_json() );

		$endpoint = $this->saved_manager()->ensure();

		$this->assertSame( 'we_1', $endpoint->id );
		$this->assertSame( array( 'GET /webhook-endpoints/we_1' ), $this->routes() );
		$this->assertSame( array(), $this->saved );
	}

	/**
	 * Saved endpoints that need a change.
	 *
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function stale(): iterable {
		yield 'disabled' => array( array( 'status' => 'disabled' ) );
		yield 'another url' => array( array( 'url' => 'https://old.example/wp-json/routable/v1/webhook' ) );
		yield 'missing events' => array( array( 'enabled_events' => array( 'payment.succeeded' ) ) );
	}

	/**
	 * A saved endpoint that's off, elsewhere or short of events is put right, keeping its secret.
	 *
	 * @param array<string, mixed> $fields How the API has it.
	 */
	#[DataProvider( 'stale' )]
	public function testAStaleSavedEndpointIsUpdated( array $fields ): void {
		$this->api->json( 'GET /webhook-endpoints/we_1', self::endpoint_json( $fields ) );
		$this->api->json( 'PATCH /webhook-endpoints/we_1', self::endpoint_json() );

		$endpoint = $this->saved_manager()->ensure();

		$this->assertSame( 'enabled', $endpoint->status->value );
		$this->assertSame( array( 'GET /webhook-endpoints/we_1', 'PATCH /webhook-endpoints/we_1' ), $this->routes() );
		$this->assertSame(
			array(
				'url'            => self::URL,
				'enabled_events' => EndpointManager::EVENTS,
				'status'         => 'enabled',
			),
			$this->last_body()
		);
		$this->assertSame( array(), $this->saved );
	}

	/**
	 * A store set up by an earlier version: its endpoint gains the events this one acts on, and nothing else changes.
	 */
	public function testAddEventsKeepsTheMerchantsOwnAndEverythingElse(): void {
		$this->api->json(
			'GET /webhook-endpoints/we_1',
			self::endpoint_json(
				array(
					'status'         => 'disabled',
					'enabled_events' => array( 'customer.created', 'payment.succeeded' ),
				)
			)
		);
		$this->api->json( 'PATCH /webhook-endpoints/we_1', self::endpoint_json() );

		$this->saved_manager()->add_events();

		$this->assertSame( array( 'GET /webhook-endpoints/we_1', 'PATCH /webhook-endpoints/we_1' ), $this->routes() );
		$this->assertSame( array( 'enabled_events' => array_merge( array( 'customer.created', 'payment.succeeded' ), array_values( array_diff( EndpointManager::EVENTS, array( 'payment.succeeded' ) ) ) ) ), $this->last_body() );
		$this->assertSame( array(), $this->saved );
	}

	/**
	 * @return iterable<string, array{list<string>}>
	 */
	public static function complete(): iterable {
		yield 'all of them' => array( EndpointManager::EVENTS );
		yield 'every event' => array( array( '*' ) );
	}

	/**
	 * @param list<string> $events What it takes.
	 */
	#[DataProvider( 'complete' )]
	public function testAddEventsChangesNothingWhenNoneIsMissing( array $events ): void {
		$this->api->json( 'GET /webhook-endpoints/we_1', self::endpoint_json( array( 'enabled_events' => $events ) ) );

		$this->saved_manager()->add_events();

		$this->assertSame( array( 'GET /webhook-endpoints/we_1' ), $this->routes() );
	}

	public function testAddEventsNeverMakesAnEndpoint(): void {
		$this->manager()->add_events();
		$this->assertSame( array(), $this->routes(), 'none saved' );

		$this->api->error( 'GET /webhook-endpoints/we_1', 404, 'invalid_request_error' );
		$this->saved_manager()->add_events();
		$this->assertSame( array( 'GET /webhook-endpoints/we_1' ), $this->routes(), 'deleted by the merchant' );
	}

	public function testAddEventsRefusedIsOnlyLogged(): void {
		$this->api->json( 'GET /webhook-endpoints/we_1', self::endpoint_json( array( 'enabled_events' => array( 'payment.succeeded' ) ) ) );
		$this->api->error( 'PATCH /webhook-endpoints/we_1', 403, 'permission_error' );

		$this->saved_manager()->add_events();

		$this->assertStringContainsString( 'Webhook events not added', $this->log_text() );
		$this->manager( array( Options::SECRET_KEY => '' ) )->add_events();
	}

	public function testAnEndpointTakingEveryEventIsKept(): void {
		$this->api->json( 'GET /webhook-endpoints/we_1', self::endpoint_json( array( 'enabled_events' => array( '*' ) ) ) );

		$this->saved_manager()->ensure();

		$this->assertSame( array( 'GET /webhook-endpoints/we_1' ), $this->routes() );
	}

	public function testASavedEndpointWithoutItsSecretIsRolled(): void {
		$this->api->json( 'GET /webhook-endpoints/we_1', self::endpoint_json() );
		$this->api->json( 'POST /webhook-endpoints/we_1/roll-secret', self::endpoint_json( array( 'secret' => 'whsec_rolled' ) ) );

		$this->saved_manager( '' )->ensure();

		$this->assertSame( array( 'GET /webhook-endpoints/we_1', 'POST /webhook-endpoints/we_1/roll-secret' ), $this->routes() );
		$this->assertSame( 'whsec_rolled', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
		$this->assertSame( 'we_1', $this->last_saved()[ Options::WEBHOOK_ENDPOINT_ID ] );
	}

	public function testADeletedSavedEndpointIsCreatedAgain(): void {
		$this->api->error( 'GET /webhook-endpoints/we_1', 404, 'invalid_request_error', 'not_found' );
		$this->api->json( 'GET /webhook-endpoints', FakeApi::page( array() ) );
		$this->api->json( 'POST /webhook-endpoints', self::endpoint_json( self::NEW_ENDPOINT ), 201 );

		$endpoint = $this->saved_manager()->ensure();

		$this->assertSame( 'we_2', $endpoint->id );
		$this->assertSame( 'we_2', $this->last_saved()[ Options::WEBHOOK_ENDPOINT_ID ] );
		$this->assertSame( 'whsec_new', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
	}

	public function testAnEndpointFoundAtThisUrlIsReusedWithANewSecret(): void {
		$other = array(
			'id'  => 'we_other',
			'url' => 'https://elsewhere.example/hook',
		);
		$this->api->json( 'GET /webhook-endpoints', FakeApi::page( array( self::endpoint_json( $other ), self::endpoint_json( array( 'id' => 'we_7' ) ) ) ) );
		$rolled = array(
			'id'     => 'we_7',
			'secret' => 'whsec_rolled',
		);
		$this->api->json( 'POST /webhook-endpoints/we_7/roll-secret', self::endpoint_json( $rolled ) );

		$endpoint = $this->manager()->ensure();

		$this->assertSame( 'we_7', $endpoint->id );
		$this->assertSame( array( 'GET /webhook-endpoints', 'POST /webhook-endpoints/we_7/roll-secret' ), $this->routes() );
		$this->assertSame( 'we_7', $this->last_saved()[ Options::WEBHOOK_ENDPOINT_ID ] );
		$this->assertSame( 'whsec_rolled', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
	}

	public function testAFoundDisabledEndpointIsTurnedBackOn(): void {
		$this->api->json( 'GET /webhook-endpoints', FakeApi::page( array( self::endpoint_json( array( 'status' => 'disabled' ) ) ) ) );
		$rolled = array(
			'status' => 'disabled',
			'secret' => 'whsec_rolled',
		);
		$this->api->json( 'POST /webhook-endpoints/we_1/roll-secret', self::endpoint_json( $rolled ) );
		$this->api->json( 'PATCH /webhook-endpoints/we_1', self::endpoint_json() );

		$endpoint = $this->manager()->ensure();

		$this->assertSame( 'enabled', $endpoint->status->value );
		$this->assertSame( 'whsec_rolled', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
	}

	/**
	 * API refusals and their merchant messages.
	 *
	 * @return iterable<string, array{int, string, string, string}>
	 */
	public static function refusals(): iterable {
		yield 'refused' => array( 400, 'invalid_request_error', 'limit_reached', 'Routable refused the webhook endpoint.' );
		yield 'no permission' => array( 403, 'permission_error', 'permission_denied', 'The secret key can\'t manage webhooks.' );
		yield 'bad key' => array( 401, 'authentication_error', 'invalid_api_key', 'The secret key was refused.' );
		yield 'outage' => array( 500, 'api_error', 'internal_error', 'Could not set up the webhook. Please try again.' );
	}

	/**
	 * A refused create is a short message, never the API's own text, and is logged.
	 *
	 * @param int    $status   HTTP status.
	 * @param string $type     `error.type`.
	 * @param string $code     `error.code`.
	 * @param string $expected The message.
	 */
	#[DataProvider( 'refusals' )]
	public function testARefusedCreateIsAShortMessage( int $status, string $type, string $code, string $expected ): void {
		$this->api->json( 'GET /webhook-endpoints', FakeApi::page( array() ) );
		$this->api->error( 'POST /webhook-endpoints', $status, $type, $code );

		try {
			$this->manager()->ensure();
			$this->fail( 'No exception.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( $expected, $e->getMessage() );
			$this->assertStringNotContainsString( 'sk_test', $e->getMessage() );
		}
		$this->assertSame( array(), $this->saved );
		$levels = array_column( $this->logged, 0 );
		$this->assertContains( 'error', $levels, 'The API error.' );
		$this->assertSame( 'warning', end( $levels ), 'Then what was done about it.' );
		$this->assertStringNotContainsString( 'sk_test', $this->log_text() );
	}

	public function testARefusedUrlSaysSo(): void {
		$this->api->json( 'GET /webhook-endpoints', FakeApi::page( array() ) );
		$this->api->json(
			'POST /webhook-endpoints',
			array(
				'error' => array(
					'type'    => 'invalid_request_error',
					'code'    => 'parameter_invalid',
					'param'   => 'url',
					'message' => 'Raw API message',
				),
			),
			400
		);

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Routable refused this site\'s webhook URL. It must be public and use https.' );

		$this->manager()->ensure();
	}

	public function testNoAnswerIsAShortMessage(): void {
		$this->api->unreachable( 'GET /webhook-endpoints' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Could not reach Routable. Please try again.' );

		$this->manager()->ensure();
	}

	public function testStatusWithoutASavedEndpointIsNull(): void {
		$this->assertNull( $this->manager()->status() );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testStatusWhenNotConnectedIsNull(): void {
		$this->assertNull(
			$this->manager(
				array(
					Options::SECRET_KEY          => '',
					Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				)
			)->status()
		);
		$this->assertSame( array(), $this->api->requests );
	}

	public function testStatusIsTheEndpointAsTheApiHasIt(): void {
		$this->api->json( 'GET /webhook-endpoints/we_1', self::endpoint_json( array( 'status' => 'disabled' ) ) );

		$endpoint = $this->saved_manager()->status();

		$this->assertNotNull( $endpoint );
		$this->assertSame( 'disabled', $endpoint->status->value );
	}

	public function testStatusOfADeletedEndpointIsNull(): void {
		$this->api->error( 'GET /webhook-endpoints/we_1', 404, 'invalid_request_error', 'not_found' );

		$this->assertNull( $this->saved_manager()->status() );
	}

	public function testStatusWithoutAnAnswerThrows(): void {
		$this->api->error( 'GET /webhook-endpoints/we_1', 500, 'api_error', 'internal_error' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Could not set up the webhook. Please try again.' );

		$this->saved_manager()->status();
	}

	public function testRecreateDeletesTheSavedEndpointAndCreatesANewOne(): void {
		$this->api->raw( 'DELETE /webhook-endpoints/we_1', '', 204 );
		$this->api->json( 'GET /webhook-endpoints', FakeApi::page( array() ) );
		$this->api->json( 'POST /webhook-endpoints', self::endpoint_json( self::NEW_ENDPOINT ), 201 );

		$endpoint = $this->saved_manager()->recreate();

		$this->assertSame( 'we_2', $endpoint->id );
		$this->assertSame( array( 'DELETE /webhook-endpoints/we_1', 'GET /webhook-endpoints', 'POST /webhook-endpoints' ), $this->routes() );
		$this->assertSame( 'we_2', $this->last_saved()[ Options::WEBHOOK_ENDPOINT_ID ] );
		$this->assertSame( 'whsec_new', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
	}

	public function testRemoveDeletesTheEndpointAndClearsItsSettings(): void {
		$this->api->raw( 'DELETE /webhook-endpoints/we_1', '', 204 );

		$this->saved_manager()->remove();

		$this->assertSame( array( 'DELETE /webhook-endpoints/we_1' ), $this->routes() );
		$this->assertSame( '', $this->last_saved()[ Options::WEBHOOK_ENDPOINT_ID ] );
		$this->assertSame( '', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
	}

	public function testRemovingAnEndpointAlreadyGoneClearsItsSettings(): void {
		$this->api->error( 'DELETE /webhook-endpoints/we_1', 404, 'invalid_request_error', 'not_found' );

		$this->saved_manager()->remove();

		$this->assertSame( '', $this->last_saved()[ Options::WEBHOOK_ENDPOINT_ID ] );
	}

	public function testARefusedRemoveKeepsTheSettingsAndSaysSo(): void {
		$this->api->unreachable( 'DELETE /webhook-endpoints/we_1' );

		try {
			$this->saved_manager()->remove();
			$this->fail( 'Expected the delete to fail.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'Could not reach Routable. Please try again.', $e->getMessage() );
		}

		$this->assertSame( array(), $this->saved, 'The tab must not say the webhook is gone while it still exists.' );
	}

	public function testDeleteRemovesTheEndpointAndClearsItsSettings(): void {
		$this->api->raw( 'DELETE /webhook-endpoints/we_1', '', 204 );

		$this->saved_manager()->delete();

		$this->assertSame( array( 'DELETE /webhook-endpoints/we_1' ), $this->routes() );
		$this->assertSame( '', $this->last_saved()[ Options::WEBHOOK_ENDPOINT_ID ] );
		$this->assertSame( '', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
	}

	public function testDeletingAMissingEndpointIsFine(): void {
		$this->api->error( 'DELETE /webhook-endpoints/we_1', 404, 'invalid_request_error', 'not_found' );

		$this->saved_manager()->delete();

		$this->assertSame( '', $this->last_saved()[ Options::WEBHOOK_ENDPOINT_ID ] );
		$this->assertCount( 1, $this->logged, 'Only the API error: the plugin has nothing to add.' );
		$this->assertStringContainsString( 'event=api_error', $this->logged[0][1] );
	}

	public function testAFailedDeleteStillClearsTheSettingsAndIsLogged(): void {
		$this->api->unreachable( 'DELETE /webhook-endpoints/we_1' );

		$this->saved_manager()->delete();

		$this->assertSame( '', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
		$this->assertSame( 'warning', $this->logged[0][0] );
	}

	public function testDeleteWithNothingSavedSendsNothing(): void {
		$this->manager()->delete();

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array(), $this->saved );
	}

	public function testDeleteWhenNotConnectedOnlyClears(): void {
		$this->manager(
			array(
				Options::SECRET_KEY          => '',
				Options::WEBHOOK_ENDPOINT_ID => 'we_1',
				Options::WEBHOOK_SECRET      => 'whsec_saved',
			)
		)->delete();

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( '', $this->last_saved()[ Options::WEBHOOK_SECRET ] );
	}
}
