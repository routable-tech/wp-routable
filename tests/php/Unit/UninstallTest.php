<?php
/**
 * Tests for uninstall.php.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Payments\Customers;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Fakes\FakeWpdb;
use Routable\Woo\Tests\TestCase;
use Routable\Woo\Tests\Unit\Api\FakeApi;
use Routable\Woo\Uninstaller;

final class UninstallTest extends TestCase {

	/**
	 * Option names deleted one by one.
	 *
	 * @var list<string>
	 */
	private array $deleted = array();

	/**
	 * Transients deleted one by one.
	 *
	 * @var list<string>
	 */
	private array $transients = array();

	private FakeWpdb $wpdb;

	protected function setUp(): void {
		parent::setUp();
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'wp-routable/wp-routable.php' );
		}
		$this->deleted    = array();
		$this->transients = array();
		Functions\when( 'delete_option' )->alias(
			function ( string $name ): bool {
				$this->deleted[] = $name;
				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			function ( string $name ): bool {
				$this->transients[] = $name;
				return true;
			}
		);
		Functions\when( 'wp_json_encode' )->alias( static fn ( $data ) => json_encode( $data ) );
		$logger = \Mockery::mock( \WC_Logger_Interface::class );
		$logger->shouldReceive( 'log' );
		Functions\when( 'wc_get_logger' )->justReturn( $logger );
		$this->wpdb      = new FakeWpdb();
		$GLOBALS['wpdb'] = $this->wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- No WordPress here: the test's database.
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * Runs uninstall.php over the saved settings.
	 *
	 * @param mixed $settings The option's value.
	 */
	private function uninstall( mixed $settings = false ): void {
		Functions\when( 'get_option' )->justReturn( $settings );
		require dirname( __DIR__, 3 ) . '/uninstall.php';
	}

	private const TEMPORARY = array(
		'_routable_lock_%',
		'_transient_routable_notice_%',
		'_transient_timeout_routable_notice_%',
		'_transient_routable_status_%',
		'_transient_timeout_routable_status_%',
	);

	/**
	 * Settings that delete everything.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function deletes(): array {
		return array(
			'nothing saved'    => array( false ),
			'not an array'     => array( 'yes' ),
			'never chosen'     => array( array( 'enabled' => 'yes' ) ),
			'chosen to delete' => array( array( 'keep_data' => 'no' ) ),
		);
	}

	/**
	 * Everything goes.
	 *
	 * @param mixed $settings The option's value.
	 */
	#[DataProvider( 'deletes' )]
	public function testItDeletesTheDataByDefault( mixed $settings ): void {
		$this->uninstall( $settings );

		$this->assertSame( array( 'woocommerce_routable_settings' ), $this->deleted );
		$this->assertSame( array( 'routable_wizard_redirect' ), $this->transients );
		$this->assertSame( array_merge( self::TEMPORARY, array( '_routable_customer_%' ) ), array_column( $this->wpdb->calls, 1 ) );
		$this->assertSame( array( 'delete' ), array_values( array_unique( array_column( $this->wpdb->calls, 0 ) ) ) );
	}

	public function testChoosingToKeepLeavesTheSettingsAndCustomers(): void {
		$this->uninstall( array( 'keep_data' => 'yes' ) );

		$this->assertSame( array(), $this->deleted );
		$this->assertSame( self::TEMPORARY, array_column( $this->wpdb->calls, 1 ), 'Temporary rows still go.' );
		$this->assertSame( array( 'routable_wizard_redirect' ), $this->transients );
	}

	public function testTheOptionNameAndKeepKeyMatchTheClasses(): void {
		$this->assertSame( 'woocommerce_routable_settings', Options::OPTION );
		$this->assertSame( 'keep_data', Options::KEEP_DATA );
		$this->assertSame( '_routable_customer_', Customers::META_PREFIX );
	}

	// The webhook at Routable.

	private const WEBHOOK_ROUTE = 'DELETE /webhook-endpoints/we_1';

	/**
	 * Saved settings with a webhook.
	 *
	 * @param array<string, string> $override Settings to change.
	 * @return array<string, string>
	 */
	private static function connected( array $override = array() ): array {
		return $override + array(
			Options::ENDPOINT            => 'https://api.example.com',
			Options::SECRET_KEY          => 'sk_test_abc123',
			Options::ACCOUNT_ID          => 'acct_1',
			Options::WEBHOOK_ENDPOINT_ID => 'we_1',
			Options::WEBHOOK_SECRET      => 'whsec_abc',
		);
	}

	/**
	 * Runs the uninstall over a fake API.
	 *
	 * @param array<string, string> $settings The saved settings.
	 * @param FakeApi               $api      The API.
	 * @return array<string, mixed>|null What was saved to the option.
	 */
	private function run_over( array $settings, FakeApi $api ): ?array {
		$saved = null;
		Functions\when( 'get_option' )->justReturn( $settings );
		Functions\when( 'update_option' )->alias(
			static function ( string $name, array $values ) use ( &$saved ): bool {
				$saved = $values;

				return true;
			}
		);

		Uninstaller::run( $api );

		return $saved;
	}

	public function testDeletingRemovesTheWebhookAfterTheLocalData(): void {
		$api          = new FakeApi();
		$gone_by_then = false;
		$api->raw( self::WEBHOOK_ROUTE, '', 204 );
		$api->on_send(
			function () use ( &$gone_by_then ): void {
				$gone_by_then = array( Options::OPTION ) === $this->deleted;
			}
		);

		$saved = $this->run_over( self::connected(), $api );

		$this->assertCount( 1, $api->requests );
		$this->assertSame( 'DELETE', $api->last()->method );
		$this->assertStringEndsWith( '/webhook-endpoints/we_1', $api->last()->url );
		$this->assertTrue( $gone_by_then, 'A slow call can never leave the keys behind.' );
		$this->assertNull( $saved, 'The settings are not written back.' );
	}

	public function testKeepingRemovesTheWebhookAndForgetsItInTheKeptSettings(): void {
		$api = new FakeApi();
		$api->raw( self::WEBHOOK_ROUTE, '', 204 );

		$saved = $this->run_over( self::connected( array( Options::KEEP_DATA => 'yes' ) ), $api );

		$this->assertCount( 1, $api->requests );
		$this->assertSame( array(), $this->deleted );
		$this->assertSame( '', $saved[ Options::WEBHOOK_ENDPOINT_ID ] ?? null );
		$this->assertSame( '', $saved[ Options::WEBHOOK_SECRET ] ?? null );
		$this->assertSame( 'sk_test_abc123', $saved[ Options::SECRET_KEY ] ?? null, 'The rest is kept.' );
	}

	/**
	 * Failures that must not stop the uninstall.
	 *
	 * @return array<string, array{0: \Closure(FakeApi): void}>
	 */
	public static function failures(): array {
		return array(
			'already gone'   => array( static fn ( FakeApi $api ) => $api->error( self::WEBHOOK_ROUTE, 404, 'invalid_request_error', 'resource_missing' ) ),
			'a key refused'  => array( static fn ( FakeApi $api ) => $api->error( self::WEBHOOK_ROUTE, 401, 'authentication_error', 'invalid_api_key' ) ),
			'a server error' => array( static fn ( FakeApi $api ) => $api->server_error( self::WEBHOOK_ROUTE ) ),
			'no answer'      => array( static fn ( FakeApi $api ) => $api->unreachable( self::WEBHOOK_ROUTE ) ),
			'a PHP error'    => array( static fn ( FakeApi $api ) => $api->throws( self::WEBHOOK_ROUTE, new \Error( 'Broken' ) ) ),
		);
	}

	/**
	 * The plugin still goes, after one try.
	 *
	 * @param \Closure(FakeApi): void $fail Sets the failure up.
	 */
	#[DataProvider( 'failures' )]
	public function testAFailedRemovalNeverStopsTheUninstall( \Closure $fail ): void {
		$api = new FakeApi();
		$fail( $api );

		$this->run_over( self::connected(), $api );

		$this->assertCount( 1, $api->requests, 'Not tried again.' );
		$this->assertSame( array( Options::OPTION ), $this->deleted );
	}

	/**
	 * When there's nothing to call.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public static function nothing_to_remove(): array {
		return array(
			'no webhook'     => array( self::connected( array( Options::WEBHOOK_ENDPOINT_ID => '' ) ) ),
			'no secret key'  => array( self::connected( array( Options::SECRET_KEY => '' ) ) ),
			'no endpoint'    => array( self::connected( array( Options::ENDPOINT => '' ) ) ),
			'a bad endpoint' => array( self::connected( array( Options::ENDPOINT => 'not a url' ) ) ),
		);
	}

	/**
	 * Nothing's sent, and the data still goes.
	 *
	 * @param array<string, string> $settings The saved settings.
	 */
	#[DataProvider( 'nothing_to_remove' )]
	public function testNothingToRemove( array $settings ): void {
		$api = new FakeApi();

		$this->run_over( $settings, $api );

		$this->assertSame( array(), $api->requests );
		$this->assertSame( array( Options::OPTION ), $this->deleted );
	}
}
