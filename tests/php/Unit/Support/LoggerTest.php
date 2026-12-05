<?php
/**
 * Tests for Logger.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Support;

use Brain\Monkey\Functions;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\LogContext;
use Routable\Woo\Support\Logger;
use Routable\Woo\Tests\TestCase;

final class LoggerTest extends TestCase {

	/**
	 * Every call: [level, message, context].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $calls = array();

	protected function setUp(): void {
		parent::setUp();
		$this->calls = array();
		$wc          = \Mockery::mock( \WC_Logger_Interface::class );
		$wc->shouldReceive( 'log' )->andReturnUsing(
			function ( string $level, string $message, array $context = array() ): void {
				$this->calls[] = array( $level, $message, $context );
			}
		);
		Functions\when( 'wc_get_logger' )->justReturn( $wc );
	}

	private function logger( bool $debug = false ): Logger {
		return new Logger( new Options( array( Options::DEBUG_LOG => $debug ? 'yes' : 'no' ) ) );
	}

	/**
	 * A line as it's written: the message, then the trace, then the rest.
	 *
	 * @param string $message The message.
	 * @param string $rest    The fields after the trace.
	 */
	private static function line( string $message, string $rest = '' ): string {
		return $message . ' trace=' . LogContext::trace() . ( '' === $rest ? '' : ' ' . $rest );
	}

	public function testErrorsAndWarningsAlwaysGoToTheLogUnderTheSource(): void {
		$logger = $this->logger();

		$logger->error( 'Payment failed.' );
		$logger->warning( 'Webhook ignored.' );

		$this->assertSame(
			array(
				array( 'error', self::line( 'Payment failed.' ), array( 'source' => 'wp-routable' ) ),
				array( 'warning', self::line( 'Webhook ignored.' ), array( 'source' => 'wp-routable' ) ),
			),
			$this->calls
		);
	}

	public function testInfoOnlyWithTheDebugLogOn(): void {
		$this->logger()->info( 'Hidden.' );
		$this->assertSame( array(), $this->calls );

		$this->logger( true )->info( 'Shown.' );
		$this->assertSame( array( array( 'info', self::line( 'Shown.' ), array( 'source' => 'wp-routable' ) ) ), $this->calls );
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function log_switches(): iterable {
		yield 'requests' => array( Options::LOG_REQUESTS, 'request' );
		yield 'responses' => array( Options::LOG_RESPONSES, 'response' );
		yield 'webhooks' => array( Options::LOG_WEBHOOKS, 'webhook' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'log_switches' )]
	public function testEachKindOfLineOnlyWithItsOwnSwitchOn( string $option, string $method ): void {
		$off = array_diff( array( Options::LOG_REQUESTS, Options::LOG_RESPONSES, Options::LOG_WEBHOOKS ), array( $option ) );

		( new Logger( new Options( array_fill_keys( $off, 'yes' ) + array( Options::DEBUG_LOG => 'yes' ) ) ) )->$method( 'Hidden.' );
		$this->assertSame( array(), $this->calls );

		( new Logger( new Options( array( $option => 'yes' ) ) ) )->$method( 'Shown.' );
		$this->assertSame( array( array( 'info', self::line( 'Shown.' ), array( 'source' => 'wp-routable' ) ) ), $this->calls );
	}

	public function testTheDebugLogStaysOffWithTheOtherSwitchesOn(): void {
		$on = array_fill_keys( array( Options::LOG_REQUESTS, Options::LOG_RESPONSES, Options::LOG_WEBHOOKS ), 'yes' );

		( new Logger( new Options( $on ) ) )->info( 'Hidden.' );

		$this->assertSame( array(), $this->calls );
	}

	public function testEveryLineCarriesTheTraceAndTheScope(): void {
		LogContext::with(
			array(
				'order_id'   => 42,
				'payment_id' => 'pay_1',
				'event_id'   => 'evt_1',
			),
			fn () => $this->logger()->error( 'Failed.', array( 'code' => 'x' ) )
		);

		$this->assertSame( self::line( 'Failed.', 'order_id=42 payment_id=pay_1 event_id=evt_1 code=x' ), $this->calls[0][1] );
	}

	public function testTheTraceIsNeverRedacted(): void {
		$logger = $this->logger();

		for ( $i = 0; $i < 2000; $i++ ) {
			LogContext::reset();
			$logger->error( 'Failed.' );
			$this->assertSame( self::line( 'Failed.' ), $this->calls[ $i ][1] );
		}
	}

	public function testTheContextWinsOverTheScopeButNeverOverTheTrace(): void {
		LogContext::with(
			array( 'payment_id' => 'pay_1' ),
			fn () => $this->logger()->error(
				'Failed.',
				array(
					'payment_id' => 'pay_2',
					'trace'      => 'forged',
				)
			)
		);

		$this->assertSame( self::line( 'Failed.', 'payment_id=pay_2' ), $this->calls[0][1] );
	}

	public function testABodyIsCleanedAgainAndWrittenLast(): void {
		$this->json_encode();

		( new Logger( new Options( array( Options::LOG_RESPONSES => 'yes' ) ) ) )->response(
			'Answer.',
			array( 'code' => 'x' ),
			array(
				'id'     => 'pay_1',
				'email'  => 'ada@example.com',
				'status' => 'sk_test_abc123',
			)
		);

		$this->assertSame( self::line( 'Answer.', 'code=x body={"id":"pay_1","email":"[removed]","status":"[removed]"}' ), $this->calls[0][1] );
	}

	public function testALongBodyIsCut(): void {
		$this->json_encode();
		$data = array();
		for ( $i = 0; $i < 2000; $i++ ) {
			$data[] = array( 'id' => 'pay_' . $i );
		}

		( new Logger( new Options( array( Options::LOG_RESPONSES => 'yes' ) ) ) )->response( 'Answer.', array(), array( 'data' => $data ) );

		$this->assertLessThan( 4200, strlen( $this->calls[0][1] ) );
		$this->assertStringEndsWith( '[cut]', $this->calls[0][1] );
	}

	/**
	 * @return iterable<string, array{bool, string}>
	 */
	public static function api_errors(): iterable {
		yield 'final' => array( false, 'error' );
		yield 'retried' => array( true, 'warning' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'api_errors' )]
	public function testAnApiErrorIsAlwaysLoggedAndAWarningWhileRetried( bool $retrying, string $level ): void {
		$this->logger()->api_error( 'API error.', array( 'code' => 'x' ), $retrying, array( 'id' => 'pay_1' ) );

		$this->assertSame( $level, $this->calls[0][0] );
		$this->assertSame( self::line( 'API error.', 'code=x' ), $this->calls[0][1], 'The body only goes with responses on.' );
	}

	public function testAnApiErrorCarriesItsBodyWithResponsesOn(): void {
		$this->json_encode();

		( new Logger( new Options( array( Options::LOG_RESPONSES => 'yes' ) ) ) )->api_error( 'API error.', array(), false, array( 'id' => 'pay_1' ) );

		$this->assertSame( self::line( 'API error.', 'body={"id":"pay_1"}' ), $this->calls[0][1] );
	}

	/** The real wp_json_encode's job, here. */
	private function json_encode(): void {
		Functions\when( 'wp_json_encode' )->alias( static fn ( $data, int $flags = 0 ) => json_encode( $data, $flags ) );
	}

	public function testContextIsWrittenAsKeyValuePairs(): void {
		$this->logger()->error(
			'Payment failed.',
			array(
				'order_id'   => 42,
				'payment_id' => 'pay_1',
				'sync'       => true,
				'retry'      => false,
				'missing'    => null,
				'amount'     => 12.5,
			)
		);

		$this->assertSame( self::line( 'Payment failed.', 'order_id=42 payment_id=pay_1 sync=true retry=false missing=null amount=12.5' ), $this->calls[0][1] );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function secret_keys(): iterable {
		foreach ( array( 'secret_key', 'webhook_secret', 'client_secret', 'key', 'idempotency_key', 'card_token', 'token', 'card', 'card_number', 'number', 'cvc', 'Authorization', 'signature', 'password', 'email', 'customer_email', 'phone', 'address', 'ip_address', 'ip', 'IP', 'name', 'first_name', 'url', 'return_url', 'ticket' ) as $key ) {
			yield $key => array( $key );
		}
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'secret_keys' )]
	public function testKeysNamedLikeSecretsOrCardDataAreDropped( string $key ): void {
		$context = array(
			$key       => 'value-123',
			'order_id' => 1,
		);
		$this->logger()->error( 'Failed.', $context );

		$this->assertSame( self::line( 'Failed.', 'order_id=1' ), $this->calls[0][1] );
	}

	public function testArraysAndObjectsAreDropped(): void {
		$this->logger()->error(
			'Failed.',
			array(
				'body'     => array( 'card' => '4242' ),
				'payment'  => new \stdClass(),
				'order_id' => 1,
			)
		);

		$this->assertSame( self::line( 'Failed.', 'order_id=1' ), $this->calls[0][1] );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function secret_values(): iterable {
		yield 'secret key' => array( 'sk_test_abc123DEF' );
		yield 'live key' => array( 'sk_live_abc123DEF' );
		yield 'webhook secret' => array( 'whsec_abcdef0123' );
		yield 'card fields token' => array( 'otok_abcdefghijklmnopqrstuvwx' );
		yield 'card number' => array( '4242424242424242' );
		yield 'spaced card number' => array( '4242 4242 4242 4242' );
		yield 'public key' => array( 'pk_test_abc123DEF' );
		yield 'restricted key' => array( 'rk_live_abc123DEF' );
		yield 'test gateway token' => array( 'tgtok_abcdef012345' );
		yield 'saved card token' => array( 'tok_abcdef012345' );
		yield 'card fingerprint' => array( 'fp_abcdef012345' );
		yield 'email' => array( 'ada@example.com' );
		yield 'url' => array( 'https://pay.example.com/3ds?ticket=abc' );
		yield 'ip address' => array( '203.0.113.9' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'secret_values' )]
	public function testSecretLookingValuesAreRedactedEverywhere( string $secret ): void {
		$this->logger()->error( 'Bad ' . $secret . ' here.', array( 'code' => ' ' . $secret ) );

		$this->assertStringNotContainsString( $secret, $this->calls[0][1] );
		$this->assertStringContainsString( '[redacted]', $this->calls[0][1] );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function glued_secrets(): iterable {
		yield 'secret key' => array( 'sk_test_abc123DEF' );
		yield 'webhook secret' => array( 'whsec_abcdef0123' );
		yield 'card fields token' => array( 'otok_abcdefghijklmnopqrstuvwx' );
		yield 'card number' => array( '4242424242424242' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'glued_secrets' )]
	public function testASecretGluedToOtherTextIsRedactedToo( string $secret ): void {
		$this->logger()->error( 'Failed.', array( 'code' => 'x' . $secret ) );

		$this->assertStringNotContainsString( $secret, $this->calls[0][1] );
	}

	public function testValuesAreCutAndKeptOnOneLine(): void {
		$this->logger()->error( "Two\nlines.", array( 'code' => str_repeat( 'a', 300 ) . "\r\nforged" ) );

		$line = $this->calls[0][1];
		$this->assertStringNotContainsString( "\n", $line );
		$this->assertStringNotContainsString( "\r", $line );
		$this->assertSame( self::line( 'Two lines.', 'code=' . str_repeat( 'a', 200 ) ), $line );
	}

	public function testNoWooCommerceLoggerIsFine(): void {
		Functions\when( 'wc_get_logger' )->justReturn( null );

		$this->logger()->error( 'Nowhere.' );

		$this->assertSame( array(), $this->calls );
	}
}
