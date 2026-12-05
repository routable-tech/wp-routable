<?php
/**
 * Tests for what GET /v1/account answers.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Api\AccountInfo;
use Routable\Woo\Tests\TestCase;

final class AccountInfoTest extends TestCase {

	public function testReadsAnAccount(): void {
		$info = AccountInfo::from_array( FakeApi::account( array( 'livemode' => true ) ) );

		$this->assertSame( 'acct_1', $info->id );
		$this->assertSame( 'Example Shop', $info->name );
		$this->assertSame( 'pro', $info->mode );
		$this->assertTrue( $info->livemode );
		$this->assertTrue( $info->is_pro() );
	}

	public function testLiteIsNotPro(): void {
		$this->assertFalse( AccountInfo::from_array( FakeApi::account( array( 'mode' => 'lite' ) ) )->is_pro() );
	}

	public function testExtraFieldsAreIgnored(): void {
		$info = AccountInfo::from_array( FakeApi::account( array( 'created_at' => '2026-01-01T00:00:00Z' ) ) );

		$this->assertSame( 'acct_1', $info->id );
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function bad(): array {
		$account = FakeApi::account();
		$without = static function ( string $key ) use ( $account ): array {
			unset( $account[ $key ] );

			return $account;
		};

		return array(
			'another object'      => array( array( 'object' => 'payment' ) + $account ),
			'no object'           => array( $without( 'object' ) ),
			'no id'               => array( $without( 'id' ) ),
			'empty id'            => array( array( 'id' => '' ) + $account ),
			'number id'           => array( array( 'id' => 12 ) + $account ),
			'no name'             => array( $without( 'name' ) ),
			'name not a string'   => array( array( 'name' => array() ) + $account ),
			'no mode'             => array( $without( 'mode' ) ),
			'unknown mode'        => array( array( 'mode' => 'hosted' ) + $account ),
			'no livemode'         => array( $without( 'livemode' ) ),
			'livemode as string'  => array( array( 'livemode' => 'true' ) + $account ),
			'livemode as integer' => array( array( 'livemode' => 1 ) + $account ),
			'empty body'          => array( array() ),
		);
	}

	/**
	 * @param array<string, mixed> $data The answer.
	 */
	#[DataProvider( 'bad' )]
	public function testRefusesWhatIsNotAnAccount( array $data ): void {
		$this->expectException( \UnexpectedValueException::class );

		AccountInfo::from_array( $data );
	}
}
