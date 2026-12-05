<?php
/**
 * Tests for OrderLock.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Brain\Monkey\Functions;
use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Tests\TestCase;

final class OrderLockTest extends TestCase {

	/**
	 * Lock rows as the options table holds them: name => value.
	 *
	 * @var array<string, string>
	 */
	private array $rows = array();

	/**
	 * Runs once right after a read, to simulate another worker.
	 *
	 * @var (\Closure(): void)|null
	 */
	private ?\Closure $after_read = null;

	protected function setUp(): void {
		parent::setUp();
		$this->rows       = array();
		$this->after_read = null;
		Functions\when( 'wp_cache_delete' )->justReturn( true );

		$wpdb          = \Mockery::mock( 'wpdb' );
		$wpdb->options = 'wp_options';
		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static function ( string $query, ...$args ): array {
				return array( $query, $args );
			}
		);
		$wpdb->shouldReceive( 'query' )->andReturnUsing(
			function ( array $prepared ): int {
				[ $query, $args ] = $prepared;
				if ( str_starts_with( $query, 'INSERT IGNORE' ) ) {
					$this->assertStringContainsString( 'wp_options', $query );
					$this->assertStringContainsString( "'no'", $query );
					if ( isset( $this->rows[ $args[0] ] ) ) {
						return 0;
					}
					$this->rows[ $args[0] ] = (string) $args[1];

					return 1;
				}
				if ( str_starts_with( $query, 'DELETE' ) ) {
					$matches = isset( $this->rows[ $args[0] ] ) && ( ! isset( $args[1] ) || $this->rows[ $args[0] ] === (string) $args[1] );
					if ( $matches ) {
						unset( $this->rows[ $args[0] ] );
					}

					return $matches ? 1 : 0;
				}
				$this->fail( 'Unexpected query: ' . $query );
			}
		);
		$wpdb->shouldReceive( 'get_var' )->andReturnUsing(
			function ( array $prepared ): ?string {
				$value = $this->rows[ $prepared[1][0] ] ?? null;
				if ( null !== $this->after_read ) {
					( $this->after_read )();
				}

				return $value;
			}
		);
		$GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- No WordPress here: the test's database.
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	public function testOnlyOneCallerHoldsTheLock(): void {
		$lock = new OrderLock();

		$this->assertTrue( $lock->acquire( 42 ) );
		$this->assertFalse( $lock->acquire( 42 ) );
		$this->assertFalse( ( new OrderLock() )->acquire( 42 ) );
	}

	public function testLocksArePerOrder(): void {
		$lock = new OrderLock();

		$this->assertTrue( $lock->acquire( 42 ) );
		$this->assertTrue( $lock->acquire( 43 ) );
		$this->assertSame( array( '_routable_lock_42', '_routable_lock_43' ), array_keys( $this->rows ) );
	}

	public function testAScopedLockIsItsOwnRow(): void {
		$lock = new OrderLock();

		$this->assertTrue( $lock->acquire( 42 ) );
		$this->assertTrue( $lock->acquire( 42, 30, OrderLock::STATUS ) );
		$this->assertFalse( $lock->acquire( 42, 30, OrderLock::STATUS ) );
		$this->assertSame( array( '_routable_lock_42', '_routable_lock_status_42' ), array_keys( $this->rows ) );

		$lock->release( 42, OrderLock::STATUS );

		$this->assertSame( array( '_routable_lock_42' ), array_keys( $this->rows ) );
	}

	public function testTheRowHoldsItsExpiry(): void {
		( new OrderLock() )->acquire( 42, 30 );

		$expiry = (int) $this->rows['_routable_lock_42'];
		$this->assertGreaterThanOrEqual( time() + 29, $expiry );
		$this->assertLessThanOrEqual( time() + 30, $expiry );
	}

	public function testReleaseFreesTheLock(): void {
		$lock = new OrderLock();
		$lock->acquire( 42 );

		$lock->release( 42 );

		$this->assertSame( array(), $this->rows );
		$this->assertTrue( $lock->acquire( 42 ) );
	}

	public function testReleasingAFreeLockIsFine(): void {
		( new OrderLock() )->release( 42 );

		$this->assertSame( array(), $this->rows );
	}

	public function testAnExpiredLockIsTakenOver(): void {
		$this->rows['_routable_lock_42'] = (string) ( time() - 5 );

		$this->assertTrue( ( new OrderLock() )->acquire( 42 ) );
		$this->assertGreaterThan( time(), (int) $this->rows['_routable_lock_42'] );
	}

	public function testALiveLockIsNotTakenOver(): void {
		$this->rows['_routable_lock_42'] = (string) ( time() + 30 );

		$this->assertFalse( ( new OrderLock() )->acquire( 42 ) );
		$this->assertSame( (string) ( time() + 30 ), $this->rows['_routable_lock_42'] );
	}

	public function testATakeoverOnlyDeletesTheExpiredValueItRead(): void {
		$this->rows['_routable_lock_42'] = (string) ( time() - 5 );
		// Another worker takes the expired lock between this one's read and its delete.
		$this->after_read = function (): void {
			$this->rows['_routable_lock_42'] = (string) ( time() + 60 );
			$this->after_read                = null;
		};

		$this->assertFalse( ( new OrderLock() )->acquire( 42 ) );
		$this->assertSame( (string) ( time() + 60 ), $this->rows['_routable_lock_42'] );
	}
}
