<?php
/**
 * Tests for orders paid later: kept from WooCommerce's unpaid order clean-up, no on-hold email, the voucher shown.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Payments\PayLaterOrders;
use Routable\Woo\Payments\Voucher;

final class PayLaterOrdersTest extends PaymentsTestCase {

	/** Now, in these tests. */
	private const NOW = '2026-12-12T10:00:00Z';

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_option' )->alias(
			static fn ( string $name, $fallback = false ) => array(
				'date_format' => 'j F Y',
				'time_format' => 'H:i',
			)[ $name ] ?? $fallback
		);
		Functions\when( 'wp_date' )->alias( static fn ( string $format, int $ts ): string => gmdate( $format, $ts ) );
	}

	private static function orders(): PayLaterOrders {
		return new PayLaterOrders( static fn (): \DateTimeImmutable => new \DateTimeImmutable( self::NOW ) );
	}

	/**
	 * An order made some days before now.
	 *
	 * @param string $gateway  Its gateway.
	 * @param float  $days_ago When it was made.
	 * @param string $status   Its status.
	 */
	private function made( string $gateway, float $days_ago, string $status = 'pending' ): \WC_Order {
		$order = $this->order_with_payment( 'pay_1', 'requires_action' );
		$order->set_payment_method( $gateway );
		$order->set_status( $status );
		$order->set_date_created( ( new \DateTimeImmutable( self::NOW ) )->modify( '-' . (int) round( $days_ago * 86400 ) . ' seconds' ) );

		return $order;
	}

	/**
	 * An order waiting on a voucher.
	 *
	 * @param array<string, mixed> $voucher Voucher fields to change.
	 * @param string               $status  Its status.
	 */
	private function with_voucher( array $voucher = array(), string $status = 'on-hold' ): \WC_Order {
		$order = $this->made( 'routable_multibanco', 1, $status );
		Voucher::of_payment( self::payment( VoucherTest::waiting_json( $voucher ) ) )?->save_on( $order );

		return $order;
	}

	public function testItsHooks(): void {
		$orders = self::orders();

		$orders->register();

		$this->assertSame( 10, has_filter( 'woocommerce_cancel_unpaid_order', array( $orders, 'keep_unpaid' ) ) );
		$this->assertSame( 10, has_filter( 'woocommerce_email_enabled_customer_on_hold_order', array( $orders, 'on_hold_email' ) ) );
		$this->assertSame( 10, has_action( 'woocommerce_order_details_before_order_table', array( $orders, 'customer_voucher' ) ) );
		$this->assertSame( 10, has_action( 'woocommerce_admin_order_data_after_order_details', array( $orders, 'admin_voucher' ) ) );
	}

	// WooCommerce cancels unpaid orders after its "Hold stock" minutes (60 by default): not one paid later, in time.

	/**
	 * @return iterable<string, array{string, float, bool}>
	 */
	public static function cleanUp(): iterable {
		yield 'Multibanco, an hour old' => array( 'routable_multibanco', 1 / 24, false );
		yield 'Multibanco, ten days old' => array( 'routable_multibanco', 10, false );
		yield 'Multibanco, just under eleven days' => array( 'routable_multibanco', 10.99, false );
		yield 'Multibanco, eleven days old' => array( 'routable_multibanco', 11, true );
		yield 'Multibanco, a month old' => array( 'routable_multibanco', 30, true );
		yield 'iDEAL, an hour old' => array( 'routable_ideal', 1 / 24, true );
		yield 'Kakao Pay, an hour old' => array( 'routable_kakao_pay', 1 / 24, true );
		yield 'card, an hour old' => array( 'routable', 1 / 24, true );
		yield 'another plugin\'s Multibanco' => array( 'eupago_multibanco', 1 / 24, true );
		yield 'bank transfer' => array( 'bacs', 1 / 24, true );
	}

	#[DataProvider( 'cleanUp' )]
	public function testAnOrderPaidLaterIsKeptUntilItsTimeIsUp( string $gateway, float $days_ago, bool $cancelled ): void {
		$this->assertSame( $cancelled, self::orders()->keep_unpaid( true, $this->made( $gateway, $days_ago ) ) );
	}

	public function testOneOptionsOrderBeingPaidWithMultibancoIsKept(): void {
		$order = $this->made( 'routable', 2 );
		$order->update_meta_data( OrderMeta::PAYING_WITH, 'multibanco' );

		$this->assertFalse( self::orders()->keep_unpaid( true, $order ) );
	}

	public function testAnOrderWithAVoucherIsKept(): void {
		$order = $this->with_voucher( array(), 'pending' );
		$order->set_payment_method( 'routable' );

		$this->assertFalse( self::orders()->keep_unpaid( true, $order ) );
	}

	public function testWhatWooCommerceWouldNotCancelStaysSo(): void {
		$this->assertFalse( self::orders()->keep_unpaid( false, $this->made( 'routable', 30 ) ) );
	}

	public function testAnOrderWithoutADateIsLeftToWooCommerce(): void {
		$order = $this->made( 'routable_multibanco', 1 );
		$order->set_date_created( null );

		$this->assertTrue( self::orders()->keep_unpaid( true, $order ) );
	}

	public function testSomethingThatIsntAnOrderIsLeftAlone(): void {
		$this->assertTrue( self::orders()->keep_unpaid( true, null ) );
		$this->assertTrue( self::orders()->keep_unpaid( true, 'order' ) );
	}

	// No email for a voucher: WooCommerce's on-hold email isn't sent for one.

	/**
	 * @return iterable<string, array{callable(self): mixed, bool}>
	 */
	public static function emails(): iterable {
		yield 'a voucher order put on hold' => array( static fn ( self $t ) => $t->with_voucher(), false );
		yield 'a Routable order put on hold by hand' => array( static fn ( self $t ) => $t->made( 'routable_multibanco', 1, 'on-hold' ), true );
		yield 'another gateway\'s order' => array(
			static function ( self $t ) {
				$order = $t->with_voucher();
				$order->set_payment_method( 'bacs' );

				return $order;
			},
			true,
		);
		yield 'no order (the email settings screen)' => array( static fn () => null, true );
	}

	/**
	 * @param callable(self): mixed $about What the email is about.
	 * @param bool                  $sent  Whether it's sent.
	 */
	#[DataProvider( 'emails' )]
	public function testTheOnHoldEmail( callable $about, bool $sent ): void {
		$this->assertSame( $sent, self::orders()->on_hold_email( true, $about( $this ) ) );
	}

	public function testAnOnHoldEmailTheShopTurnedOffStaysOff(): void {
		$this->assertFalse( self::orders()->on_hold_email( false, $this->made( 'routable', 1, 'on-hold' ) ) );
	}

	// The voucher on the customer's order page (and the thank-you page).

	/**
	 * What a hook prints.
	 *
	 * @param callable $hook The hook.
	 */
	private static function printed( callable $hook ): string {
		ob_start();
		$hook();

		return (string) ob_get_clean();
	}

	public function testTheCustomerSeesTheVoucherWhileTheOrderWaits(): void {
		$html = self::printed( fn () => self::orders()->customer_voucher( $this->with_voucher() ) );

		$this->assertStringContainsString( 'Pay with Multibanco', $html );
		$this->assertStringContainsString( '12345', $html );
		$this->assertStringContainsString( '123 456 789', $html );
		$this->assertStringContainsString( '49.99 EUR', $html );
		$this->assertStringContainsString( '16 December 2026 10:00', $html );
		$this->assertStringContainsString( 'href="' . VoucherTest::GO_LINK . '"', $html );
		$this->assertStringContainsString( 'rel="noopener noreferrer"', $html );
		$this->assertStringContainsString( 'View voucher', $html );
	}

	public function testWithoutAnEntityItsRowIsLeftOut(): void {
		$html = self::printed( fn () => self::orders()->customer_voucher( $this->with_voucher( array( 'entity' => null ) ) ) );

		$this->assertStringNotContainsString( 'Entity', $html );
		$this->assertStringContainsString( '123 456 789', $html );
	}

	public function testWithoutAGoLinkThereIsNoButton(): void {
		$html = self::printed( fn () => self::orders()->customer_voucher( $this->with_voucher( array( 'url' => 'https://payments.stripe.com/x' ) ) ) );

		$this->assertStringContainsString( '123 456 789', $html );
		$this->assertStringNotContainsString( 'href', $html );
		$this->assertStringNotContainsString( 'stripe', $html );
	}

	/**
	 * @return iterable<string, array{callable(self): \WC_Order}>
	 */
	public static function noCustomerVoucher(): iterable {
		yield 'paid' => array( static fn ( self $t ) => $t->with_voucher( array(), 'processing' ) );
		yield 'failed' => array( static fn ( self $t ) => $t->with_voucher( array(), 'failed' ) );
		yield 'cancelled' => array( static fn ( self $t ) => $t->with_voucher( array(), 'cancelled' ) );
		yield 'its time is up' => array( static fn ( self $t ) => $t->with_voucher( array( 'expires_at' => '2026-12-12T09:59:59Z' ) ) );
		yield 'no voucher' => array( static fn ( self $t ) => $t->made( 'routable_multibanco', 1, 'on-hold' ) );
		yield 'another gateway\'s order' => array(
			static function ( self $t ) {
				$order = $t->with_voucher();
				$order->set_payment_method( 'bacs' );

				return $order;
			},
		);
	}

	/**
	 * @param callable(self): \WC_Order $order The order.
	 */
	#[DataProvider( 'noCustomerVoucher' )]
	public function testTheCustomerSeesNoVoucher( callable $order ): void {
		$this->assertSame( '', self::printed( fn () => self::orders()->customer_voucher( $order( $this ) ) ) );
	}

	public function testAPendingOrderWithAVoucherShowsIt(): void {
		$this->assertStringContainsString( '123 456 789', self::printed( fn () => self::orders()->customer_voucher( $this->with_voucher( array(), 'pending' ) ) ) );
	}

	public function testSomethingThatIsntAnOrderShowsNothing(): void {
		$this->assertSame( '', self::printed( static fn () => self::orders()->customer_voucher( null ) ) );
	}

	public function testACryptoOrderIsKeptForADay(): void {
		$this->assertFalse( self::orders()->keep_unpaid( true, $this->made( 'routable_crypto', 0.9 ) ), 'its coins may still be confirming' );
		$this->assertTrue( self::orders()->keep_unpaid( true, $this->made( 'routable_crypto', 1 ) ) );

		$one = $this->made( 'routable', 0.9 );
		$one->update_meta_data( OrderMeta::PAYING_WITH, 'crypto' );
		$this->assertFalse( self::orders()->keep_unpaid( true, $one ), 'picked on the payment page' );
	}

	// The voucher on the order's admin page.

	public function testTheMerchantSeesTheVoucherWithoutItsLink(): void {
		$html = self::printed( fn () => self::orders()->admin_voucher( $this->with_voucher() ) );

		$this->assertStringContainsString( 'Multibanco voucher', $html );
		$this->assertStringContainsString( '12345', $html );
		$this->assertStringContainsString( '123 456 789', $html );
		$this->assertStringContainsString( '49.99 EUR', $html );
		$this->assertStringContainsString( '16 December 2026 10:00', $html );
		// Opening it would count as the customer's open on the payment's timeline.
		$this->assertStringNotContainsString( 'href', $html );
		$this->assertStringNotContainsString( '/go/', $html );
	}

	public function testTheMerchantStillSeesAVoucherPastItsTimeWhileTheOrderWaits(): void {
		// A payment made at the last moment can still arrive.
		$html = self::printed( fn () => self::orders()->admin_voucher( $this->with_voucher( array( 'expires_at' => '2026-12-10T10:00:00Z' ) ) ) );

		$this->assertStringContainsString( '123 456 789', $html );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function settled(): iterable {
		yield 'paid' => array( 'processing' );
		yield 'failed' => array( 'failed' );
		yield 'cancelled' => array( 'cancelled' );
	}

	#[DataProvider( 'settled' )]
	public function testTheMerchantSeesNoVoucherOnceTheOrderIsSettled( string $status ): void {
		$this->assertSame( '', self::printed( fn () => self::orders()->admin_voucher( $this->with_voucher( array(), $status ) ) ) );
	}

	public function testWhatIsShownIsEscaped(): void {
		$order = $this->with_voucher();
		// A kept value changed by hand to markup is refused whole, so nothing is printed.
		$order->update_meta_data( OrderMeta::VOUCHER, (string) json_encode( array( 'reference' => '<script>alert(1)</script>' ) + json_decode( (string) $order->get_meta( OrderMeta::VOUCHER ), true ) ) );

		$this->assertSame( '', self::printed( fn () => self::orders()->customer_voucher( $order ) ) );
		$this->assertSame( '', self::printed( fn () => self::orders()->admin_voucher( $order ) ) );
	}
}
