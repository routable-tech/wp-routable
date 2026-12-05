<?php
/**
 * Tests for Customers.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Vendor\Routable\Exception\ApiException;
use Routable\Woo\Vendor\Routable\Exception\InvalidRequestException;
use Routable\Woo\Vendor\Routable\Exception\NotFoundException;
use Routable\Woo\Vendor\Routable\Exception\TransportException;
use Routable\Woo\Payments\Customers;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Settings\Options;

final class CustomersTest extends PaymentsTestCase {

	private const ID = 'cus_7Lp3xR8kN2vQ5wTy';

	private const USER = 7;

	/** The saved ID's key for the test shop's account and mode. */
	private const KEY = Customers::META_PREFIX . 'acct_1_test';

	/**
	 * An order of a signed-in shopper.
	 *
	 * @param array<string, string> $billing Billing fields to change.
	 */
	private function shopper( array $billing = array() ): \WC_Order {
		$order = $this->order();
		$order->set_customer_id( self::USER );
		$billing += array(
			'email'      => 'ada@example.com',
			'first_name' => 'Ada',
			'last_name'  => 'Lovelace',
			'phone'      => '+44 20 7946 0000',
		);
		foreach ( $billing as $field => $value ) {
			$order->{'set_billing_' . $field}( $value );
		}

		return $order;
	}

	/**
	 * An API refusal.
	 *
	 * @param class-string<ApiException> $type   The exception.
	 * @param int                        $status Its status.
	 * @param string                     $code   Its code.
	 * @param string                     $param  Its param.
	 */
	private static function refusal( string $type, int $status, string $code, string $param ): ApiException {
		return new $type( 'Refused', $status, 'invalid_request_error', $code, $param, 'req_1', array() );
	}

	/**
	 * What a signed-in shopper without a saved ID sends, by billing details.
	 *
	 * @return array<string, array{0: array<string, string>, 1: array<string, mixed>|null}>
	 */
	public static function details(): array {
		$metadata = array(
			'woo_customer_id' => '7',
			'woo_site'        => 'https://shop.example/',
		);

		return array(
			'everything'           => array(
				array(),
				array(
					'email'    => 'ada@example.com',
					'name'     => 'Ada Lovelace',
					'phone'    => '+44 20 7946 0000',
					'metadata' => $metadata,
				),
			),
			'no email: a guest'    => array( array( 'email' => '' ), null ),
			'first name only'      => array(
				array(
					'last_name' => '',
					'phone'     => '',
				),
				array(
					'email'    => 'ada@example.com',
					'name'     => 'Ada',
					'metadata' => $metadata,
				),
			),
			'no name'              => array(
				array(
					'first_name' => '',
					'last_name'  => '',
					'phone'      => '',
				),
				array(
					'email'    => 'ada@example.com',
					'metadata' => $metadata,
				),
			),
			'a long name is cut'   => array(
				array(
					'first_name' => str_repeat( 'é', 250 ),
					'last_name'  => '',
					'phone'      => '',
				),
				array(
					'email'    => 'ada@example.com',
					'name'     => str_repeat( 'é', 200 ),
					'metadata' => $metadata,
				),
			),
			'a phone with letters' => array(
				array(
					'phone'     => '020 7946 ext 12',
					'last_name' => '',
				),
				array(
					'email'    => 'ada@example.com',
					'name'     => 'Ada',
					'metadata' => $metadata,
				),
			),
			'a phone too short'    => array(
				array(
					'phone'     => '1234',
					'last_name' => '',
				),
				array(
					'email'    => 'ada@example.com',
					'name'     => 'Ada',
					'metadata' => $metadata,
				),
			),
			'a phone too long'     => array(
				array(
					'phone'     => str_repeat( '1', 33 ),
					'last_name' => '',
				),
				array(
					'email'    => 'ada@example.com',
					'name'     => 'Ada',
					'metadata' => $metadata,
				),
			),
		);
	}

	/**
	 * Details from the order's billing.
	 *
	 * @param array<string, string>     $billing Billing fields to change.
	 * @param array<string, mixed>|null $want    What's sent.
	 */
	#[DataProvider( 'details' )]
	public function testDetails( array $billing, ?array $want ): void {
		$this->assertSame( $want, ( new Customers( $this->options() ) )->for_order( $this->shopper( $billing ) ) );
	}

	/**
	 * Who gets no customer.
	 *
	 * @return array<string, array{0: array<string, string>, 1: int}>
	 */
	public static function no_customer(): array {
		return array(
			'a guest'         => array( array(), 0 ),
			'the setting off' => array( array( Options::SAVE_CUSTOMERS => 'no' ), self::USER ),
			'no account'      => array( array( Options::ACCOUNT_ID => '' ), self::USER ),
		);
	}

	/**
	 * Nothing's sent.
	 *
	 * @param array<string, string> $settings Settings to change.
	 * @param int                   $user     The order's user.
	 */
	#[DataProvider( 'no_customer' )]
	public function testNoCustomer( array $settings, int $user ): void {
		$order = $this->shopper();
		$order->set_customer_id( $user );

		$this->assertNull( ( new Customers( $this->options( $settings ) ) )->for_order( $order ) );
	}

	public function testASavedIdIsSentWithTheEmailOnly(): void {
		$this->user_meta[ self::USER ][ self::KEY ] = self::ID;

		$this->assertSame(
			array(
				'id'    => self::ID,
				'email' => 'ada@example.com',
			),
			( new Customers( $this->options() ) )->for_order( $this->shopper() )
		);
	}

	public function testASavedIdWithoutAnEmailIsSentAlone(): void {
		$this->user_meta[ self::USER ][ self::KEY ] = self::ID;

		$this->assertSame( array( 'id' => self::ID ), ( new Customers( $this->options() ) )->for_order( $this->shopper( array( 'email' => '' ) ) ) );
	}

	/**
	 * A saved value that can't be used starts again.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function unusable(): array {
		return array(
			'another account' => array( Customers::META_PREFIX . 'acct_2_test', self::ID ),
			'the other mode'  => array( Customers::META_PREFIX . 'acct_1_live', self::ID ),
			'not an ID'       => array( self::KEY, 'nonsense' ),
		);
	}

	/**
	 * Another scope's ID is never sent.
	 *
	 * @param string $key   Where it's saved.
	 * @param string $value What's saved.
	 */
	#[DataProvider( 'unusable' )]
	public function testASavedValueThatCantBeUsed( string $key, string $value ): void {
		$this->user_meta[ self::USER ][ $key ] = $value;

		$sent = ( new Customers( $this->options() ) )->for_order( $this->shopper() );

		$this->assertIsArray( $sent );
		$this->assertArrayNotHasKey( 'id', $sent );
	}

	public function testALiveShopSavesUnderItsOwnKey(): void {
		$customers = new Customers( $this->options( array( Options::ACCOUNT_LIVEMODE => 'yes' ) ) );

		$customers->remember( $this->shopper(), self::payment( array( 'customer' => self::ID ) ) );

		$this->assertSame( array( Customers::META_PREFIX . 'acct_1_live' => self::ID ), $this->user_meta[ self::USER ] );
	}

	/**
	 * What's never saved.
	 *
	 * @return array<string, array{0: int, 1: array<string, mixed>}>
	 */
	public static function not_saved(): array {
		return array(
			'a guest order'     => array( 0, array( 'customer' => self::ID ) ),
			'no customer'       => array( self::USER, array() ),
			'not a customer ID' => array( self::USER, array( 'customer' => 'nonsense' ) ),
		);
	}

	/**
	 * Nothing's saved.
	 *
	 * @param int                  $user    The order's user.
	 * @param array<string, mixed> $payment The payment's fields.
	 */
	#[DataProvider( 'not_saved' )]
	public function testNotSaved( int $user, array $payment ): void {
		$order = $this->shopper();
		$order->set_customer_id( $user );

		( new Customers( $this->options() ) )->remember( $order, self::payment( $payment ) );

		$this->assertSame( array(), $this->user_meta );
	}

	/**
	 * Which failures are about the customer.
	 *
	 * @return array<string, array{0: array<string, mixed>|null, 1: \Routable\Woo\Vendor\Routable\Exception\RoutableException, 2: bool}>
	 */
	public static function refusals(): array {
		$sent = array( 'id' => self::ID );

		return array(
			'not found'        => array( $sent, self::refusal( NotFoundException::class, 404, 'customer_not_found', 'customer.id' ), true ),
			'a bad email'      => array( $sent, self::refusal( InvalidRequestException::class, 422, 'invalid_email', 'customer.email' ), true ),
			'a bad name'       => array( $sent, self::refusal( InvalidRequestException::class, 422, 'invalid_name', 'customer.name' ), true ),
			'a bad customer'   => array( $sent, self::refusal( InvalidRequestException::class, 400, 'invalid_request', 'customer' ), true ),
			'none sent'        => array( null, self::refusal( InvalidRequestException::class, 422, 'invalid_email', 'customer.email' ), false ),
			'another field'    => array( $sent, self::refusal( NotFoundException::class, 404, 'resource_missing', 'routing_profile' ), false ),
			'a similar field'  => array( $sent, self::refusal( InvalidRequestException::class, 422, 'invalid', 'customer_note' ), false ),
			'not a refusal'    => array( $sent, self::refusal( ApiException::class, 500, 'server_error', 'customer.id' ), false ),
			'no answer at all' => array( $sent, new TransportException( 'Timed out' ), false ),
		);
	}

	/**
	 * Which failures are about the customer.
	 *
	 * @param array<string, mixed>|null                  $sent What was sent.
	 * @param \Routable\Woo\Vendor\Routable\Exception\RoutableException      $e    The failure.
	 * @param bool                                       $want Whether it's about the customer.
	 */
	#[DataProvider( 'refusals' )]
	public function testIsRefusal( ?array $sent, \Routable\Woo\Vendor\Routable\Exception\RoutableException $e, bool $want ): void {
		$this->assertSame( $want, ( new Customers( $this->options() ) )->is_refusal( $sent, $e ) );
	}

	public function testWhatFollowsARefusal(): void {
		$this->user_meta[ self::USER ][ self::KEY ] = self::ID;
		$customers                                  = new Customers( $this->options() );
		$order                                      = $this->shopper();
		$bad_email                                  = self::refusal( InvalidRequestException::class, 422, 'invalid_email', 'customer.email' );
		$not_found                                  = self::refusal( NotFoundException::class, 404, 'customer_not_found', 'customer.id' );
		$with_email                                 = array(
			'id'    => self::ID,
			'email' => 'ada@example.com',
		);

		$this->assertSame( array( 'id' => self::ID ), $customers->next( $order, $with_email, $bad_email ), 'A refused email: the ID alone.' );
		$this->assertSame( self::ID, $this->user_meta[ self::USER ][ self::KEY ], 'The ID is kept.' );

		$new = $customers->next( $order, array( 'id' => self::ID ), $not_found );
		$this->assertSame( 'ada@example.com', $new['email'] ?? null, 'Gone: the details.' );
		$this->assertArrayNotHasKey( 'id', (array) $new );
		$this->assertArrayNotHasKey( self::KEY, $this->user_meta[ self::USER ], 'The ID is forgotten.' );

		$this->assertNull( $customers->next( $order, (array) $new, $bad_email ), 'Refused details: a guest.' );
	}

	public function testAnOpenPaymentKeepsWhatItWasMadeWith(): void {
		$customers = new Customers( $this->options() );
		$order     = $this->shopper();
		$first     = $customers->for_order( $order );

		$customers->pin( $order, $first );
		$this->user_meta[ self::USER ][ self::KEY ] = self::ID;

		$this->assertSame( $first, $customers->for_open_payment( $order ), 'The same request, so the same key still answers.' );
	}

	public function testAnOpenPaymentMadeAsAGuestStaysOne(): void {
		$customers = new Customers( $this->options() );
		$order     = $this->shopper();

		$customers->pin( $order, null );

		$this->assertNull( $customers->for_open_payment( $order ) );
	}

	public function testAChangedEmailOnAnOpenPaymentIsSent(): void {
		$customers = new Customers( $this->options() );
		$order     = $this->shopper();
		$customers->pin( $order, $customers->for_order( $order ) );
		$this->user_meta[ self::USER ][ self::KEY ] = self::ID;
		$order->set_billing_email( 'new@example.com' );

		$this->assertSame(
			array(
				'id'    => self::ID,
				'email' => 'new@example.com',
			),
			$customers->for_open_payment( $order )
		);
	}

	public function testAnOpenPaymentWithNothingKeptSendsTheCustomerNow(): void {
		$customers = new Customers( $this->options() );
		$order     = $this->shopper();
		$order->update_meta_data( OrderMeta::CUSTOMER_SENT, 'not json' );

		$this->assertSame( $customers->for_order( $order ), $customers->for_open_payment( $order ) );
	}

	public function testAGuestOrderKeepsNothing(): void {
		$customers = new Customers( $this->options() );
		$order     = $this->order();

		$customers->pin( $order, null );

		$this->assertSame( '', $order->get_meta( OrderMeta::CUSTOMER_SENT ) );
	}

	public function testTheSettingOffSendsNothingOnAnOpenPayment(): void {
		$on    = new Customers( $this->options() );
		$order = $this->shopper();
		$on->pin( $order, $on->for_order( $order ) );

		$this->assertNull( ( new Customers( $this->options( array( Options::SAVE_CUSTOMERS => 'no' ) ) ) )->for_open_payment( $order ) );
	}

	/**
	 * Saved requests read back.
	 *
	 * @return array<string, array{0: mixed, 1: array<string, mixed>|null}>
	 */
	public static function saved(): array {
		$good = array(
			'email'    => 'ada@example.com',
			'name'     => 'Ada',
			'metadata' => array( 'woo_customer_id' => '7' ),
		);

		return array(
			'good'           => array( $good, $good ),
			'an ID'          => array( array( 'id' => self::ID ), array( 'id' => self::ID ) ),
			'not an array'   => array( 'x', null ),
			'empty'          => array( array(), null ),
			'a number'       => array( array( 'email' => 1 ), null ),
			'bad metadata'   => array( array( 'metadata' => array( 'a' => 1 ) ), null ),
			'an unknown key' => array( array( 'other' => 'x' ), null ),
		);
	}

	/**
	 * Reads a saved customer back.
	 *
	 * @param mixed                     $saved What's saved.
	 * @param array<string, mixed>|null $want  What's read.
	 */
	#[DataProvider( 'saved' )]
	public function testReadBack( mixed $saved, ?array $want ): void {
		$this->assertSame( $want, Customers::read_back( $saved ) );
	}
}
