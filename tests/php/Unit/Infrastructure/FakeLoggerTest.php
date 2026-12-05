<?php
/**
 * Tests for the WC_Logger_Interface fake.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Infrastructure;

use Routable\Woo\Tests\Fakes\FakeLogger;
use Routable\Woo\Tests\TestCase;

final class FakeLoggerTest extends TestCase {

	public function testEveryLevelIsRecordedWithItsContext(): void {
		$logger = new FakeLogger();

		$logger->info(
			'Payment created.',
			array(
				'source'  => 'wp-routable',
				'payment' => 'pay_1',
			)
		);
		$logger->warning( 'Webhook rejected.' );
		$logger->error( 'Refund failed.' );
		$logger->debug( 'd' );
		$logger->notice( 'n' );
		$logger->critical( 'c' );
		$logger->alert( 'a' );
		$logger->emergency( 'e' );
		$logger->log( 'info', 'Logged.' );
		$logger->add( 'wp-routable', 'Added.' );

		$this->assertInstanceOf( \WC_Logger_Interface::class, $logger );
		$this->assertSame(
			array(
				'level'   => 'info',
				'message' => 'Payment created.',
				'context' => array(
					'source'  => 'wp-routable',
					'payment' => 'pay_1',
				),
			),
			$logger->entries[0]
		);
		$this->assertSame( array( 'info', 'warning', 'error', 'debug', 'notice', 'critical', 'alert', 'emergency', 'info', 'notice' ), array_column( $logger->entries, 'level' ) );
		$this->assertSame( array( 'Refund failed.' ), $logger->messages( 'error' ) );
		$this->assertSame( array( 'source' => 'wp-routable' ), $logger->entries[9]['context'] );
	}

	public function testContainsSearchesMessagesAndContext(): void {
		$logger = new FakeLogger();
		$logger->info( 'Payment created.', array( 'payment' => array( 'id' => 'pay_1' ) ) );

		$this->assertTrue( $logger->contains( 'pay_1' ) );
		$this->assertTrue( $logger->contains( 'created' ) );
		$this->assertFalse( $logger->contains( 'sk_test_' ) );
	}
}
