<?php
/**
 * Tests for LogContext.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Support;

use Routable\Woo\Support\LogContext;
use Routable\Woo\Tests\TestCase;

final class LogContextTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		LogContext::reset();
	}

	public function testTheTraceStaysTheSameForTheWholeRequest(): void {
		$trace = LogContext::trace();

		$this->assertMatchesRegularExpression( '/^[a-p]{16}$/', $trace );
		$this->assertSame( $trace, LogContext::trace() );
		$this->assertSame( $trace, LogContext::with( array( 'order_id' => 1 ), static fn () => LogContext::trace() ) );
	}

	public function testATraceNeverHasADigitSoItCanNeverLookLikeACardNumber(): void {
		for ( $i = 0; $i < 2000; $i++ ) {
			LogContext::reset();
			$this->assertMatchesRegularExpression( '/^[a-p]{16}$/', LogContext::trace() );
		}
	}

	public function testANewRequestGetsANewTrace(): void {
		$trace = LogContext::trace();

		LogContext::reset();

		$this->assertNotSame( $trace, LogContext::trace() );
	}

	public function testFieldsHoldOnlyInsideTheScope(): void {
		$inside = LogContext::with( array( 'order_id' => 42 ), static fn () => LogContext::fields() );

		$this->assertSame( array( 'order_id' => 42 ), $inside );
		$this->assertSame( array(), LogContext::fields() );
	}

	public function testScopesNestAndAnInnerValueWins(): void {
		$seen = LogContext::with(
			array(
				'order_id'   => 42,
				'payment_id' => 'pay_1',
			),
			static fn () => array(
				LogContext::with(
					array(
						'payment_id' => 'pay_2',
						'refund_id'  => 're_1',
					),
					static fn () => LogContext::fields()
				),
				LogContext::fields(),
			)
		);

		$this->assertSame(
			array(
				'order_id'   => 42,
				'payment_id' => 'pay_2',
				'refund_id'  => 're_1',
			),
			$seen[0]
		);
		$this->assertSame(
			array(
				'order_id'   => 42,
				'payment_id' => 'pay_1',
			),
			$seen[1]
		);
	}

	public function testAThrowingScopeStillEnds(): void {
		try {
			LogContext::with(
				array( 'order_id' => 42 ),
				static function (): void {
					throw new \RuntimeException( 'failed' );
				}
			);
			$this->fail( 'It should throw.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'failed', $e->getMessage() );
		}

		$this->assertSame( array(), LogContext::fields() );
	}

	public function testUnknownAndEmptyFieldsAreLeftOut(): void {
		$fields = LogContext::with(
			array(
				'order_id'   => 42,
				'payment_id' => '',
				'refund_id'  => null,
				'email'      => 'ada@example.com',
			),
			static fn () => LogContext::fields()
		);

		$this->assertSame( array( 'order_id' => 42 ), $fields );
	}

	public function testItHandsBackWhatTheWorkReturns(): void {
		$this->assertSame( 'done', LogContext::with( array(), static fn () => 'done' ) );
	}
}
