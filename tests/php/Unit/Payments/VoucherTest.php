<?php
/**
 * Tests for a voucher read from a payment and kept on its order.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Payments\Voucher;

final class VoucherTest extends PaymentsTestCase {

	public const GO_LINK = 'https://go.routable.sh/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf';

	/**
	 * The voucher's fields as the API sends them.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 * @return array<string, mixed>
	 */
	public static function voucher_json( array $override = array() ): array {
		return $override + array(
			'payment_method' => 'multibanco',
			'entity'         => '12345',
			'reference'      => '123 456 789',
			'amount'         => 4999,
			'currency'       => 'EUR',
			'expires_at'     => '2026-12-16T10:00:00Z',
			'url'            => self::GO_LINK,
		);
	}

	/**
	 * A payment waiting on a voucher, as the API sends it.
	 *
	 * @param array<string, mixed> $voucher Voucher fields to change.
	 * @param array<string, mixed> $payment Payment fields to change.
	 * @return array<string, mixed>
	 */
	public static function waiting_json( array $voucher = array(), array $payment = array() ): array {
		return self::payment_json(
			$payment + array(
				'status'      => 'requires_action',
				'next_action' => array(
					'type'       => 'voucher',
					'expires_at' => '2026-12-20T10:00:00Z',
					'voucher'    => self::voucher_json( $voucher ),
				),
				'cards'       => array( self::method_card( 'multibanco' ) ),
			)
		);
	}

	/**
	 * A payment's entry for a method the customer picked.
	 *
	 * @param string $source The method.
	 * @param int    $seq    Its place.
	 * @return array<string, mixed>
	 */
	public static function method_card( string $source, int $seq = 1 ): array {
		return array(
			'seq'          => $seq,
			'source'       => $source,
			'outcome'      => 'processing',
			'route_plan'   => array( 'mid_1' ),
			'submitted_at' => '2026-12-09T10:00:00Z',
			'brand'        => 'unknown',
			'bin'          => '',
			'last4'        => '',
			'exp_month'    => 0,
			'exp_year'     => 0,
		);
	}

	public function testItIsReadFromAPaymentWaitingOnOne(): void {
		$voucher = Voucher::of_payment( \Routable\Woo\Vendor\Routable\Resource\Payment::fromArray( self::waiting_json() ) );

		$this->assertNotNull( $voucher );
		$this->assertSame( 'multibanco', $voucher->method );
		$this->assertSame( '12345', $voucher->entity );
		$this->assertSame( '123 456 789', $voucher->reference );
		$this->assertSame( 4999, $voucher->amount );
		$this->assertSame( 'EUR', $voucher->currency );
		$this->assertSame( '2026-12-16T10:00:00+00:00', $voucher->expires_at->format( DATE_ATOM ) );
		$this->assertSame( self::GO_LINK, $voucher->url );
		$this->assertSame( 'Multibanco', $voucher->method_name() );
		$this->assertSame( '49.99 EUR', $voucher->amount_text() );
	}

	/**
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function noVoucher(): iterable {
		yield 'no next action' => array( array( 'status' => 'processing' ) );
		yield '3-D Secure' => array(
			array(
				'next_action' => array(
					'type'       => 'three_d_secure',
					'expires_at' => '2026-12-09T10:10:00Z',
					'url'        => 'https://acs.example/3ds',
				),
			),
		);
		yield 'a method\'s page' => array(
			array(
				'next_action' => array(
					'type'       => 'payment_method',
					'expires_at' => '2026-12-09T10:10:00Z',
					'url'        => 'https://pay.example/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf',
				),
			),
		);
		yield 'a voucher action without its details' => array(
			array(
				'next_action' => array(
					'type'       => 'voucher',
					'expires_at' => '2026-12-20T10:00:00Z',
				),
			),
		);
	}

	/**
	 * @param array<string, mixed> $payment Payment fields.
	 */
	#[DataProvider( 'noVoucher' )]
	public function testAPaymentNotWaitingOnAVoucherHasNone( array $payment ): void {
		$this->assertNull( Voucher::of_payment( self::payment( $payment + array( 'status' => 'requires_action' ) ) ) );
	}

	/**
	 * Fields that make a voucher unusable: nothing is shown or kept rather than something wrong.
	 *
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function badVouchers(): iterable {
		yield 'reference with markup' => array( array( 'reference' => '<b>123</b>' ) );
		yield 'reference with a quote' => array( array( 'reference' => '123"456' ) );
		yield 'reference starting with a space' => array( array( 'reference' => ' 123' ) );
		yield 'reference too long' => array( array( 'reference' => str_repeat( '1', 65 ) ) );
		yield 'reference empty' => array( array( 'reference' => '' ) );
		yield 'entity with letters' => array( array( 'entity' => '12a45' ) );
		yield 'entity too long' => array( array( 'entity' => str_repeat( '1', 17 ) ) );
		yield 'amount zero' => array( array( 'amount' => 0 ) );
		yield 'amount below zero' => array( array( 'amount' => -1 ) );
		yield 'currency lower case' => array( array( 'currency' => 'eur' ) );
		yield 'currency not a code' => array( array( 'currency' => 'EURO' ) );
		yield 'a method this plugin does not know' => array( array( 'payment_method' => 'boleto' ) );
	}

	/**
	 * @param array<string, mixed> $voucher Voucher fields to change.
	 */
	#[DataProvider( 'badVouchers' )]
	public function testAVoucherWithAnUnusableFieldIsNone( array $voucher ): void {
		$this->assertNull( Voucher::of_payment( self::payment( self::waiting_json( $voucher ) ) ) );
	}

	public function testAnEntityIsOptional(): void {
		$voucher = Voucher::of_payment( self::payment( self::waiting_json( array( 'entity' => null ) ) ) );

		$this->assertNotNull( $voucher );
		$this->assertSame( '', $voucher->entity );
	}

	/**
	 * Only our own go link is kept: the gateway's own page never reaches the shopper from here.
	 *
	 * @return iterable<string, array{string|null, string}>
	 */
	public static function links(): iterable {
		yield 'our go link' => array( self::GO_LINK, self::GO_LINK );
		yield 'a Lite domain\'s go link' => array( 'https://pay.shop.example/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf', 'https://pay.shop.example/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf' );
		yield 'none' => array( null, '' );
		yield 'the gateway\'s page' => array( 'https://payments.stripe.com/multibanco/voucher/abc', '' );
		yield 'plain http' => array( 'http://go.routable.sh/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf', '' );
		yield 'a script' => array( 'javascript:alert(1)', '' );
		yield 'a code too short' => array( 'https://go.routable.sh/go/abc', '' );
		yield 'a code with a dot' => array( 'https://go.routable.sh/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6s.f', '' );
		yield 'more path after the code' => array( 'https://go.routable.sh/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf/x', '' );
		yield 'a query' => array( 'https://go.routable.sh/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf?to=x', '' );
		yield 'a fragment' => array( 'https://go.routable.sh/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf#x', '' );
		yield 'a user' => array( 'https://me@go.routable.sh/go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf', '' );
		yield 'no host' => array( 'https:///go/Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf', '' );
	}

	#[DataProvider( 'links' )]
	public function testOnlyAnHttpsGoLinkIsKept( ?string $url, string $want ): void {
		$voucher = Voucher::of_payment( self::payment( self::waiting_json( array( 'url' => $url ) ) ) );

		$this->assertNotNull( $voucher );
		$this->assertSame( $want, $voucher->url );
	}

	public function testItIsKeptOnTheOrderAndReadBack(): void {
		$order   = $this->order();
		$voucher = Voucher::of_payment( self::payment( self::waiting_json() ) );
		$this->assertNotNull( $voucher );

		$voucher->save_on( $order );
		$back = Voucher::of_order( $order );

		$this->assertEquals( $voucher, $back );
		$this->assertJson( (string) $order->get_meta( OrderMeta::VOUCHER ) );
	}

	public function testAnOrderWithoutOneHasNone(): void {
		$this->assertNull( Voucher::of_order( $this->order() ) );
	}

	/**
	 * What's kept is checked again when read: a changed or broken value shows nothing.
	 *
	 * @return iterable<string, array{string}>
	 */
	public static function badMeta(): iterable {
		yield 'not JSON' => array( '{nope' );
		yield 'a list' => array( '[1,2]' );
		yield 'markup in the reference' => array( self::kept_json( array( 'reference' => '<script>' ) ) );
		yield 'the gateway\'s link' => array( self::kept_json( array( 'url' => 'https://payments.stripe.com/x' ) ) );
		yield 'no expiry' => array( self::kept_json( array( 'expires_at' => '' ) ) );
	}

	#[DataProvider( 'badMeta' )]
	public function testABrokenKeptValueIsNone( string $meta ): void {
		$order = $this->order();
		$order->update_meta_data( OrderMeta::VOUCHER, $meta );

		$voucher = Voucher::of_order( $order );

		if ( str_contains( $meta, 'payments.stripe.com' ) ) {
			$this->assertNotNull( $voucher, 'the details still show' );
			$this->assertSame( '', $voucher->url, 'without the link' );

			return;
		}
		$this->assertNull( $voucher );
	}

	/**
	 * @return iterable<string, array{int, string, string}>
	 */
	public static function amounts(): iterable {
		yield 'euros' => array( 4999, 'EUR', '49.99 EUR' );
		yield 'won have no decimals' => array( 50000, 'KRW', '50000 KRW' );
		yield 'one cent' => array( 1, 'EUR', '0.01 EUR' );
	}

	#[DataProvider( 'amounts' )]
	public function testItsAmountReads( int $amount, string $currency, string $want ): void {
		$voucher = Voucher::of_payment(
			self::payment(
				self::waiting_json(
					array(
						'amount'   => $amount,
						'currency' => $currency,
					)
				)
			)
		);

		$this->assertSame( $want, $voucher?->amount_text() );
	}

	public function testItIsOverWhenItsTimeHasPassed(): void {
		$voucher = Voucher::of_payment( self::payment( self::waiting_json() ) );
		$this->assertNotNull( $voucher );

		$this->assertFalse( $voucher->expired( new \DateTimeImmutable( '2026-12-16T09:59:59Z' ) ) );
		$this->assertTrue( $voucher->expired( new \DateTimeImmutable( '2026-12-16T10:00:00Z' ) ) );
	}

	/**
	 * A kept voucher's JSON with some fields changed.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 */
	private static function kept_json( array $override ): string {
		return (string) json_encode(
			$override + array(
				'method'     => 'multibanco',
				'entity'     => '12345',
				'reference'  => '123 456 789',
				'amount'     => 4999,
				'currency'   => 'EUR',
				'expires_at' => '2026-12-16T10:00:00+00:00',
				'url'        => self::GO_LINK,
			)
		);
	}
}
