<?php
/**
 * Tests for Idempotency.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Routable\Woo\Payments\Idempotency;

final class IdempotencyTest extends PaymentsTestCase {

	private const TOKEN = 'otok_abcdefghijklmnopqrstuvwx';

	public function testInlineKeyIsSiteOrderAndToken(): void {
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-' . self::TOKEN, Idempotency::inline_key( self::INSTALL, 42, self::TOKEN ) );
	}

	public function testRedirectKeyIsSiteOrderAndAttempt(): void {
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r1', Idempotency::redirect_key( self::INSTALL, 42, 1 ) );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r3', Idempotency::redirect_key( self::INSTALL, 42, 3 ) );
	}

	public function testKeysOfTwoSitesNeverMeet(): void {
		$this->assertNotSame( Idempotency::redirect_key( 'aaaaaaaaaaaa', 42, 1 ), Idempotency::redirect_key( 'bbbbbbbbbbbb', 42, 1 ) );
		$this->assertNotSame( Idempotency::inline_key( 'aaaaaaaaaaaa', 42, self::TOKEN ), Idempotency::inline_key( 'bbbbbbbbbbbb', 42, self::TOKEN ) );
	}

	public function testKeysAreValidIdempotencyKeys(): void {
		foreach ( array( Idempotency::inline_key( self::INSTALL, PHP_INT_MAX, self::TOKEN ), Idempotency::redirect_key( self::INSTALL, 1, 1 ) ) as $key ) {
			$this->assertMatchesRegularExpression( '/^[\x21-\x7e]{8,255}$/', $key );
		}
	}

	public function testAnEmptyInstallIdIsRefused(): void {
		$this->expectException( \LogicException::class );

		Idempotency::redirect_key( '', 42, 1 );
	}

	public function testAttemptsStartAtOne(): void {
		$this->expectException( \LogicException::class );

		Idempotency::redirect_key( self::INSTALL, 42, 0 );
	}

	public function testFingerprintIsMinorAmountAndCurrency(): void {
		$this->assertSame( '4999:EUR', Idempotency::fingerprint( $this->order() ) );

		$order = $this->order( 42, '1500' );
		$order->set_currency( 'jpy' );
		$this->assertSame( '1500:JPY', Idempotency::fingerprint( $order ) );
	}

	public function testFingerprintFollowsTheTotal(): void {
		$order  = $this->order();
		$before = Idempotency::fingerprint( $order );
		$order->set_total( '59.99' );

		$this->assertNotSame( $before, Idempotency::fingerprint( $order ) );
	}
}
