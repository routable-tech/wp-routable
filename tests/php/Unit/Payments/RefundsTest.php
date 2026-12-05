<?php
/**
 * Tests for Refunds.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Vendor\Routable\Exception\NotFoundException;
use Routable\Woo\Payments\OrderBusyException;
use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Payments\Refunds;
use Routable\Woo\Settings\Options;

final class RefundsTest extends PaymentsTestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_option' )->justReturn( $this->options()->all() );
	}

	private function refunds( ?Options $options = null ): Refunds {
		$options = $options ?? $this->options();

		return new Refunds( $this->clients( $options ), $options, new OrderLock(), $this->logger( $options ) );
	}

	/**
	 * A paid order with one WooCommerce refund just made.
	 *
	 * @param string $amount The refund's amount.
	 */
	private function paid_order( string $amount = '12.50' ): \WC_Order {
		$order = $this->order_with_payment( 'pay_1', 'succeeded' );
		$order->payment_complete( 'pay_1' );
		$order->add_refund( $this->wc_refund( 99, $amount ) );

		return $order;
	}

	/**
	 * A WooCommerce refund.
	 *
	 * @param int    $id     Its ID.
	 * @param string $amount Its amount.
	 */
	private function wc_refund( int $id, string $amount ): \WC_Order_Refund {
		$refund = new \WC_Order_Refund( $id );
		$refund->set_amount( $amount );
		$refund->set_parent_id( 42 );

		return $refund;
	}

	/**
	 * The order's refund with an ID.
	 *
	 * @param \WC_Order $order The order.
	 * @param int       $id    The ID.
	 */
	private static function find( \WC_Order $order, int $id ): \WC_Order_Refund {
		foreach ( $order->get_refunds() as $refund ) {
			if ( $refund->get_id() === $id ) {
				return $refund;
			}
		}
		throw new \LogicException( 'No refund ' . $id );
	}

	/**
	 * The order's last note.
	 *
	 * @param \WC_Order $order The order.
	 */
	private static function last_note( \WC_Order $order ): string {
		$notes = $order->get_added_notes();

		return array() === $notes ? '' : (string) $notes[ count( $notes ) - 1 ]['note'];
	}

	public function testARefundGoesToTheApiAndIsNoted(): void {
		$this->api->json( 'POST /refunds', self::refund_json(), 202 );
		$order = $this->paid_order();
		$notes = count( $order->get_added_notes() );

		$this->assertTrue( $this->refunds()->refund( $order, 12.5, 'Damaged' ) );

		$this->assertSame( 'POST', $this->api->last()->method );
		$this->assertStringEndsWith( '/v1/refunds', $this->api->last()->url );
		$this->assertSame(
			array(
				'payment_id' => 'pay_1',
				'amount'     => 1250,
				'metadata'   => array(
					'woo_order_id'  => '42',
					'woo_site'      => 'https://shop.example/',
					'woo_refund_id' => '99',
					'woo_reason'    => 'Damaged',
				),
			),
			$this->last_body()
		);
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-refund-99', $this->last_header( 'idempotency-key' ) );
		$wc_refund = self::find( $order, 99 );
		$this->assertSame( 're_1', $wc_refund->get_meta( OrderMeta::REFUND_ID ) );
		$this->assertSame( 'pending', $wc_refund->get_meta( OrderMeta::REFUND_STATUS ) );
		$this->assertGreaterThanOrEqual( 1, $wc_refund->get_save_count() );
		$this->assertCount( $notes + 1, $order->get_added_notes() );
		$this->assertStringContainsString( 're_1', self::last_note( $order ) );
		$this->assertStringContainsString( '12.50 EUR', self::last_note( $order ) );
	}

	public function testNoReasonSendsNoReason(): void {
		$this->api->json( 'POST /refunds', self::refund_json(), 202 );

		$this->refunds()->refund( $this->paid_order(), 12.5, '  ' );

		$this->assertArrayNotHasKey( 'woo_reason', $this->last_body()['metadata'] );
		$this->assertArrayNotHasKey( 'reason', $this->last_body() );
	}

	public function testALongReasonIsCut(): void {
		$this->api->json( 'POST /refunds', self::refund_json(), 202 );

		$this->refunds()->refund( $this->paid_order(), 12.5, str_repeat( 'é', 600 ) );

		$this->assertSame( 500, mb_strlen( $this->last_body()['metadata']['woo_reason'] ) );
	}

	public function testNoAmountRefundsTheRest(): void {
		$this->api->json( 'POST /refunds', self::refund_json(), 202 );

		$this->refunds()->refund( $this->paid_order(), null, '' );

		$this->assertArrayNotHasKey( 'amount', $this->last_body() );
	}

	public function testTheNewestUnsentWooRefundIsTheOne(): void {
		$this->api->json( 'POST /refunds', self::refund_json( array( 'id' => 're_2' ) ), 202 );
		$order = $this->paid_order();
		self::find( $order, 99 )->update_meta_data( OrderMeta::REFUND_ID, 're_1' );
		$order->add_refund( $this->wc_refund( 100, '5.00' ) );
		$order->add_refund( $this->wc_refund( 98, '1.00' ) );

		$this->refunds()->refund( $order, 5.0, '' );

		$this->assertSame( 'woo-a1b2c3d4e5f6-42-refund-100', $this->last_header( 'idempotency-key' ) );
		$this->assertSame( 're_2', self::find( $order, 100 )->get_meta( OrderMeta::REFUND_ID ) );
	}

	/**
	 * @return iterable<string, array{float}>
	 */
	public static function bad_amounts(): iterable {
		yield 'zero' => array( 0.0 );
		yield 'negative' => array( -1.0 );
		yield 'rounds to zero' => array( 0.001 );
	}

	#[DataProvider( 'bad_amounts' )]
	public function testANonPositiveAmountIsRefused( float $amount ): void {
		$result = $this->refunds()->refund( $this->paid_order(), $amount, '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testAnOrderWithoutAPaymentIsRefused(): void {
		$result = $this->refunds()->refund( $this->order(), 1.0, '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'routable_refund', $result->get_error_code() );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testNotConnectedIsAnError(): void {
		$result = $this->refunds( $this->options( array( Options::SECRET_KEY => '' ) ) )->refund( $this->paid_order(), 1.0, '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * @return iterable<string, array{int, string, string}>
	 */
	public static function api_errors(): iterable {
		yield 'nothing left' => array( 409, 'payment_already_refunded', 'Nothing is left to refund on this payment.' );
		yield 'too much, what is left unread' => array( 422, 'amount_too_large', 'This amount is more than is left to refund.' );
		yield 'not refundable' => array( 409, 'payment_unexpected_state', 'This payment cannot be refunded yet.' );
		yield 'other' => array( 422, 'invalid_metadata', 'The refund could not be sent to Routable. Please try again.' );
		yield 'auth' => array( 401, 'invalid_api_key', 'The refund could not be sent to Routable. Please try again.' );
	}

	#[DataProvider( 'api_errors' )]
	public function testApiErrorsAreShortMessages( int $status, string $code, string $message ): void {
		$this->api->error( 'POST /refunds', $status, 401 === $status ? 'authentication_error' : 'invalid_request_error', $code );
		$order = $this->paid_order();

		$result = $this->refunds()->refund( $order, 12.5, '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $message, $result->get_error_message() );
		$this->assertStringContainsString( $code, $this->log_text() );
		$this->assertStringNotContainsString( 'Raw API message', $result->get_error_message() );
		$this->assertSame( '', self::find( $order, 99 )->get_meta( OrderMeta::REFUND_ID ) );
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, list<array<string, mixed>>, string}>
	 */
	public static function too_much(): iterable {
		$paid = array(
			'status'          => 'partially_refunded',
			'amount_captured' => 4999,
			'amount_refunded' => 1000,
		);
		yield 'less what is refunded and pending' => array(
			$paid,
			array(
				self::refund_json(
					array(
						'id'     => 're_2',
						'amount' => 2000,
					)
				),
				self::refund_json(
					array(
						'id'     => 're_3',
						'amount' => 1000,
						'status' => 'succeeded',
					)
				),
				self::refund_json(
					array(
						'id'     => 're_4',
						'amount' => 500,
						'status' => 'failed',
					)
				),
			),
			'No more than 19.99 EUR can be refunded on this payment.',
		);
		yield 'nothing pending' => array(
			array(
				'status'          => 'succeeded',
				'amount_captured' => 4999,
			),
			array(),
			'No more than 49.99 EUR can be refunded on this payment.',
		);
		yield 'all of it pending' => array( $paid, array( self::refund_json( array( 'amount' => 3999 ) ) ), 'Nothing is left to refund on this payment.' );
	}

	/**
	 * Too much: what's left is the payment's captured amount, less refunded and pending refunds.
	 *
	 * @param array<string, mixed>       $payment The payment's fields.
	 * @param list<array<string, mixed>> $refunds Its refunds.
	 * @param string                     $message What the merchant sees.
	 */
	#[DataProvider( 'too_much' )]
	public function testTooMuchSaysWhatIsLeft( array $payment, array $refunds, string $message ): void {
		$this->api->error( 'POST /refunds', 422, 'invalid_request_error', 'amount_too_large', 'amount' );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( $payment ) );
		$this->api->json(
			'GET /refunds',
			array(
				'object'   => 'list',
				'data'     => $refunds,
				'has_more' => false,
			)
		);

		$result = $this->refunds()->refund( $this->paid_order(), 60.0, '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $message, $result->get_error_message() );
		$this->assertStringContainsString( 'payment_id=pay_1', (string) end( $this->api->requests )->url );
	}

	public function testTooMuchWithItsRefundsUnreadSaysNoAmount(): void {
		$this->api->error( 'POST /refunds', 422, 'invalid_request_error', 'amount_too_large', 'amount' );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'amount_captured' => 4999 ) ) );
		$this->api->unreachable( 'GET /refunds' );

		$result = $this->refunds()->refund( $this->paid_order(), 60.0, '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'This amount is more than is left to refund.', $result->get_error_message() );
	}

	public function testApplyNotesTheResultOnce(): void {
		$order     = $this->paid_order();
		$wc_refund = self::find( $order, 99 );
		$wc_refund->update_meta_data( OrderMeta::REFUND_ID, 're_1' );
		$wc_refund->update_meta_data( OrderMeta::REFUND_STATUS, 'pending' );
		$notes = count( $order->get_added_notes() );

		$this->refunds()->apply( $order, self::refund( array( 'status' => 'succeeded' ) ) );
		$this->refunds()->apply( $order, self::refund( array( 'status' => 'succeeded' ) ) );

		$this->assertSame( 'succeeded', $wc_refund->get_meta( OrderMeta::REFUND_STATUS ) );
		$this->assertCount( $notes + 1, $order->get_added_notes() );
		$this->assertStringContainsString( 're_1', self::last_note( $order ) );
	}

	public function testTheKeyUsesTheInjectedSettingsInstallId(): void {
		Functions\when( 'get_option' )->justReturn( array() );
		$this->api->json( 'POST /refunds', self::refund_json(), 202 );

		$this->refunds( $this->options( array( Options::INSTALL_ID => 'ffffffffffff' ) ) )->refund( $this->paid_order(), 12.5, '' );

		$this->assertSame( 'woo-ffffffffffff-42-refund-99', $this->last_header( 'idempotency-key' ) );
	}

	/**
	 * A refund made here, its webhook in before its ID was saved.
	 *
	 * @param string $woo_refund_id The WooCommerce refund named in its metadata.
	 */
	private static function early_refund( string $woo_refund_id ): \Routable\Woo\Vendor\Routable\Resource\Refund {
		return self::refund(
			array(
				'status'   => 'succeeded',
				'metadata' => array(
					'woo_order_id'  => '42',
					'woo_refund_id' => $woo_refund_id,
				),
			)
		);
	}

	public function testAWebhookBeforeTheIdIsSavedFindsTheRefundByItsMetadata(): void {
		$order = $this->paid_order();

		$this->refunds()->apply( $order, self::early_refund( '99' ) );

		$wc_refund = self::find( $order, 99 );
		$this->assertSame( 're_1', $wc_refund->get_meta( OrderMeta::REFUND_ID ) );
		$this->assertSame( 'succeeded', $wc_refund->get_meta( OrderMeta::REFUND_STATUS ) );
		$this->assertStringContainsString( 'succeeded', self::last_note( $order ) );
		$this->assertStringNotContainsString( 'outside WooCommerce', self::last_note( $order ) );
	}

	public function testMetadataNamingAnotherOrdersRefundIsMadeElsewhere(): void {
		$order = $this->paid_order();

		$this->refunds()->apply( $order, self::early_refund( '98' ) );

		$this->assertSame( '', self::find( $order, 99 )->get_meta( OrderMeta::REFUND_ID ) );
		$this->assertStringContainsString( 'outside WooCommerce', self::last_note( $order ) );
	}

	public function testMetadataNamingARefundWithAnotherIdIsMadeElsewhere(): void {
		$order = $this->paid_order();
		self::find( $order, 99 )->update_meta_data( OrderMeta::REFUND_ID, 're_8' );

		$this->refunds()->apply( $order, self::early_refund( '99' ) );

		$this->assertSame( 're_8', self::find( $order, 99 )->get_meta( OrderMeta::REFUND_ID ) );
		$this->assertStringContainsString( 'outside WooCommerce', self::last_note( $order ) );
	}

	public function testMetadataOfAnotherOrderIsNotTrusted(): void {
		$order  = $this->paid_order();
		$refund = self::refund(
			array(
				'status'   => 'succeeded',
				'metadata' => array(
					'woo_order_id'  => '7',
					'woo_refund_id' => '99',
				),
			)
		);

		$this->refunds()->apply( $order, $refund );

		$this->assertSame( '', self::find( $order, 99 )->get_meta( OrderMeta::REFUND_ID ) );
	}

	public function testApplyOfAFailureSaysSo(): void {
		$order     = $this->paid_order();
		$wc_refund = self::find( $order, 99 );
		$wc_refund->update_meta_data( OrderMeta::REFUND_ID, 're_1' );

		$failed = array(
			'status'       => 'failed',
			'failure_code' => 'declined',
		);
		$this->refunds()->apply( $order, self::refund( $failed ) );

		$this->assertSame( 'failed', $wc_refund->get_meta( OrderMeta::REFUND_STATUS ) );
		$note = self::last_note( $order );
		$this->assertStringContainsString( 'failed', $note );
		$this->assertStringContainsString( 'declined', $note );
	}

	public function testApplyOfARefundMadeElsewhereIsNoted(): void {
		$order = $this->paid_order();
		$notes = count( $order->get_added_notes() );

		$elsewhere = array(
			'id'       => 're_9',
			'status'   => 'succeeded',
			'source'   => 'acquirer',
			'metadata' => array(),
		);
		$this->refunds()->apply( $order, self::refund( $elsewhere ) );

		$this->assertCount( $notes + 1, $order->get_added_notes() );
		$this->assertStringContainsString( 're_9', self::last_note( $order ) );
	}

	public function testApplyOfAPendingRefundMadeElsewhereWaits(): void {
		$order = $this->paid_order();
		$notes = count( $order->get_added_notes() );

		$elsewhere = array(
			'id'     => 're_9',
			'status' => 'pending',
		);
		$this->refunds()->apply( $order, self::refund( $elsewhere ) );

		$this->assertCount( $notes, $order->get_added_notes() );
	}

	public function testSyncRetrievesTheRefund(): void {
		$this->api->json( 'GET /refunds/re_1', self::refund_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->paid_order();
		self::find( $order, 99 )->update_meta_data( OrderMeta::REFUND_ID, 're_1' );

		$this->assertSame( '', $this->refunds()->sync( $order, 're_1' ) );

		$this->assertSame( 'succeeded', self::find( $order, 99 )->get_meta( OrderMeta::REFUND_STATUS ) );
	}

	public function testSyncIgnoresARefundOfAnotherPayment(): void {
		$other = array(
			'payment_id' => 'pay_9',
			'status'     => 'succeeded',
		);
		$this->api->json( 'GET /refunds/re_1', self::refund_json( $other ) );
		$order = $this->paid_order();
		self::find( $order, 99 )->update_meta_data( OrderMeta::REFUND_ID, 're_1' );

		$this->assertSame( 'not_this_order', $this->refunds()->sync( $order, 're_1' ) );

		$this->assertSame( '', self::find( $order, 99 )->get_meta( OrderMeta::REFUND_STATUS ) );
	}

	/**
	 * A paid order of 49.99 EUR, as the database holds it, with no refunds.
	 */
	private function stored_order(): \WC_Order {
		$order = $this->order_with_payment( 'pay_1', 'succeeded' );
		$order->payment_complete( 'pay_1' );
		$order->set_total( '49.99' );

		return $this->store( $order );
	}

	/**
	 * Syncs a refund made outside WooCommerce: no metadata of ours.
	 *
	 * @param \WC_Order            $order    The order.
	 * @param array<string, mixed> $override Fields to change.
	 */
	private function sync_outside( \WC_Order $order, array $override = array() ): string {
		$fields = $override + array(
			'id'       => 're_9',
			'status'   => 'succeeded',
			'metadata' => array(),
		);
		$this->api->json( 'GET /refunds/' . $fields['id'], self::refund_json( $fields ) );

		return $this->refunds()->sync( $order, (string) $fields['id'] );
	}

	/**
	 * Amounts refunded in the dashboard, and the order's status after.
	 *
	 * @return iterable<string, array{list<int>, list<float>, string}>
	 */
	public static function refunds_outside(): iterable {
		yield 'part' => array( array( 1250 ), array( 12.5 ), 'processing' );
		yield 'all at once' => array( array( 4999 ), array( 49.99 ), 'refunded' );
		yield 'all in two parts' => array( array( 1250, 3749 ), array( 12.5, 37.49 ), 'refunded' );
	}

	/**
	 * @param list<int>   $amounts Minor units.
	 * @param list<float> $woo     What WooCommerce records.
	 * @param string      $status  The order's status after.
	 */
	#[DataProvider( 'refunds_outside' )]
	public function testARefundMadeOutsideIsRecordedOnTheOrder( array $amounts, array $woo, string $status ): void {
		$order = $this->stored_order();
		$order->set_status( 'processing' );

		foreach ( $amounts as $i => $amount ) {
			$id = 're_' . ( 90 + $i );
			$this->assertSame(
				'',
				$this->sync_outside(
					$order,
					array(
						'id'     => $id,
						'amount' => $amount,
					)
				)
			);
			$recorded = $order->get_refunds()[ $i ];
			$this->assertEqualsWithDelta( $woo[ $i ], $recorded->get_amount(), 0.001 );
			$this->assertSame( $id, $recorded->get_meta( OrderMeta::REFUND_ID ) );
			$this->assertSame( 'succeeded', $recorded->get_meta( OrderMeta::REFUND_STATUS ) );
			$this->assertSame( 'Routable refund ' . $id, $recorded->get_reason() );
			$this->assertStringContainsString( $id, self::last_note( $order ) );
			$this->assertStringContainsString( 'outside WooCommerce', self::last_note( $order ) );
			$this->assertStringNotContainsString( 'not recorded', self::last_note( $order ) );
		}

		$this->assertSame( $status, $order->get_status() );
		foreach ( $this->created_refunds as $args ) {
			$this->assertFalse( $args['refund_payment'] ); // Going back to Routable would refund the customer twice.
			$this->assertFalse( $args['restock_items'] );
			$this->assertSame( 42, $args['order_id'] );
		}
		foreach ( $this->api->requests as $request ) {
			$this->assertSame( 'GET', $request->method );
		}
	}

	public function testARefundMadeOutsideIsRecordedOnce(): void {
		$order = $this->stored_order();

		$this->sync_outside( $order );
		$notes = count( $order->get_added_notes() );
		$this->sync_outside( $order );

		$this->assertCount( 1, $this->created_refunds );
		$this->assertCount( 1, $order->get_refunds() );
		$this->assertCount( $notes, $order->get_added_notes() );
	}

	// The request died after WooCommerce made the refund, before its ID was saved on it.
	public function testARefundRecordedButNeverMarkedIsNotRecordedAgain(): void {
		$order   = $this->stored_order();
		$earlier = $this->wc_refund( 77, '12.50' );
		$earlier->set_reason( 'Routable refund re_9' );
		$order->add_refund( $earlier );

		$this->sync_outside( $order );

		$this->assertSame( array(), $this->created_refunds );
		$this->assertSame( 're_9', $earlier->get_meta( OrderMeta::REFUND_ID ) );
		$this->assertSame( 'succeeded', $earlier->get_meta( OrderMeta::REFUND_STATUS ) );
	}

	/**
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function refunds_not_recordable(): iterable {
		yield 'more than is left' => array( array( 'amount' => 5000 ) );
		yield 'another currency' => array( array( 'currency' => 'USD' ) );
	}

	/**
	 * @param array<string, mixed> $override Fields of the refund.
	 */
	#[DataProvider( 'refunds_not_recordable' )]
	public function testARefundThatCannotBeRecordedIsNotedAndWarned( array $override ): void {
		$order = $this->stored_order();
		$order->set_status( 'processing' );

		$this->assertSame( '', $this->sync_outside( $order, $override ) );

		$this->assertSame( array(), $order->get_refunds() );
		$this->assertSame( 'processing', $order->get_status() );
		$this->assertStringContainsString( 're_9', self::last_note( $order ) );
		$this->assertStringContainsString( 'not recorded', self::last_note( $order ) );
		$this->assertStringContainsString( 'refund_id=re_9', $this->log_text() );
		$this->assertContains( 'warning', array_column( $this->logged, 0 ) );
	}

	// The status dropdown was set to Refunded first: WooCommerce already recorded the whole order.
	public function testAnOrderAlreadyMarkedRefundedStaysSo(): void {
		$order = $this->stored_order();
		$order->add_refund( $this->wc_refund( 77, '49.99' ) );
		$order->set_status( 'refunded' );

		$this->sync_outside( $order );

		$this->assertCount( 1, $order->get_refunds() );
		$this->assertSame( 'refunded', $order->get_status() );
		$this->assertStringContainsString( 'not recorded', self::last_note( $order ) );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function refund_statuses_not_final(): iterable {
		yield 'pending' => array( 'pending' );
		yield 'failed' => array( 'failed' );
	}

	#[DataProvider( 'refund_statuses_not_final' )]
	public function testOnlyASucceededRefundIsRecorded( string $status ): void {
		$order = $this->stored_order();

		$this->sync_outside( $order, array( 'status' => $status ) );

		$this->assertSame( array(), $this->created_refunds );
	}

	public function testARefundMadeHereIsNotRecordedAgain(): void {
		$order = $this->stored_order();
		$order->add_refund( $this->wc_refund( 99, '12.50' ) );
		$made_here = array(
			'status'   => 'succeeded',
			'metadata' => array(
				'woo_order_id'  => '42',
				'woo_refund_id' => '99',
			),
		);
		$this->api->json( 'GET /refunds/re_1', self::refund_json( $made_here ) );

		$this->refunds()->sync( $order, 're_1' );

		$this->assertSame( array(), $this->created_refunds );
		$this->assertSame( 're_1', self::find( $order, 99 )->get_meta( OrderMeta::REFUND_ID ) );
	}

	public function testABusyOrderIsLeftForARetry(): void {
		$order = $this->stored_order();
		( new OrderLock() )->acquire( 42, 60, OrderLock::STATUS );

		try {
			$this->sync_outside( $order );
			$this->fail( 'No exception.' );
		} catch ( OrderBusyException $e ) {
			$this->assertSame( array(), $this->created_refunds );
		}
		$this->assertFalse( ( new OrderLock() )->acquire( 42, 60, OrderLock::STATUS ) ); // The other request still holds it.
	}

	public function testTheLockIsReleasedAfterRecording(): void {
		$this->sync_outside( $this->stored_order() );

		$this->assertTrue( ( new OrderLock() )->acquire( 42, 60, OrderLock::STATUS ) );
	}

	public function testSyncLetsApiFailuresThrough(): void {
		$this->api->error( 'GET /refunds/re_1', 404, 'invalid_request_error', 'resource_missing' );

		$this->expectException( NotFoundException::class );

		$this->refunds()->sync( $this->paid_order(), 're_1' );
	}

	public function testAnApiErrorOnARefundNamesTheOrderAndPayment(): void {
		$this->api->error( 'POST /refunds', 409, 'conflict_error', 'payment_unexpected_state' );

		$this->refunds()->refund( $this->paid_order(), 12.5, 'Ada Lovelace asked' );

		$this->assertStringContainsString( 'order_id=42 payment_id=pay_1 event=api_error', $this->log_text() );
		$this->assertStringNotContainsString( 'Ada Lovelace', $this->log_text() );
	}

	public function testAnApiErrorOnARefundCheckNamesTheOrderAndRefund(): void {
		$this->api->error( 'GET /refunds/re_1', 404, 'invalid_request_error', 'resource_missing' );

		try {
			$this->refunds()->sync( $this->paid_order(), 're_1' );
			$this->fail( 'No exception.' );
		} catch ( NotFoundException $e ) {
			$this->assertStringContainsString( 'order_id=42 refund_id=re_1 event=api_error', $this->log_text() );
		}
	}

	public function testRefundLinesWithTheSwitchesOnCarryNoFreeText(): void {
		$options = $this->options(
			array(
				Options::LOG_REQUESTS  => 'yes',
				Options::LOG_RESPONSES => 'yes',
			)
		);
		$this->api->json( 'POST /refunds', self::refund_json() );

		$this->refunds( $options )->refund( $this->paid_order(), 12.5, 'Ada Lovelace asked' );

		$this->assertStringContainsString( 'order_id=42 payment_id=pay_1 refund_id=re_1', $this->log_text() );
		$this->assertStringNotContainsString( 'Ada Lovelace', $this->log_text() );
		$this->assertStringNotContainsString( 'woo_reason', $this->log_text() );
	}
}
