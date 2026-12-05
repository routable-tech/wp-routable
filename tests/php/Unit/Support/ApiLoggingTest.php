<?php
/**
 * API lines in the log: every SDK client the plugin makes logs through ApiLogger.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Vendor\Routable\Log\LogEvent;
use Routable\Woo\Vendor\Routable\Log\LogEventType;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\ApiLogger;
use Routable\Woo\Support\LogContext;
use Routable\Woo\Support\Logger;
use Routable\Woo\Tests\Unit\Payments\PaymentsTestCase;

final class ApiLoggingTest extends PaymentsTestCase {

	/** The values a response or request carries that must never reach a line. */
	private const FORBIDDEN = array(
		'4242424242424242',
		'123',
		'otok_abcdefghijklmnopqrstuvwx',
		'tgtok_abc',
		'tok_abc',
		'sk_test_abc123',
		'whsec_abc',
		'cs_secret_value',
		'ada@example.com',
		'Ada Lovelace',
		'+15551234567',
		'1 Main Street',
		'203.0.113.9',
		'https://pay.example.com/3ds',
		'https://pay.example.com/checkout',
		'ticket_value',
		'Raw API message',
		'A note with spaces',
	);

	protected function setUp(): void {
		parent::setUp();
		LogContext::reset();
	}

	/**
	 * Settings with some of the log switches on.
	 *
	 * @param list<string> $on Switches that are on.
	 */
	private function switched( array $on = array() ): Options {
		return $this->options( array_fill_keys( $on, 'yes' ) );
	}

	/**
	 * A body holding everything that must never be logged, at the top and nested.
	 *
	 * @return array<string, mixed>
	 */
	private static function dirty(): array {
		$dirty = array(
			'card_number'   => '4242424242424242',
			'cvc'           => '123',
			'card_token'    => 'otok_abcdefghijklmnopqrstuvwx',
			'token'         => 'tgtok_abc',
			'card'          => array(
				'token' => 'tok_abc',
				'bin'   => '424242',
			),
			'api_key'       => 'sk_test_abc123',
			'secret'        => 'whsec_abc',
			'client_secret' => 'cs_secret_value',
			'email'         => 'ada@example.com',
			'name'          => 'Ada Lovelace',
			'phone'         => '+15551234567',
			'address'       => array( 'line1' => '1 Main Street' ),
			'ip'            => '203.0.113.9',
			'url'           => 'https://pay.example.com/3ds',
			'checkout'      => array(
				'url'    => 'https://pay.example.com/checkout',
				'ticket' => 'ticket_value',
			),
			'message'       => 'Raw API message',
			'description'   => 'A note with spaces',
		);

		return self::payment_json( $dirty + array( 'next_action' => $dirty ) );
	}

	/**
	 * A payment read through the plugin's client.
	 *
	 * @param Options $options The settings.
	 */
	private function retrieve( Options $options ): void {
		$this->clients( $options )->client()->payments->retrieve( 'pay_1' );
	}

	public function testAnApiErrorIsLoggedWithEveryLogSwitchOff(): void {
		$this->api->error( 'POST /payments', 402, 'card_error', 'card_declined' );

		try {
			$this->clients( $this->switched() )->client()->payments->create(
				array(
					'amount'   => 100,
					'currency' => 'EUR',
				),
				'idem_key_1'
			);
			$this->fail( 'It should throw.' );
		} catch ( \Routable\Woo\Vendor\Routable\Exception\RoutableException $e ) {
			$this->assertSame( 402, $e->httpStatus ?? null );
		}

		$this->assertCount( 1, $this->logged );
		[ $level, $line ] = $this->logged[0];
		$this->assertSame( 'error', $level );
		$this->assertMatchesRegularExpression(
			'/^API error\. trace=[a-p]{16} event=api_error method=POST path=\/v1\/payments status=402 request_id=req_123 code=card_declined error_type=card_error attempt=1 duration_ms=\d+$/',
			$line
		);
	}

	public function testEveryOtherPathLogsThroughTheSameHook(): void {
		$this->api->error( 'GET /account', 401, 'authentication_error', 'invalid_api_key' );

		try {
			$this->clients( $this->switched() )->account_for( self::ENDPOINT, 'sk_test_new' )->retrieve();
			$this->fail( 'It should throw.' );
		} catch ( \Routable\Woo\Vendor\Routable\Exception\RoutableException $e ) {
			$this->assertStringContainsString( 'event=api_error method=GET path=/v1/account status=401', $this->log_text() );
		}
	}

	public function testATransportFailureHasNoStatusAndIsLogged(): void {
		$this->api->unreachable( 'GET /payments/pay_1' );

		try {
			$this->retrieve( $this->switched() );
			$this->fail( 'It should throw.' );
		} catch ( \Routable\Woo\Vendor\Routable\Exception\TransportException $e ) {
			$this->assertStringContainsString( 'error_type=transport_error', $this->log_text() );
		}

		$this->assertStringNotContainsString( 'status=', $this->log_text() );
		$this->assertStringNotContainsString( 'Could not resolve host', $this->log_text() );
	}

	public function testARetriedAttemptIsAWarningAndOnlyTheLastOneAnError(): void {
		$this->api->server_error( 'GET /payments/pay_1' );
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );

		$this->retrieve( $this->switched() );

		$this->assertCount( 1, $this->logged );
		$this->assertSame( 'warning', $this->logged[0][0] );
		$this->assertStringContainsString( 'attempt=1', $this->logged[0][1] );
		$this->assertStringContainsString( 'will_retry=true', $this->logged[0][1] );
	}

	/**
	 * @return iterable<string, array{list<string>, list<string>}>
	 */
	public static function switches(): iterable {
		yield 'all off' => array( array(), array() );
		yield 'requests' => array( array( Options::LOG_REQUESTS ), array( 'api_request' ) );
		yield 'responses' => array( array( Options::LOG_RESPONSES ), array( 'api_response' ) );
		yield 'both' => array( array( Options::LOG_REQUESTS, Options::LOG_RESPONSES ), array( 'api_request', 'api_response' ) );
		yield 'webhooks only' => array( array( Options::LOG_WEBHOOKS ), array() );
		yield 'debug log only' => array( array( Options::DEBUG_LOG ), array() );
	}

	/**
	 * @param list<string> $on       Switches that are on.
	 * @param list<string> $expected The `event=` of each line, in order.
	 */
	#[DataProvider( 'switches' )]
	public function testEachSwitchLogsItsOwnLines( array $on, array $expected ): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );

		$this->retrieve( $this->switched( $on ) );

		$events = array();
		foreach ( $this->logged as $line ) {
			preg_match( '/ event=(\S+)/', $line[1], $match );
			$events[] = $match[1] ?? '';
		}
		$this->assertSame( $expected, $events );
	}

	public function testABackgroundStatusCheckIsLoggedLikeAnyOtherCall(): void {
		$order = $this->order_with_payment();
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$options = $this->switched( array( Options::LOG_REQUESTS, Options::LOG_RESPONSES ) );
		$status  = new \Routable\Woo\Payments\StatusSync( $this->clients( $options ), new \Routable\Woo\Payments\OrderLock(), $this->logger( $options ) );

		$status->refresh( $order );

		$this->assertCount( 2, $this->logged );
		foreach ( $this->logged as $line ) {
			$this->assertStringContainsString( 'order_id=42 payment_id=pay_1', $line[1] );
		}
	}

	public function testAResponseLineCarriesTheAllowlistedBody(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );

		$this->retrieve( $this->switched( array( Options::LOG_RESPONSES ) ) );

		$this->assertStringContainsString( '"id":"pay_1"', $this->log_text() );
		$this->assertStringContainsString( '"amount":4999', $this->log_text() );
		$this->assertStringContainsString( '"metadata":"[removed]"', $this->log_text() );
	}

	public function testAnErrorLineCarriesItsBodyOnlyWithResponsesOn(): void {
		$this->api->error( 'GET /payments/pay_1', 404, 'invalid_request_error', 'resource_missing' );

		foreach ( array( array( array(), false ), array( array( Options::LOG_RESPONSES ), true ) ) as [ $on, $has_body ] ) {
			$this->logged = array();
			try {
				$this->retrieve( $this->switched( $on ) );
				$this->fail( 'It should throw.' );
			} catch ( \Routable\Woo\Vendor\Routable\Exception\RoutableException $e ) {
				$this->assertSame( $has_body, str_contains( $this->log_text(), ' body=' ) );
				$this->assertStringNotContainsString( 'Raw API message', $this->log_text() );
			}
		}
	}

	public function testIdsComeFromThePathOverTheScope(): void {
		$this->api->json( 'POST /payments/pay_2/cancel', self::payment_json( array( 'id' => 'pay_2' ) ) );
		$client = $this->clients( $this->switched( array( Options::LOG_RESPONSES ) ) )->client();

		LogContext::with(
			array(
				'order_id'   => 42,
				'payment_id' => 'pay_1',
			),
			static fn () => $client->payments->cancel( 'pay_2' )
		);

		$this->assertStringContainsString( 'order_id=42 payment_id=pay_2 ', $this->log_text() );
	}

	/**
	 * @return iterable<string, array{string, array<string, mixed>, string}>
	 */
	public static function identified_answers(): iterable {
		yield 'a payment path' => array( '/v1/payments/pay_9/capture', array(), 'payment_id=pay_9' );
		yield 'a refund path' => array( '/v1/refunds/re_9', array(), 'refund_id=re_9' );
		yield 'a new payment' => array(
			'/v1/payments',
			array(
				'object' => 'payment',
				'id'     => 'pay_8',
			),
			'payment_id=pay_8',
		);
		yield 'a new refund' => array(
			'/v1/refunds',
			array(
				'object'     => 'refund',
				'id'         => 're_8',
				'payment_id' => 'pay_8',
			),
			'payment_id=pay_8 refund_id=re_8',
		);
		yield 'a refund request' => array( '/v1/refunds', array( 'payment_id' => 'pay_7' ), 'payment_id=pay_7' );
	}

	/**
	 * @param string               $path     The event's path.
	 * @param array<string, mixed> $body     The event's body.
	 * @param string               $expected Text in the line.
	 */
	#[DataProvider( 'identified_answers' )]
	public function testIdsAreFoundInThePathOrBody( string $path, array $body, string $expected ): void {
		$options = $this->switched( array( Options::LOG_RESPONSES ) );

		( new ApiLogger( new Logger( $options ) ) )->log( new LogEvent( LogEventType::Response, 'POST', $path, 1, 200, 5, 'req_1', body: $body ) );

		$this->assertStringContainsString( $expected, $this->log_text() );
	}

	/**
	 * @return iterable<string, array{list<string>}>
	 */
	public static function every_switch(): iterable {
		yield 'all off' => array( array() );
		yield 'requests' => array( array( Options::LOG_REQUESTS ) );
		yield 'responses' => array( array( Options::LOG_RESPONSES ) );
		yield 'everything' => array( array( Options::LOG_REQUESTS, Options::LOG_RESPONSES, Options::LOG_WEBHOOKS, Options::DEBUG_LOG ) );
	}

	/**
	 * @param list<string> $on Switches that are on.
	 */
	#[DataProvider( 'every_switch' )]
	public function testNothingForbiddenReachesALineOnAnyOutcome( array $on ): void {
		$options = $this->switched( $on );
		$this->api->json( 'POST /payments', self::dirty() );
		$this->api->json( 'POST /payments', array( 'error' => self::dirty() ), 400 );
		$this->api->server_error( 'POST /payments' );
		$this->api->unreachable( 'POST /payments' );
		$this->api->raw( 'POST /payments', '<html>ada@example.com 4242424242424242</html>', 200 );
		$params = array(
			'amount'     => 100,
			'currency'   => 'EUR',
			'return_url' => 'https://pay.example.com/3ds',
			'metadata'   => array( 'note' => 'A note with spaces' ),
		) + self::dirty();

		$client = $this->clients( $options )->client();
		for ( $call = 0; $call < 4; $call++ ) {
			try {
				$client->payments->create( $params, 'idem_key_' . $call );
			} catch ( \Routable\Woo\Vendor\Routable\Exception\RoutableException $e ) {
				$this->assertInstanceOf( \Routable\Woo\Vendor\Routable\Exception\RoutableException::class, $e );
			}
		}

		$this->assertNotSame( array(), $this->logged );
		foreach ( self::FORBIDDEN as $value ) {
			foreach ( $this->logged as $line ) {
				$this->assertDoesNotMatchRegularExpression( '/(?<![0-9A-Za-z_])' . preg_quote( $value, '/' ) . '(?![0-9A-Za-z_])/', $line[1], $value );
			}
		}
		$this->assertStringNotContainsString( 'idem_key', $this->log_text() );
		$this->assertStringNotContainsString( 'Bearer', $this->log_text() );
	}

	public function testALoggerThatThrowsNeverChangesAPayment(): void {
		$broken = \Mockery::mock( \WC_Logger_Interface::class );
		$broken->shouldReceive( 'log' )->andThrow( new \RuntimeException( 'Disk full' ) );
		\Brain\Monkey\Functions\when( 'wc_get_logger' )->justReturn( $broken );
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );

		$payment = $this->clients( $this->switched( array( Options::LOG_REQUESTS, Options::LOG_RESPONSES ) ) )->client()->payments->retrieve( 'pay_1' );

		$this->assertSame( 'pay_1', $payment->id );
	}
}
