<?php
/**
 * Tests for StatusSync.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Vendor\Routable\Exception\NotFoundException;
use Routable\Woo\Payments\OrderBusyException;
use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Payments\Outcome;
use Routable\Woo\Payments\StatusSync;
use Routable\Woo\Settings\Options;

final class StatusSyncTest extends PaymentsTestCase {

	/** A second payment of the order, succeeded. */
	private const SECOND_SUCCEEDED = array(
		'id'     => 'pay_2',
		'status' => 'succeeded',
	);

	private function sync( ?Options $options = null ): StatusSync {
		return new StatusSync( $this->clients( $options ), new OrderLock(), $this->logger( $options ) );
	}

	/**
	 * @return iterable<string, array{string, Outcome}>
	 */
	public static function statuses(): iterable {
		yield 'succeeded' => array( 'succeeded', Outcome::Approved );
		yield 'partially refunded' => array( 'partially_refunded', Outcome::Approved );
		yield 'refunded' => array( 'refunded', Outcome::Approved );
		yield 'failed' => array( 'failed', Outcome::Failed );
		yield 'canceled' => array( 'canceled', Outcome::Failed );
		yield 'expired' => array( 'expired', Outcome::Failed );
		yield 'requires action' => array( 'requires_action', Outcome::Action );
		yield 'requires payment method' => array( 'requires_payment_method', Outcome::Pending );
		// On a hosted payment: the customer is still on its page. A card fields' one fails on the order (outcome_on).
		yield 'declined' => array( 'declined', Outcome::Pending );
		yield 'processing' => array( 'processing', Outcome::Pending );
		// Automatic capture follows approval within seconds and can still fail: the order waits for `succeeded`.
		yield 'requires capture' => array( 'requires_capture', Outcome::Pending );
		yield 'unknown' => array( 'something_new', Outcome::Pending );
	}

	#[DataProvider( 'statuses' )]
	public function testOutcomeOfEachStatus( string $status, Outcome $expected ): void {
		$this->assertSame( $expected, StatusSync::outcome_of( self::payment( array( 'status' => $status ) ) ) );
	}

	#[DataProvider( 'statuses' )]
	public function testSavedOutcomeReadsTheStatusLastSeen( string $status, Outcome $expected ): void {
		$this->assertSame( $expected, $this->sync()->saved_outcome( $this->order_with_payment( 'pay_1', $status ) ) );
	}

	public function testSavedOutcomeOfAPaidOrderIsApproved(): void {
		$order = $this->order_with_payment( 'pay_1', 'processing' );
		$order->payment_complete( 'pay_1' );

		$this->assertSame( Outcome::Approved, $this->sync()->saved_outcome( $order ) );
	}

	public function testSavedOutcomeWithoutAPaymentIsPending(): void {
		$this->assertSame( Outcome::Pending, $this->sync()->saved_outcome( $this->order() ) );
	}

	public function testApprovedCompletesTheOrderOnce(): void {
		$order   = $this->order_with_payment();
		$payment = self::payment( array( 'status' => 'succeeded' ) );

		$this->assertSame( Outcome::Approved, $this->sync()->apply( $order, $payment ) );
		$this->assertSame( Outcome::Approved, $this->sync()->apply( $order, $payment ) );

		$this->assertSame( 1, $order->get_payment_complete_count() );
		$this->assertSame( 'pay_1', $order->get_transaction_id() );
		$this->assertSame( 'processing', $order->get_status() );
		$this->assertSame( 'succeeded', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertSame( 'no', $order->get_meta( OrderMeta::LIVEMODE ) );
		$this->assertCount( 1, $order->get_added_notes() );
		$this->assertStringContainsString( 'pay_1', $order->get_added_notes()[0]['note'] );
	}

	public function testLivemodeIsSaved(): void {
		$order = $this->order_with_payment();

		$live = array(
			'status'   => 'processing',
			'livemode' => true,
		);
		$this->sync()->apply( $order, self::payment( $live ) );

		$this->assertSame( 'yes', $order->get_meta( OrderMeta::LIVEMODE ) );
		$this->assertGreaterThanOrEqual( 1, $order->get_save_count() );
	}

	public function testAnOrderPaidAlreadyIsNotCompletedAgain(): void {
		$order = $this->order_with_payment();
		$order->set_status( 'completed' );

		$this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) );

		$this->assertSame( 0, $order->get_payment_complete_count() );
		$this->assertSame( 'completed', $order->get_status() );
	}

	public function testARefundedOrderIsNotCompletedAgain(): void {
		$order = $this->order_with_payment();
		$order->set_status( 'refunded' );

		$this->sync()->apply( $order, self::payment( array( 'status' => 'refunded' ) ) );

		$this->assertSame( 0, $order->get_payment_complete_count() );
		$this->assertSame( 'refunded', $order->get_status() );
	}

	public function testACancelledOrderIsCompletedWhenItsPaymentSucceeds(): void {
		$order = $this->order_with_payment();
		$order->set_status( 'cancelled' );

		$this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) );

		$this->assertSame( 1, $order->get_payment_complete_count() );
	}

	public function testADeclineFailsTheOrderWithItsMessageOnce(): void {
		$order   = $this->order_with_payment();
		$payment = self::payment( self::declined( 'Insufficient funds.' ) );

		$this->assertSame( Outcome::Failed, $this->sync()->apply( $order, $payment ) );
		$this->sync()->apply( $order, $payment );

		$this->assertSame( 'failed', $order->get_status() );
		$this->assertSame( 'failed', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertCount( 1, $order->get_added_notes() );
		$this->assertStringContainsString( 'Insufficient funds.', $order->get_added_notes()[0]['note'] );
		$this->assertStringContainsString( 'pay_1', $order->get_added_notes()[0]['note'] );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function ended(): iterable {
		yield 'expired' => array( 'expired' );
		yield 'canceled' => array( 'canceled' );
	}

	#[DataProvider( 'ended' )]
	public function testAnEndedPaymentFailsTheOrder( string $status ): void {
		$order = $this->order_with_payment();

		$this->assertSame( Outcome::Failed, $this->sync()->apply( $order, self::payment( array( 'status' => $status ) ) ) );

		$this->assertSame( 'failed', $order->get_status() );
	}

	public function testAFailureNeverUnpaysAPaidOrder(): void {
		$order = $this->order_with_payment();
		$order->payment_complete( 'pay_1' );

		$this->sync()->apply( $order, self::payment( self::declined() ) );

		$this->assertSame( 'processing', $order->get_status() );
		$this->assertSame( 'warning', $this->logged[0][0] );
	}

	/**
	 * @return iterable<string, array{string, Outcome}>
	 */
	public static function waiting(): iterable {
		yield 'requires action' => array( 'requires_action', Outcome::Action );
		yield 'processing' => array( 'processing', Outcome::Pending );
		yield 'requires capture' => array( 'requires_capture', Outcome::Pending );
		yield 'requires payment method' => array( 'requires_payment_method', Outcome::Pending );
	}

	#[DataProvider( 'waiting' )]
	public function testWaitingStatusesLeaveTheOrderPending( string $status, Outcome $expected ): void {
		$order = $this->order_with_payment();

		$this->assertSame( $expected, $this->sync()->apply( $order, self::payment( array( 'status' => $status ) ) ) );

		$this->assertSame( 'pending', $order->get_status() );
		$this->assertSame( $status, $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertSame( array(), $order->get_added_notes() );
	}

	public function testAnotherPaymentNeverFailsTheOrder(): void {
		$order = $this->order_with_payment( 'pay_2' );

		$this->sync()->apply( $order, self::payment( self::declined() ) );

		$this->assertSame( 'pending', $order->get_status() );
		$this->assertSame( 'requires_payment_method', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
	}

	public function testAnEarlierPaymentThatSucceededPaysAnUnpaidOrder(): void {
		$order = $this->order_with_payment( 'pay_2' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );

		$this->assertSame( Outcome::Approved, $this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) ) );

		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( 'succeeded', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertSame( 'pay_1', $order->get_transaction_id() );
		$this->assertSame( 1, $order->get_payment_complete_count() );
	}

	public function testAnEarlierPaymentThatSucceededOnAPaidOrderIsNotedForTheMerchant(): void {
		$order = $this->order_with_payment( 'pay_2', 'succeeded' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );
		$order->payment_complete( 'pay_2' );

		$this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) );

		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( 1, $order->get_payment_complete_count() );
		$notes = $order->get_added_notes();
		$this->assertCount( 1, $notes );
		$this->assertStringContainsString( 'pay_1', $notes[0]['note'] );
		$this->assertFalse( $notes[0]['customer'] );
		$this->assertSame( 'warning', $this->logged[0][0] );
	}

	public function testTheDuplicateNotePointsOnlyToTheDashboard(): void {
		$order = $this->order_with_payment( 'pay_2', 'succeeded' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );
		$order->payment_complete( 'pay_2' );

		$this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) );

		$this->assertSame(
			'Routable payment pay_1 also succeeded, but this order is paid by pay_2. Refund pay_1 in your Routable dashboard.',
			$order->get_added_notes()[0]['note']
		);
	}

	public function testAnEarlierPaymentTakingOverCancelsAndListsTheOpenCurrentOne(): void {
		$canceled = array(
			'id'     => 'pay_2',
			'status' => 'canceled',
		);
		$this->api->json( 'POST /payments/pay_2/cancel', self::payment_json( $canceled ), 202 );
		$order = $this->order_with_payment( 'pay_2', 'requires_payment_method' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );

		$this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) );

		$this->assertStringEndsWith( '/v1/payments/pay_2/cancel', $this->api->last()->url );
		$this->assertSame( 'pay_1,pay_2', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertTrue( $order->is_paid() );
	}

	public function testAnEarlierPaymentTakingOverListsAClosedCurrentOneWithoutACancel(): void {
		$order = $this->order_with_payment( 'pay_2', 'failed' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );

		$this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) );

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( 'pay_1,pay_2', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
	}

	public function testAThenBSucceedingNotesBForTheMerchant(): void {
		$this->api->error( 'POST /payments/pay_2/cancel', 409, 'invalid_request_error', 'payment_unexpected_state' );
		$order = $this->order_with_payment( 'pay_2', 'requires_payment_method' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );
		$sync = $this->sync();

		$sync->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) );
		$sync->apply( $order, self::payment( self::SECOND_SUCCEEDED ) );

		$this->assertSame( 1, $order->get_payment_complete_count() );
		$this->assertSame( 'pay_1', $order->get_transaction_id() );
		$last = $order->get_added_notes()[ count( $order->get_added_notes() ) - 1 ]['note'];
		$this->assertStringContainsString( 'Refund pay_2 in your Routable dashboard.', $last );
	}

	public function testASecondApplyOnAFreshCopyAfterTheFirstPaidDoesNothing(): void {
		$stored = $this->store( $this->order_with_payment() );
		$this->sync()->apply( $stored, self::payment( array( 'status' => 'succeeded' ) ) );

		$copy = $this->order_with_payment(); // Loaded before the first one paid it.
		$this->sync()->apply( $copy, self::payment( array( 'status' => 'succeeded' ) ) );

		$this->assertSame( 1, $stored->get_payment_complete_count() );
		$this->assertSame( 0, $copy->get_payment_complete_count() );
		$this->assertSame( array(), $copy->get_added_notes() );
	}

	public function testAFailureOnAFreshCopyOfAPaidOrderDoesNothing(): void {
		$stored = $this->store( $this->order_with_payment() );
		$stored->payment_complete( 'pay_1' );

		$copy = $this->order_with_payment();
		$this->sync()->apply( $copy, self::payment( self::declined() ) );

		$this->assertSame( 'pending', $copy->get_status() );
		$this->assertSame( array(), $copy->get_added_notes() );
	}

	public function testATransitionTakesAndReleasesTheStatusLock(): void {
		$this->sync()->apply( $this->order_with_payment(), self::payment( array( 'status' => 'succeeded' ) ) );

		$name = OrderLock::OPTION_PREFIX . OrderLock::STATUS . '42';
		$this->assertSame( array( 'insert', 'delete' ), array_column( $this->wpdb->calls, 0 ) );
		$this->assertSame( array( $name, $name ), array_column( $this->wpdb->calls, 1 ) );
		$this->assertSame( array(), $this->wpdb->rows );
	}

	public function testATransitionWhileAnotherRequestHoldsTheLockIsLeftToIt(): void {
		$this->wpdb->rows[ OrderLock::OPTION_PREFIX . OrderLock::STATUS . '42' ] = (string) ( time() + 30 );
		$order = $this->order_with_payment();

		$this->assertSame( Outcome::Approved, $this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) ) );

		$this->assertSame( 0, $order->get_payment_complete_count() );
		$this->assertSame( 'succeeded', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
	}

	public function testWaitingStatusesTakeNoLock(): void {
		$this->sync()->apply( $this->order_with_payment(), self::payment( array( 'status' => 'processing' ) ) );

		$this->assertSame( array(), $this->wpdb->calls );
	}

	public function testAPaymentThatIsNotTheOrdersChangesNothing(): void {
		$order = $this->order_with_payment( 'pay_2', 'succeeded' );
		$order->payment_complete( 'pay_2' );
		$notes = count( $order->get_added_notes() );

		$this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) );

		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertCount( $notes, $order->get_added_notes() );
		$this->assertSame( array(), $this->logged );
	}

	public function testRefreshRetrievesTheCurrentPayment(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order_with_payment();

		$this->assertSame( Outcome::Approved, $this->sync()->refresh( $order ) );

		$this->assertSame( 'GET', $this->api->last()->method );
		$this->assertStringEndsWith( '/v1/payments/pay_1', $this->api->last()->url );
		$this->assertSame( 'Bearer sk_test_abc123', $this->last_header( 'authorization' ) );
		$this->assertSame( 1, $order->get_payment_complete_count() );
	}

	public function testRefreshOfAPaidOrderAsksNothing(): void {
		$order = $this->order_with_payment();
		$order->payment_complete( 'pay_1' );

		$this->assertSame( Outcome::Approved, $this->sync()->refresh( $order ) );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testRefreshWithoutAPaymentIsPending(): void {
		$this->assertSame( Outcome::Pending, $this->sync()->refresh( $this->order() ) );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testRefreshOfAFinishedFailureAsksNothing(): void {
		$order = $this->order_with_payment( 'pay_1', 'failed' );
		$order->set_status( 'failed' );

		$this->assertSame( Outcome::Failed, $this->sync()->refresh( $order ) );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testRefreshWhenTheApiFailsIsPendingAndLogged(): void {
		$this->api->error( 'GET /payments/pay_1', 404, 'invalid_request_error', 'resource_missing' );
		$order = $this->order_with_payment();

		$this->assertSame( Outcome::Pending, $this->sync()->refresh( $order ) );

		$this->assertSame( 'pending', $order->get_status() );
		$this->assertSame( array( 'error', 'warning' ), array_column( $this->logged, 0 ), 'The API error, then what was done about it.' );
		$this->assertStringContainsString( 'resource_missing', $this->log_text() );
		$this->assertStringNotContainsString( 'sk_test_', $this->log_text() );
	}

	public function testRefreshWhenNotConnectedIsPending(): void {
		$options = $this->options( array( Options::SECRET_KEY => '' ) );

		$this->assertSame( Outcome::Pending, $this->sync( $options )->refresh( $this->order_with_payment() ) );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testRefreshPaymentHandsBackWhatItRead(): void {
		$this->api->json(
			'GET /payments/pay_1',
			self::payment_json(
				array(
					'status'      => 'requires_action',
					'next_action' => array(
						'type'       => 'three_d_secure',
						'url'        => 'https://acs.example/3ds',
						'expires_at' => '2026-11-05T10:15:00Z',
					),
				)
			)
		);

		$payment = $this->sync()->refresh_payment( $this->order_with_payment() );

		$this->assertSame( 'https://acs.example/3ds', $payment?->nextAction?->url );
	}

	public function testSyncAppliesTheNamedPaymentOfTheOrder(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order_with_payment();

		$this->assertSame( Outcome::Approved, $this->sync()->sync( $order, 'pay_1' ) );
		$this->assertSame( 1, $order->get_payment_complete_count() );
	}

	public function testSyncLetsApiFailuresThrough(): void {
		$this->api->error( 'GET /payments/pay_1', 404, 'invalid_request_error', 'resource_missing' );

		$this->expectException( NotFoundException::class );

		$this->sync()->sync( $this->order_with_payment(), 'pay_1' );
	}

	public function testSyncRefusesAPaymentOfAnotherOrder(): void {
		$this->api->json( 'GET /payments/pay_9', self::payment_json( array( 'id' => 'pay_9' ) ) );

		$this->assertSame( Outcome::Pending, $this->sync()->sync( $this->order_with_payment(), 'pay_9' ) );
		$this->assertSame( array(), $this->api->requests );
	}

	/**
	 * @return iterable<string, array{string, string, array<string, mixed>, string}>
	 */
	public static function left_alone(): iterable {
		$made_for = array(
			'woo_order_id' => '42',
			'woo_site'     => 'https://shop.example/',
		);

		// Method, earlier payments, the payment the API answers, why it's left alone ('' when it isn't).
		yield 'sync: the current payment' => array( 'sync', '', array( 'status' => 'succeeded' ), '' );
		yield 'sync: the current payment failed' => array( 'sync', '', array( 'status' => 'failed' ), '' );
		yield 'sync: an earlier payment succeeded' => array(
			'sync',
			'pay_0',
			array(
				'id'     => 'pay_0',
				'status' => 'succeeded',
			),
			'',
		);
		yield 'sync: an earlier payment failed' => array(
			'sync',
			'pay_0',
			array(
				'id'     => 'pay_0',
				'status' => 'failed',
			),
			'not_succeeded',
		);
		yield 'sync: not the order\'s' => array( 'sync', '', array( 'id' => 'pay_9' ), 'not_this_order' );
		yield 'adopt: succeeded' => array(
			'adopt',
			'',
			array(
				'id'       => 'pay_7',
				'status'   => 'succeeded',
				'metadata' => $made_for,
			),
			'',
		);
		yield 'adopt: did not succeed' => array(
			'adopt',
			'',
			array(
				'id'       => 'pay_7',
				'status'   => 'failed',
				'metadata' => $made_for,
			),
			'not_succeeded',
		);
		yield 'adopt: still open' => array(
			'adopt',
			'',
			array(
				'id'       => 'pay_7',
				'status'   => 'requires_payment_method',
				'metadata' => $made_for,
			),
			'not_succeeded',
		);
		yield 'adopt: not the order\'s' => array(
			'adopt',
			'',
			array(
				'id'       => 'pay_7',
				'status'   => 'succeeded',
				'metadata' => array( 'woo_order_id' => '7' ),
			),
			'not_this_order',
		);
		yield 'adopt: another total, noted' => array(
			'adopt',
			'',
			array(
				'id'       => 'pay_7',
				'status'   => 'succeeded',
				'amount'   => 3999,
				'metadata' => $made_for,
			),
			'',
		);
	}

	/**
	 * @param string               $method  `sync` or `adopt`.
	 * @param string               $earlier The order's earlier payments.
	 * @param array<string, mixed> $payment The payment's fields.
	 * @param string               $reason  What it says.
	 */
	#[DataProvider( 'left_alone' )]
	public function testItSaysWhenItLeftAnEventAlone( string $method, string $earlier, array $payment, string $reason ): void {
		$id = is_string( $payment['id'] ?? null ) ? $payment['id'] : 'pay_1';
		$this->api->json( 'GET /payments/' . $id, self::payment_json( $payment ) );
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, $earlier );
		$sync = $this->sync();

		$sync->$method( $order, $id );

		$this->assertSame( $reason, $sync->left_alone() );
	}

	public function testALaterCallForgetsWhyAnEarlierEventWasLeftAlone(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order_with_payment();
		$sync  = $this->sync();

		$sync->sync( $order, 'pay_9' );
		$this->assertSame( 'not_this_order', $sync->left_alone() );

		$sync->sync( $order, 'pay_1' );
		$this->assertSame( '', $sync->left_alone() );
	}

	// A payment only pays an order whose total and currency are its own.

	/**
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function other_totals(): iterable {
		yield 'an older, smaller total' => array( array( 'amount' => 3999 ) );
		yield 'a larger total' => array( array( 'amount' => 7499 ) );
		yield 'another currency' => array( array( 'currency' => 'USD' ) );
	}

	/**
	 * @param array<string, mixed> $fields Payment fields.
	 */
	#[DataProvider( 'other_totals' )]
	public function testAnEarlierPaymentForAnotherTotalIsNotedAndLeavesTheOrderUnpaid( array $fields ): void {
		$order = $this->order_with_payment( 'pay_2', 'requires_payment_method' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );

		$outcome = $this->sync()->apply( $order, self::payment( $fields + array( 'status' => 'succeeded' ) ) );

		$this->assertSame( Outcome::Pending, $outcome );
		$this->assertFalse( $order->is_paid() );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( array(), $this->api->requests, 'The open current payment is left alone.' );
		$notes = $order->get_added_notes();
		$this->assertCount( 1, $notes );
		$this->assertStringContainsString( 'Refund pay_1 in your Routable dashboard.', $notes[0]['note'] );
		$this->assertFalse( $notes[0]['customer'] );
		$this->assertSame( 'warning', $this->logged[0][0] );
	}

	public function testTheRefundNoteNamesBothTotals(): void {
		$order = $this->order_with_payment( 'pay_2' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );

		$this->sync()->apply(
			$order,
			self::payment(
				array(
					'status' => 'succeeded',
					'amount' => 3999,
				)
			)
		);

		$this->assertSame(
			'Routable payment pay_1 of 39.99 EUR succeeded, but this order\'s total is 49.99 EUR, so it was not marked paid. Refund pay_1 in your Routable dashboard.',
			$order->get_added_notes()[0]['note']
		);
	}

	/**
	 * @param array<string, mixed> $fields Payment fields.
	 */
	#[DataProvider( 'other_totals' )]
	public function testTheCurrentPaymentForAnotherTotalIsNotedAndLetGo( array $fields ): void {
		$order = $this->order_with_payment( 'pay_1', 'processing' );

		$outcome = $this->sync()->apply( $order, self::payment( $fields + array( 'status' => 'succeeded' ) ) );

		$this->assertSame( Outcome::Pending, $outcome );
		$this->assertFalse( $order->is_paid() );
		$this->assertSame( '', $order->get_meta( OrderMeta::PAYMENT_ID ), 'A new payment can be made.' );
		$this->assertSame( '', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertContains( 'pay_1', StatusSync::canceled( $order ) );
		$this->assertStringContainsString( 'Refund pay_1 in your Routable dashboard.', $order->get_added_notes()[0]['note'] );
	}

	public function testALetGoPaymentSaysSo(): void {
		$order = $this->order_with_payment( 'pay_1', 'requires_action' );
		$this->assertFalse( StatusSync::was_let_go( $order ), 'A current payment is still going.' );

		$this->sync()->apply(
			$order,
			self::payment(
				array(
					'status' => 'succeeded',
					'amount' => 3999,
				)
			)
		);

		$this->assertTrue( StatusSync::was_let_go( $order ) );
	}

	/**
	 * @return iterable<string, array{string, string, string, string, bool}>
	 */
	public static function let_go_states(): iterable {
		// Order status, current payment, earlier payments, refund noted, expected.
		yield 'never paid' => array( 'pending', '', '', '', false );
		yield 'a current payment' => array( 'pending', 'pay_2', 'pay_1', 'pay_1', false );
		yield 'the last earlier one was not noted' => array( 'pending', '', 'pay_1,pay_2', 'pay_1', false );
		yield 'cancelled, never noted' => array( 'pending', '', 'pay_1', '', false );
		yield 'the last earlier one was noted' => array( 'pending', '', 'pay_2,pay_1', 'pay_1', true );
		yield 'a failed order' => array( 'failed', '', 'pay_1', 'pay_1', true );
		yield 'paid since' => array( 'processing', '', 'pay_1', 'pay_1', false );
		yield 'refunded' => array( 'refunded', '', 'pay_1', 'pay_1', false );
	}

	#[DataProvider( 'let_go_states' )]
	public function testWasLetGoNeedsAnUnpaidOrderNoCurrentPaymentAndTheLastEarlierOneNoted( string $status, string $current, string $earlier, string $noted, bool $expected ): void {
		$order = $this->order();
		$order->set_status( $status );
		$order->update_meta_data( OrderMeta::PAYMENT_ID, $current );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, $earlier );
		$order->update_meta_data( OrderMeta::REFUND_NOTED, $noted );

		$this->assertSame( $expected, StatusSync::was_let_go( $order ) );
	}

	public function testARefundNoteIsAddedOncePerPayment(): void {
		$order = $this->order_with_payment( 'pay_2' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );
		$old = array(
			'status' => 'succeeded',
			'amount' => 3999,
		);

		$this->sync()->apply( $order, self::payment( $old ) );
		$this->sync()->apply( $order, self::payment( array( 'status' => 'refunded' ) + $old ) );

		$this->assertCount( 1, $order->get_added_notes() );
	}

	public function testRefreshOfACurrentPaymentForAnotherTotalIsPending(): void {
		$this->api->json(
			'GET /payments/pay_1',
			self::payment_json(
				array(
					'status' => 'succeeded',
					'amount' => 3999,
				)
			)
		);
		$order = $this->order_with_payment( 'pay_1', 'processing' );

		$this->assertSame( Outcome::Pending, $this->sync()->refresh( $order ) );
		$this->assertFalse( $order->is_paid() );
	}

	public function testAnUntrackedPaymentForAnotherTotalIsNotedAndLeavesTheOrderUnpaid(): void {
		$fields = array(
			'id'       => 'pay_7',
			'status'   => 'succeeded',
			'amount'   => 3999,
			'metadata' => array(
				'woo_order_id' => '42',
				'woo_site'     => 'https://shop.example/',
			),
		);
		$this->api->json( 'GET /payments/pay_7', self::payment_json( $fields ) );
		$order = $this->order();

		$this->assertSame( Outcome::Pending, $this->sync()->adopt( $order, 'pay_7' ) );

		$this->assertFalse( $order->is_paid() );
		$this->assertSame( '', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertContains( 'pay_7', StatusSync::canceled( $order ) );
		$this->assertStringContainsString( 'Refund pay_7 in your Routable dashboard.', $order->get_added_notes()[0]['note'] );
	}

	// The status lock: only the order's latest current payment moves it, and a busy order is retried.

	public function testAStaleFailureOfAReplacedPaymentLeavesTheOrder(): void {
		$this->store( $this->order_with_payment( 'pay_2', 'processing' ) );
		$copy = $this->order_with_payment( 'pay_1', 'processing' ); // Read before pay_2 became current.

		$this->sync()->apply( $copy, self::payment( self::declined() ) );

		$this->assertSame( 'pending', $copy->get_status() );
		$this->assertSame( array(), $copy->get_added_notes() );
	}

	public function testAnApprovalOfAReplacedPaymentIsLeftForARetry(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$this->store( $this->order_with_payment( 'pay_2', 'processing' ) );
		$copy = $this->order_with_payment( 'pay_1', 'processing' );

		try {
			$this->sync()->sync( $copy, 'pay_1' );
			$this->fail( 'No exception.' );
		} catch ( OrderBusyException ) {
			$this->assertSame( 0, $copy->get_payment_complete_count() );
		}
	}

	public function testSyncWhileTheStatusLockIsHeldAsksForARetry(): void {
		$this->wpdb->rows[ OrderLock::OPTION_PREFIX . OrderLock::STATUS . '42' ] = (string) ( time() + 30 );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order_with_payment();

		$this->expectException( OrderBusyException::class );

		$this->sync()->sync( $order, 'pay_1' );
	}

	public function testSyncAfterTheLockIsFreeAgainPays(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order_with_payment();
		$sync  = $this->sync();
		$this->wpdb->rows[ OrderLock::OPTION_PREFIX . OrderLock::STATUS . '42' ] = (string) ( time() + 30 );
		try {
			$sync->sync( $order, 'pay_1' );
		} catch ( OrderBusyException ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Busy, as the test above checks.
		}
		$this->wpdb->rows = array();

		$this->assertSame( Outcome::Approved, $sync->sync( $order, 'pay_1' ) );
		$this->assertTrue( $order->is_paid() );
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, string}>
	 */
	public static function messages(): iterable {
		yield 'decline message' => array( self::declined( 'Insufficient funds.' ), 'Insufficient funds.' );
		yield 'decline without message' => array( self::declined( null ), 'Your card was declined. Please try another card.' );
		yield 'failure message' => array(
			array(
				'status'          => 'failed',
				'failure_code'    => 'authentication_failed',
				'failure_message' => 'Authentication failed.',
			),
			'Authentication failed.',
		);
		yield 'failed bare' => array( array( 'status' => 'failed' ), 'Your card was declined. Please try another card.' );
		yield 'expired' => array( array( 'status' => 'expired' ), 'Your payment session expired. Please try again.' );
		yield 'canceled' => array( array( 'status' => 'canceled' ), 'Your payment was cancelled. Please try again.' );
	}

	/**
	 * @param array<string, mixed> $fields Payment fields.
	 * @param string               $expected The message.
	 */
	#[DataProvider( 'messages' )]
	public function testMessageForTheCustomer( array $fields, string $expected ): void {
		$this->assertSame( $expected, StatusSync::message_of( self::payment( $fields ) ) );
	}

	public function testMessagesAreCutAndPlain(): void {
		$message = StatusSync::message_of( self::payment( self::declined( '<b>' . str_repeat( 'x', 400 ) . '</b>' ) ) );

		$this->assertSame( 255, mb_strlen( $message ) );
		$this->assertStringNotContainsString( '<b>', $message );
	}
}
