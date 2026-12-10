<?php
/**
 * Tests for the daily check of the account's mode.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Api;

use Brain\Monkey\Functions;
use Routable\Woo\Api\AccountCheck;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Fakes\FakeLogger;
use Routable\Woo\Tests\Unit\Admin\AdminTestCase;

final class AccountCheckTest extends AdminTestCase {

	private FakeLogger $logs;

	protected function setUp(): void {
		parent::setUp();
		$this->logs = new FakeLogger();
		Functions\when( 'wc_get_logger' )->justReturn( $this->logs );
	}

	private function check(): AccountCheck {
		return new AccountCheck( new Services( $this->api ) );
	}

	public function testItHooksTheJobAndTheSchedule(): void {
		$check = $this->check();

		$check->register();

		$this->assertNotFalse( has_action( AccountCheck::HOOK, array( $check, 'run' ) ) );
		$this->assertNotFalse( has_action( 'init', array( $check, 'schedule' ) ) );
	}

	public function testItSchedulesOneDailyJob(): void {
		Functions\when( 'wp_next_scheduled' )->justReturn( false );
		Functions\expect( 'wp_schedule_event' )
			->once()
			->with( \Mockery::type( 'int' ), 'daily', AccountCheck::HOOK );

		$this->check()->schedule();
	}

	public function testItDoesNotScheduleTwice(): void {
		Functions\when( 'wp_next_scheduled' )->justReturn( 1234 );
		Functions\expect( 'wp_schedule_event' )->never();

		$this->check()->schedule();
	}

	public function testNothingIsCalledUntilConnected(): void {
		$this->check()->run();

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array(), $this->logs->entries );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function modes(): array {
		return array(
			'lite to pro' => array( 'lite', 'pro' ),
			'pro to lite' => array( 'pro', 'lite' ),
			'pro stays'   => array( 'pro', 'pro' ),
			'lite stays'  => array( 'lite', 'lite' ),
		);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'modes' )]
	public function testTheModeIsUpdated( string $saved, string $answer ): void {
		$this->connect_shop( array( Options::ACCOUNT_MODE => $saved ) );
		$this->api->json( 'GET /account', FakeApi::account( array( 'mode' => $answer ) ) );

		$this->check()->run();

		$this->assertSame( $answer, $this->saved( Options::ACCOUNT_MODE ) );
	}

	public function testTheDailyCheckAddsTheWebhookEventsAnEarlierVersionDidNotAskFor(): void {
		$this->connect_shop( array( Options::WEBHOOK_ENDPOINT_ID => 'we_1' ) );
		$endpoint = FakeApi::webhook_endpoint( array( 'enabled_events' => array( 'payment.succeeded' ) ) );
		$this->api->error( 'GET /account', 500, 'api_error' ); // One failing never stops the other.
		$this->api->json( 'GET /webhook-endpoints/we_1', $endpoint );
		$this->api->json( 'PATCH /webhook-endpoints/we_1', $endpoint );

		$this->check()->run();

		$this->assertSame( 'PATCH', $this->api->last()->method );
		$this->assertContains( 'payment.partially_paid', json_decode( (string) $this->api->last()->body, true )['enabled_events'] );
	}

	public function testGoingLiteMovesCheckoutToThePaymentPageAndKeepsTheKey(): void {
		$this->connect_shop( array( Options::INTEGRATION => 'inline' ) );
		$this->api->json( 'GET /account', FakeApi::account( array( 'mode' => 'lite' ) ) );

		$this->check()->run();

		$this->assertSame( 'redirect', $this->saved( Options::INTEGRATION ) );
		$this->assertSame( self::PUBLIC, $this->saved( Options::PUBLIC_KEY ), 'Going back to Pro needs no retyping.' );
	}

	public function testAFailureKeepsTheSavedModeAndIsLogged(): void {
		$this->connect_shop( array( Options::INTEGRATION => 'inline' ) );
		$this->api->error( 'GET /account', 401, 'authentication_error' );

		$this->check()->run();

		$this->assertSame( 'pro', $this->saved( Options::ACCOUNT_MODE ) );
		$this->assertSame( 'inline', $this->saved( Options::INTEGRATION ) );
		$this->assertTrue( $this->logs->contains( 'account check failed' ) );
		$this->assertFalse( $this->logs->contains( self::SECRET ) );
	}
}
