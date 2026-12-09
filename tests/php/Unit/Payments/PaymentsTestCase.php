<?php
/**
 * Base for builder 2's tests: a connected Options, a fake API, SDK clients over it, API object fixtures.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Brain\Monkey\Functions;
use Routable\Woo\Vendor\Routable\Resource\Payment;
use Routable\Woo\Vendor\Routable\Resource\Refund;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\Logger;
use Routable\Woo\Tests\Fakes\FakeWpdb;
use Routable\Woo\Tests\TestCase;
use Routable\Woo\Tests\Unit\Api\FakeApi;

/**
 * Payments, refunds, webhooks and the return page share these.
 */
abstract class PaymentsTestCase extends TestCase {

	protected const INSTALL = 'a1b2c3d4e5f6';

	protected const ENDPOINT = 'https://api.example.com';

	protected FakeApi $api;

	/**
	 * Every line logged: [level, message].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	protected array $logged = array();

	/** The options table under the locks. */
	protected FakeWpdb $wpdb;

	/**
	 * Orders wc_get_order() finds, by ID.
	 *
	 * @var array<int, \WC_Order>
	 */
	protected array $stored = array();

	/**
	 * What wc_create_refund() was asked for.
	 *
	 * @var list<array<string, mixed>>
	 */
	protected array $created_refunds = array();

	/**
	 * WordPress user meta, by user ID and key.
	 *
	 * @var array<int, array<string, string>>
	 */
	protected array $user_meta = array();

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		$this->user_meta = array();
		Functions\when( 'get_user_meta' )->alias(
			function ( int $user_id, string $key ): string {
				return $this->user_meta[ $user_id ][ $key ] ?? '';
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			function ( int $user_id, string $key, string $value ): bool {
				$this->user_meta[ $user_id ][ $key ] = $value;

				return true;
			}
		);
		Functions\when( 'delete_user_meta' )->alias(
			function ( int $user_id, string $key ): bool {
				unset( $this->user_meta[ $user_id ][ $key ] );

				return true;
			}
		);
		Functions\when( 'home_url' )->alias(
			static function ( string $path = '' ): string {
				return 'https://shop.example' . ( '' === $path ? '' : '/' . ltrim( $path, '/' ) );
			}
		);
		Functions\when( 'wp_strip_all_tags' )->alias(
			static function ( string $text ): string {
				return trim( strip_tags( $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- The real function's behaviour.
			}
		);
		Functions\when( 'absint' )->alias(
			static function ( $value ): int {
				return abs( (int) $value );
			}
		);
		$this->api    = new FakeApi();
		$this->logged = array();
		$logger       = \Mockery::mock( \WC_Logger_Interface::class );
		$logger->shouldReceive( 'log' )->andReturnUsing(
			function ( string $level, string $message ): void {
				$this->logged[] = array( $level, $message );
			}
		);
		Functions\when( 'wc_get_logger' )->justReturn( $logger );
		Functions\when( 'wp_cache_delete' )->justReturn( true );
		Functions\when( 'wp_json_encode' )->alias( static fn ( $data ) => json_encode( $data ) );
		Functions\when( 'wp_parse_url' )->alias( static fn ( string $url, int $component = -1 ) => parse_url( $url, $component ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- The real function's behaviour.
		$this->wpdb      = new FakeWpdb();
		$GLOBALS['wpdb'] = $this->wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- No WordPress here: the test's database.
		$this->stored    = array();
		// What the database holds: an order stored with store(), else none (the caller's copy is used).
		Functions\when( 'wc_get_order' )->alias(
			function ( $id ) {
				return $this->stored[ (int) $id ] ?? false;
			}
		);
		$this->created_refunds = array();
		// As WooCommerce does it: refuses more than is left, and a refund of all that's left makes the order Refunded.
		Functions\when( 'wc_create_refund' )->alias(
			function ( array $args ) {
				$this->created_refunds[] = $args;
				$order                   = wc_get_order( $args['order_id'] );
				if ( ! $order instanceof \WC_Order ) {
					return new \WP_Error( 'error', 'Invalid order ID.' );
				}
				if ( (float) $args['amount'] > $order->get_remaining_refund_amount() ) {
					return new \WP_Error( 'error', 'Invalid refund amount.' );
				}
				$refund = new \WC_Order_Refund( 500 + count( $this->created_refunds ) );
				$refund->set_amount( $args['amount'] );
				$refund->set_reason( $args['reason'] );
				$order->add_refund( $refund );
				if ( $order->get_remaining_refund_amount() <= 0.0 ) {
					$order->update_status( 'refunded' );
				}

				return $refund;
			}
		);
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * Puts an order "in the database": wc_get_order() hands it back.
	 *
	 * @param \WC_Order $order The order.
	 */
	protected function store( \WC_Order $order ): \WC_Order {
		$this->stored[ (int) $order->get_id() ] = $order;

		return $order;
	}

	/**
	 * Saved settings of a connected Pro sandbox shop.
	 *
	 * @param array<string, string> $override Settings to change.
	 */
	protected function options( array $override = array() ): Options {
		return new Options(
			$override + array(
				Options::ENABLED          => 'yes',
				Options::ENDPOINT         => self::ENDPOINT,
				Options::SECRET_KEY       => 'sk_test_abc123',
				Options::PUBLIC_KEY       => 'pk_test_' . str_repeat( 'a', 32 ),
				Options::ACCOUNT_ID       => 'acct_1',
				Options::ACCOUNT_NAME     => 'Example Shop',
				Options::ACCOUNT_MODE     => 'pro',
				Options::ACCOUNT_LIVEMODE => 'no',
				Options::INSTALL_ID       => self::INSTALL,
				Options::WEBHOOK_SECRET   => 'whsec_test_secret',
			)
		);
	}

	/**
	 * SDK clients over the fake API.
	 *
	 * @param Options|null $options The settings; connected by default.
	 */
	protected function clients( ?Options $options = null ): ClientFactory {
		return new ClientFactory( $options ?? $this->options(), $this->api );
	}

	/**
	 * The logger over the mocked wc_get_logger().
	 *
	 * @param Options|null $options The settings.
	 */
	protected function logger( ?Options $options = null ): Logger {
		return new Logger( $options ?? $this->options() );
	}

	/**
	 * An order paid with Routable.
	 *
	 * @param int    $id    The ID.
	 * @param string $total The total.
	 */
	protected function order( int $id = 42, string $total = '49.99' ): \WC_Order {
		$order = new \WC_Order( $id );
		$order->set_total( $total );
		$order->set_currency( 'EUR' );
		$order->set_order_key( 'wc_order_abc' );
		$order->set_payment_method( 'routable' );

		return $order;
	}

	/**
	 * An order whose current payment is the given one.
	 *
	 * @param string $payment_id `pay_…`.
	 * @param string $status     The status last seen.
	 */
	protected function order_with_payment( string $payment_id = 'pay_1', string $status = 'requires_payment_method' ): \WC_Order {
		$order = $this->order();
		$order->update_meta_data( OrderMeta::PAYMENT_ID, $payment_id );
		$order->update_meta_data( OrderMeta::PAYMENT_STATUS, $status );

		return $order;
	}

	/**
	 * A payment object as the API sends it.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 * @return array<string, mixed>
	 */
	public static function payment_json( array $override = array() ): array {
		return $override + array(
			'id'              => 'pay_1',
			'object'          => 'payment',
			'status'          => 'requires_payment_method',
			'amount'          => 4999,
			'currency'        => 'EUR',
			'capture_mode'    => 'automatic',
			'type'            => 'one_off',
			'max_cards'       => 1,
			'cards'           => array(),
			'attempts'        => array(),
			'amount_captured' => 0,
			'amount_refunded' => 0,
			'created_at'      => '2026-11-05T10:00:00Z',
			'livemode'        => false,
			'metadata'        => array(
				'woo_order_id' => '42',
				'woo_site'     => 'https://shop.example/',
			),
		);
	}

	/**
	 * A payment resource.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 */
	public static function payment( array $override = array() ): Payment {
		return Payment::fromArray( self::payment_json( $override ) );
	}

	/**
	 * A declined payment's fields.
	 *
	 * @param string|null $message The decline's message.
	 * @return array<string, mixed>
	 */
	public static function declined( ?string $message = 'Your card was declined.' ): array {
		return array(
			'status'       => 'failed',
			'failure_code' => 'hard_decline',
			'decline'      => array(
				'category' => 'hard_decline',
				'advice'   => 'update_card',
				'code'     => '05',
				'message'  => $message,
			),
		);
	}

	/**
	 * A refund object as the API sends it.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 * @return array<string, mixed>
	 */
	public static function refund_json( array $override = array() ): array {
		return $override + array(
			'id'         => 're_1',
			'object'     => 'refund',
			'payment_id' => 'pay_1',
			'amount'     => 1250,
			'currency'   => 'EUR',
			'status'     => 'pending',
			'created_at' => '2026-11-05T11:00:00Z',
			'livemode'   => false,
			'metadata'   => array(
				'woo_order_id' => '42',
				'woo_site'     => 'https://shop.example/',
			),
		);
	}

	/**
	 * A refund resource.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 */
	public static function refund( array $override = array() ): Refund {
		return Refund::fromArray( self::refund_json( $override ) );
	}

	/**
	 * A webhook endpoint object as the API sends it.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 * @return array<string, mixed>
	 */
	public static function endpoint_json( array $override = array() ): array {
		return $override + array(
			'id'             => 'we_1',
			'object'         => 'webhook_endpoint',
			'url'            => 'https://shop.example/wp-json/routable/v1/webhook',
			'enabled_events' => \Routable\Woo\Webhooks\EndpointManager::EVENTS,
			'status'         => 'enabled',
			'description'    => 'WooCommerce',
			'created_at'     => '2026-11-05T09:00:00Z',
			'livemode'       => false,
			'failing_since'  => null,
		);
	}

	/**
	 * An event as delivered.
	 *
	 * @param string               $type     The type.
	 * @param array<string, mixed> $data     `data.object`.
	 * @param array<string, mixed> $override Fields to change.
	 * @return array<string, mixed>
	 */
	public static function event_json( string $type, array $data, array $override = array() ): array {
		return $override + array(
			'id'         => 'evt_1',
			'object'     => 'event',
			'type'       => $type,
			'created_at' => '2026-11-05T10:01:00Z',
			'livemode'   => false,
			'data'       => array( 'object' => $data ),
		);
	}

	/**
	 * The JSON body of the last request.
	 *
	 * @return array<string, mixed>
	 */
	protected function last_body(): array {
		$body = json_decode( (string) $this->api->last()->body, true );

		return is_array( $body ) ? $body : array();
	}

	/**
	 * A header of the last request.
	 *
	 * @param string $name Lower case.
	 */
	protected function last_header( string $name ): ?string {
		$headers = array_change_key_case( $this->api->last()->headers, CASE_LOWER );

		return $headers[ $name ] ?? null;
	}

	/**
	 * Logged messages, joined, for "never logs X" checks.
	 */
	protected function log_text(): string {
		return implode( "\n", array_column( $this->logged, 1 ) );
	}
}
