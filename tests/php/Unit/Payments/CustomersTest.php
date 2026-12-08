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
	 * What a signed-in shopper without a saved ID sends, by billing details: `create: true` with only what the order has.
	 *
	 * @return array<string, array{0: array<string, string>, 1: array<string, mixed>|null}>
	 */
	public static function details(): array {
		$metadata = array(
			'woo_customer_id' => '7',
			'woo_site'        => 'https://shop.example/',
		);

		return array(
			'everything'                       => array(
				array(),
				array(
					'create'   => true,
					'email'    => 'ada@example.com',
					'name'     => 'Ada Lovelace',
					'phone'    => '+44 20 7946 0000',
					'metadata' => $metadata,
				),
			),
			'no email: who pays, none kept'    => array(
				array( 'email' => '' ),
				array(
					'create' => false,
					'name'   => 'Ada Lovelace',
					'phone'  => '+44 20 7946 0000',
				),
			),
			'nothing at all: none'             => array(
				array(
					'email'      => '',
					'first_name' => '',
					'last_name'  => '',
					'phone'      => '',
				),
				null,
			),
			'first name only'                  => array(
				array(
					'last_name' => '',
					'phone'     => '',
				),
				array(
					'create'   => true,
					'email'    => 'ada@example.com',
					'name'     => 'Ada',
					'metadata' => $metadata,
				),
			),
			'no name'                          => array(
				array(
					'first_name' => '',
					'last_name'  => '',
					'phone'      => '',
				),
				array(
					'create'   => true,
					'email'    => 'ada@example.com',
					'metadata' => $metadata,
				),
			),
			'spaces only are none'             => array(
				array(
					'first_name' => ' ',
					'last_name'  => ' ',
					'phone'      => '  ',
				),
				array(
					'create'   => true,
					'email'    => 'ada@example.com',
					'metadata' => $metadata,
				),
			),
			'a long name is cut'               => array(
				array(
					'first_name' => str_repeat( 'é', 250 ),
					'last_name'  => '',
					'phone'      => '',
				),
				array(
					'create'   => true,
					'email'    => 'ada@example.com',
					'name'     => str_repeat( 'é', 200 ),
					'metadata' => $metadata,
				),
			),
			'a phone with letters is left out' => array(
				array(
					'phone'     => '020 7946 ext 12',
					'last_name' => '',
				),
				array(
					'create'   => true,
					'email'    => 'ada@example.com',
					'name'     => 'Ada',
					'metadata' => $metadata,
				),
			),
			'a phone too short is left out'    => array(
				array(
					'phone'     => '1234',
					'last_name' => '',
				),
				array(
					'create'   => true,
					'email'    => 'ada@example.com',
					'name'     => 'Ada',
					'metadata' => $metadata,
				),
			),
			'a phone too long is left out'     => array(
				array(
					'phone'     => str_repeat( '1', 33 ),
					'last_name' => '',
				),
				array(
					'create'   => true,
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
	 * Who gets no customer kept: what the order has of the email, name and phone, with `create: false`, never metadata.
	 *
	 * @return array<string, array{0: array<string, string>, 1: int, 2: array<string, string>, 3: array<string, mixed>|null}>
	 */
	public static function not_kept(): array {
		$all = array(
			'create' => false,
			'email'  => 'ada@example.com',
			'name'   => 'Ada Lovelace',
			'phone'  => '+44 20 7946 0000',
		);

		return array(
			'a guest'                => array( array(), 0, array(), $all ),
			'no account connected'   => array( array( Options::ACCOUNT_ID => '' ), self::USER, array(), $all ),
			'a guest with no name'   => array(
				array(),
				0,
				array(
					'first_name' => '',
					'last_name'  => ' ',
				),
				array(
					'create' => false,
					'email'  => 'ada@example.com',
					'phone'  => '+44 20 7946 0000',
				),
			),
			'a guest, the name cut'  => array(
				array(),
				0,
				array(
					'first_name' => str_repeat( 'é', 250 ),
					'last_name'  => '',
					'phone'      => '',
				),
				array(
					'create' => false,
					'email'  => 'ada@example.com',
					'name'   => str_repeat( 'é', 200 ),
				),
			),
			'a guest with no email'  => array(
				array(),
				0,
				array( 'email' => ' ' ),
				array(
					'create' => false,
					'name'   => 'Ada Lovelace',
					'phone'  => '+44 20 7946 0000',
				),
			),
			'a guest, a phone alone' => array(
				array(),
				0,
				array(
					'email'      => '',
					'first_name' => '',
					'last_name'  => '',
				),
				array(
					'create' => false,
					'phone'  => '+44 20 7946 0000',
				),
			),
			'a guest, a bad phone'   => array(
				array(),
				0,
				array( 'phone' => 'call me' ),
				array(
					'create' => false,
					'email'  => 'ada@example.com',
					'name'   => 'Ada Lovelace',
				),
			),
			'a guest with nothing'   => array(
				array(),
				0,
				array(
					'email'      => '',
					'first_name' => '',
					'last_name'  => '',
					'phone'      => '',
				),
				null,
			),
		);
	}

	/**
	 * Only what the order has is sent: never a blank field, nor metadata.
	 *
	 * @param array<string, string>     $settings Settings to change.
	 * @param int                       $user     The order's user.
	 * @param array<string, string>     $billing  Billing fields to change.
	 * @param array<string, mixed>|null $want     What's sent.
	 */
	#[DataProvider( 'not_kept' )]
	public function testNotKept( array $settings, int $user, array $billing, ?array $want ): void {
		$order = $this->shopper( $billing );
		$order->set_customer_id( $user );

		$this->assertSame( $want, ( new Customers( $this->options( $settings ) ) )->for_order( $order ) );
	}

	/**
	 * A saved ID is sent alone, whatever the order has.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public static function with_id(): array {
		return array(
			'everything' => array( array() ),
			'no email'   => array( array( 'email' => '' ) ),
			'nothing'    => array(
				array(
					'email'      => '',
					'first_name' => '',
					'last_name'  => '',
					'phone'      => '',
				),
			),
		);
	}

	/**
	 * The ID alone.
	 *
	 * @param array<string, string> $billing Billing fields to change.
	 */
	#[DataProvider( 'with_id' )]
	public function testASavedIdIsSentAlone( array $billing ): void {
		$this->user_meta[ self::USER ][ self::KEY ] = self::ID;

		$this->assertSame( array( 'id' => self::ID ), ( new Customers( $this->options() ) )->for_order( $this->shopper( $billing ) ) );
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

	/**
	 * What follows each refusal: a step that sends less each time, so it ends.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: array<string, mixed>|null, 4: bool}>
	 */
	public static function after_refusals(): array {
		$details  = array(
			'create'   => true,
			'email'    => 'ada@example.com',
			'name'     => 'Ada Lovelace',
			'phone'    => '+44 20 7946 0000',
			'metadata' => array(
				'woo_customer_id' => '7',
				'woo_site'        => 'https://shop.example/',
			),
		);
		$not_kept = array(
			'create' => false,
			'email'  => 'ada@example.com',
			'name'   => 'Ada Lovelace',
			'phone'  => '+44 20 7946 0000',
		);

		return array(
			'an ID gone: a new customer'                 => array( array( 'id' => self::ID ), 'customer_not_found', 'customer.id', $details, true ),
			'an ID refused: a new customer'              => array( array( 'id' => self::ID ), 'invalid_request', 'customer', $details, true ),
			'an ID with an email, from before'           => array(
				array(
					'id'    => self::ID,
					'email' => 'ada@example.com',
				),
				'invalid_email',
				'customer.email',
				$details,
				true,
			),
			'a new customer refused: none kept'          => array( $details, 'invalid_request', 'customer', $not_kept, false ),
			'its name refused: none kept, without it'    => array(
				$details,
				'invalid_name',
				'customer.name',
				array(
					'create' => false,
					'email'  => 'ada@example.com',
					'phone'  => '+44 20 7946 0000',
				),
				false,
			),
			'its email refused: none kept, without it'   => array(
				$details,
				'invalid_email',
				'customer.email',
				array(
					'create' => false,
					'name'   => 'Ada Lovelace',
					'phone'  => '+44 20 7946 0000',
				),
				false,
			),
			'its metadata refused: none kept, all of it' => array( $details, 'invalid_metadata', 'customer.metadata', $not_kept, false ),
			'none kept refused: none at all'             => array( $not_kept, 'invalid_phone', 'customer.phone', null, false ),
		);
	}

	/**
	 * After a refusal.
	 *
	 * @param array<string, mixed>      $sent   What was sent.
	 * @param string                    $code   The refusal's code.
	 * @param string                    $param  Its param.
	 * @param array<string, mixed>|null $want   What's sent next.
	 * @param bool                      $forget Whether the saved ID is forgotten.
	 */
	#[DataProvider( 'after_refusals' )]
	public function testWhatFollowsARefusal( array $sent, string $code, string $param, ?array $want, bool $forget ): void {
		$this->user_meta[ self::USER ][ self::KEY ] = self::ID;
		$type                                       = 'customer_not_found' === $code ? NotFoundException::class : InvalidRequestException::class;

		$next = ( new Customers( $this->options() ) )->next( $this->shopper(), $sent, self::refusal( $type, 'customer_not_found' === $code ? 404 : 422, $code, $param ) );

		$this->assertSame( $want, $next );
		$this->assertSame( $forget, ! isset( $this->user_meta[ self::USER ][ self::KEY ] ), 'The saved ID forgotten.' );
	}

	public function testRefusalsEnd(): void {
		$this->user_meta[ self::USER ][ self::KEY ] = self::ID;
		$customers                                  = new Customers( $this->options() );
		$order                                      = $this->shopper();
		$sent                                       = $customers->for_order( $order );
		$steps                                      = 0;
		while ( null !== $sent ) {
			$sent = $customers->next( $order, $sent, self::refusal( InvalidRequestException::class, 400, 'invalid_request', 'customer' ) );
			++$steps;
		}

		$this->assertSame( 3, $steps, 'An ID, a new customer, none kept: PaymentProcessor::MAX_CALLS counts three.' );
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

		$this->assertSame( array( 'id' => self::ID ), $customers->for_open_payment( $order ), 'Made again: the ID saved since, alone.' );
	}

	public function testAnOpenPaymentMadeWithTheIdKeepsIt(): void {
		$this->user_meta[ self::USER ][ self::KEY ] = self::ID;
		$customers                                  = new Customers( $this->options() );
		$order                                      = $this->shopper();
		$customers->pin( $order, $customers->for_order( $order ) );
		$order->set_billing_email( 'new@example.com' );

		$this->assertSame( array( 'id' => self::ID ), $customers->for_open_payment( $order ) );
	}

	public function testAnOpenPaymentFromBeforeKeepsItsEmail(): void {
		$customers = new Customers( $this->options() );
		$order     = $this->shopper();
		$before    = array(
			'id'    => self::ID,
			'email' => 'ada@example.com',
		);
		$customers->pin( $order, $before );

		$this->assertSame( $before, $customers->for_open_payment( $order ), 'Pinned by an earlier version: the same request.' );
	}

	public function testAnOpenPaymentWithNothingKeptSendsTheCustomerNow(): void {
		$customers = new Customers( $this->options() );
		$order     = $this->shopper();
		$order->update_meta_data( OrderMeta::CUSTOMER_SENT, 'not json' );

		$this->assertSame( $customers->for_order( $order ), $customers->for_open_payment( $order ) );
	}

	public function testAGuestOrderPinsWhatItSent(): void {
		$customers = new Customers( $this->options() );
		$order     = $this->order();

		$customers->pin( $order, null );

		$this->assertSame( 'none', $order->get_meta( OrderMeta::CUSTOMER_SENT ) );
	}

	public function testAGuestsOpenPaymentKeepsWhatItWasMadeWith(): void {
		$customers = new Customers( $this->options() );
		$order     = $this->shopper();
		$order->set_customer_id( 0 );
		$first = $customers->for_order( $order );
		$customers->pin( $order, $first );
		$order->set_billing_first_name( 'Augusta' );

		$this->assertSame( $first, $customers->for_open_payment( $order ), 'The same request, so the same key still answers.' );

		$order->set_billing_email( 'new@example.com' );
		$this->assertSame( 'new@example.com', $customers->for_open_payment( $order )['email'] ?? null, 'A changed email is sent.' );
	}

	public function testAGuestsOpenPaymentFromBeforeSendsNoneStill(): void {
		$order = $this->shopper();
		$order->set_customer_id( 0 );

		$this->assertNull( ( new Customers( $this->options() ) )->for_open_payment( $order ), 'Made with no customer, before guests sent theirs.' );
	}

	public function testRefusedGuestDetailsSendNone(): void {
		$order = $this->shopper();
		$order->set_customer_id( 0 );
		$customers = new Customers( $this->options() );
		$sent      = (array) $customers->for_order( $order );

		$this->assertTrue( $customers->is_refusal( $sent, self::refusal( InvalidRequestException::class, 422, 'invalid_email', 'customer.email' ) ) );
		$this->assertNull( $customers->next( $order, $sent, self::refusal( InvalidRequestException::class, 422, 'invalid_email', 'customer.email' ) ) );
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
			'good'            => array( $good, $good ),
			'an ID'           => array( array( 'id' => self::ID ), array( 'id' => self::ID ) ),
			'not an array'    => array( 'x', null ),
			'empty'           => array( array(), null ),
			'a number'        => array( array( 'email' => 1 ), null ),
			'bad metadata'    => array( array( 'metadata' => array( 'a' => 1 ) ), null ),
			'an unknown key'  => array( array( 'other' => 'x' ), null ),
			'not kept'        => array(
				array(
					'create' => false,
					'email'  => 'ada@example.com',
				),
				array(
					'create' => false,
					'email'  => 'ada@example.com',
				),
			),
			'create true'     => array(
				array(
					'create' => true,
					'email'  => 'ada@example.com',
				),
				array(
					'create' => true,
					'email'  => 'ada@example.com',
				),
			),
			'create a string' => array(
				array(
					'create' => 'no',
					'email'  => 'ada@example.com',
				),
				null,
			),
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
