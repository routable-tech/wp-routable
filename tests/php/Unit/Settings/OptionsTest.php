<?php
/**
 * Tests for the plugin's one option array.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Settings;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;

final class OptionsTest extends TestCase {

	private const CONNECTED = array(
		Options::ENDPOINT     => 'https://api.example.com',
		Options::SECRET_KEY   => 'sk_test_secret',
		Options::PUBLIC_KEY   => 'pk_test_abcdefghijklmnopqrstuvwxyz012345',
		Options::ACCOUNT_ID   => 'acct_1',
		Options::ACCOUNT_MODE => 'pro',
	);

	public function testTheOptionNameIsWooCommercesGatewaySettings(): void {
		$this->assertSame( 'woocommerce_routable_settings', Options::OPTION );
	}

	public function testDefaultsFillWhatIsUnset(): void {
		$options = new Options( array() );

		$this->assertSame( 'no', $options->get( Options::ENABLED ) );
		$this->assertSame( 'redirect', $options->get( Options::INTEGRATION ) );
		$this->assertSame( 'auto', $options->get( Options::APPEARANCE_THEME ) );
		$this->assertSame( 'yes', $options->get( Options::SEND_ITEMS ) );
		$this->assertArrayNotHasKey( 'save_customers', Options::DEFAULTS, 'Signed-in shoppers are always customers: no setting.' );
		$this->assertSame( 'no', $options->get( Options::KEEP_DATA ) );
		$this->assertSame( 'no', $options->get( Options::DEBUG_LOG ) );
		$this->assertSame( '', $options->get( Options::SECRET_KEY ) );
		$this->assertSame( array_keys( Options::DEFAULTS ), array_keys( $options->all() ) );
	}

	public function testEveryKeyConstantHasADefault(): void {
		$constants = ( new \ReflectionClass( Options::class ) )->getConstants();
		unset( $constants['OPTION'], $constants['DEFAULTS'], $constants['SECRETS'] );

		$this->assertEqualsCanonicalizing( array_values( $constants ), array_keys( Options::DEFAULTS ) );
	}

	public function testNonStringStoredValuesBecomeStrings(): void {
		$options = new Options(
			array(
				Options::ACCOUNT_NAME => 42,
				Options::TITLE        => array( 'x' ),
			)
		);

		$this->assertSame( '42', $options->get( Options::ACCOUNT_NAME ) );
		$this->assertSame( '', $options->get( Options::TITLE ) );
	}

	public function testUnknownKeysAreRefused(): void {
		$this->expectException( \InvalidArgumentException::class );

		( new Options( array() ) )->get( 'nope' );
	}

	public function testLoadReadsTheOption(): void {
		Functions\expect( 'get_option' )->once()->with( Options::OPTION, array() )->andReturn( array( Options::TITLE => 'Card' ) );

		$this->assertSame( 'Card', Options::load()->get( Options::TITLE ) );
	}

	public function testLoadSurvivesAMangledOption(): void {
		Functions\when( 'get_option' )->justReturn( 'garbage' );

		$this->assertSame( 'no', Options::load()->get( Options::ENABLED ) );
	}

	public function testUpdateMergesSavesAndReturnsTheNewValues(): void {
		$stored = array(
			Options::TITLE => 'Card',
			'woo_own_key'  => 'kept',
		);
		Functions\expect( 'update_option' )
			->once()
			->with( Options::OPTION, \Mockery::on( fn ( $v ) => 'Card' === $v[ Options::TITLE ] && 'acct_9' === $v[ Options::ACCOUNT_ID ] && 'kept' === $v['woo_own_key'] ), true )
			->andReturn( true );

		$updated = ( new Options( $stored ) )->update( array( Options::ACCOUNT_ID => 'acct_9' ) );

		$this->assertSame( 'acct_9', $updated->get( Options::ACCOUNT_ID ) );
		$this->assertSame( 'Card', $updated->get( Options::TITLE ) );
	}

	public function testUpdateRefusesUnknownKeysBeforeSaving(): void {
		Functions\expect( 'update_option' )->never();
		$this->expectException( \InvalidArgumentException::class );

		( new Options( array() ) )->update( array( 'nope' => 'x' ) );
	}

	public function testConnectedNeedsEndpointSecretAndAccount(): void {
		$this->assertTrue( ( new Options( self::CONNECTED ) )->is_connected() );

		foreach ( array( Options::ENDPOINT, Options::SECRET_KEY, Options::ACCOUNT_ID ) as $missing ) {
			$values = self::CONNECTED;
			unset( $values[ $missing ] );
			$this->assertFalse( ( new Options( $values ) )->is_connected(), $missing );
		}
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function integrations(): array {
		return array(
			'pro inline'     => array( 'pro', 'inline', 'inline' ),
			'pro redirect'   => array( 'pro', 'redirect', 'redirect' ),
			'lite inline'    => array( 'lite', 'inline', 'redirect' ),
			'unknown mode'   => array( '', 'inline', 'redirect' ),
			'garbage choice' => array( 'pro', 'iframe', 'redirect' ),
		);
	}

	#[DataProvider( 'integrations' )]
	public function testInlineOnlyInPro( string $mode, string $chosen, string $effective ): void {
		$options = new Options(
			array(
				Options::ACCOUNT_MODE => $mode,
				Options::INTEGRATION  => $chosen,
			)
		);

		$this->assertSame( $effective, $options->integration() );
		$this->assertSame( 'pro' === $mode, $options->is_pro() );
	}

	public function testYes(): void {
		$options = new Options(
			array(
				Options::SEND_ITEMS => 'yes',
				Options::DEBUG_LOG  => 'no',
			)
		);

		$this->assertTrue( $options->yes( Options::SEND_ITEMS ) );
		$this->assertFalse( $options->yes( Options::DEBUG_LOG ) );
	}

	public function testInstallIdIsMadeOnceAndKept(): void {
		Functions\expect( 'update_option' )->once()->andReturn( true );

		$first = ( new Options( array() ) )->ensure_install_id();
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{12}$/', $first->install_id() );

		$this->assertSame( $first, $first->ensure_install_id() );
	}

	public function testSecretsNeverShowInDebugOutput(): void {
		$options = new Options( self::CONNECTED + array( Options::WEBHOOK_SECRET => 'whsec_shh' ) );

		$dump = print_r( $options, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r

		$this->assertStringNotContainsString( 'sk_test_secret', $dump );
		$this->assertStringNotContainsString( 'whsec_shh', $dump );
		$this->assertStringContainsString( 'https://api.example.com', $dump );
	}
}
