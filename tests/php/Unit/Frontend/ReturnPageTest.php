<?php
/**
 * Tests for ReturnPage.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Frontend;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Frontend\Assets;
use Routable\Woo\Frontend\ReturnPage;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Services;
use Routable\Woo\Tests\Unit\Payments\PaymentsTestCase;

final class ReturnPageTest extends PaymentsTestCase {

	private const URL = 'https://shop.example/?routable-return=42&key=wc_order_abc';

	private \WC_Order $order;

	private string $query_var = '42';

	private bool $block_theme = false;

	private bool $cart_empty = false;

	private int $nocache = 0;

	/**
	 * Where the page redirected, if it did.
	 */
	private ?string $redirected = null;

	/**
	 * Notices added: [message, type].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $notices = array();

	/**
	 * Templates rendered: [name, args, theme path, default path].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>, 2: string, 3: string}>
	 */
	private array $templates = array();

	protected function setUp(): void {
		parent::setUp();
		$this->query_var   = '42';
		$this->block_theme = false;
		$this->cart_empty  = false;
		$this->nocache     = 0;
		$this->redirected  = null;
		$this->notices     = array();
		$this->templates   = array();
		$_GET['key']       = 'wc_order_abc';
		$this->order       = $this->order_with_payment();

		Functions\when( 'get_option' )->justReturn( $this->options()->all() );
		Functions\when( 'get_query_var' )->alias(
			function ( string $name ): string {
				return ReturnPage::QUERY_VAR === $name ? $this->query_var : '';
			}
		);
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->alias( static fn ( $value ): string => trim( (string) $value ) );
		Functions\when( 'wc_get_order' )->alias(
			function ( $id ) {
				return 42 === (int) $id ? $this->order : false;
			}
		);
		Functions\when( 'wp_safe_redirect' )->alias(
			function ( string $url ): bool {
				$this->redirected = $url;
				throw new Halt( 'redirect' );
			}
		);
		Functions\when( 'wc_add_notice' )->alias(
			function ( string $message, string $type ): void {
				$this->notices[] = array( $message, $type );
			}
		);
		Functions\when( 'wc_get_checkout_url' )->justReturn( 'https://shop.example/checkout/' );
		Functions\when( 'WC' )->alias(
			function () {
				$cart = \Mockery::mock( 'WC_Cart' );
				$cart->shouldReceive( 'is_empty' )->andReturn( $this->cart_empty );

				return (object) array( 'cart' => $cart );
			}
		);
		Functions\when( 'nocache_headers' )->alias(
			function (): void {
				++$this->nocache;
			}
		);
		Functions\when( 'wp_is_block_theme' )->alias( fn (): bool => $this->block_theme );
		Functions\when( 'wc_get_template' )->alias(
			function ( string $name, array $args = array(), string $theme_path = '', string $default_path = '' ): void {
				$this->templates[] = array( $name, $args, $theme_path, $default_path );
				echo '[confirm]';
			}
		);
		Functions\when( 'get_header' )->alias(
			static function (): void {
				echo '[header]';
			}
		);
		Functions\when( 'get_footer' )->alias(
			static function (): void {
				echo '[footer]';
				throw new Halt( 'footer' );
			}
		);
		Functions\when( 'rest_url' )->alias(
			static function ( string $path ): string {
				return 'https://shop.example/wp-json/' . ltrim( $path, '/' );
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			static function ( array $args, string $url ): string {
				return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
			}
		);
	}

	protected function tearDown(): void {
		unset( $_GET['key'] );
		parent::tearDown();
	}

	private function page(): ReturnPage {
		return new ReturnPage( new Services( $this->api ) );
	}

	/**
	 * Runs maybe_render() to where WordPress would exit; the output.
	 */
	private function run_page(): string {
		ob_start();
		try {
			$this->page()->maybe_render();
		} catch ( Halt $e ) {
			unset( $e );
		} finally {
			$output = (string) ob_get_clean();
		}

		return $output;
	}

	public function testUrlIsTheConfirmingPageOfTheOrder(): void {
		$this->assertSame( self::URL, $this->page()->url( $this->order ) );
	}

	public function testRegisterHooksTheQueryVarAndTheRedirect(): void {
		$page = $this->page();
		$page->register();

		$this->assertNotFalse( has_filter( 'query_vars', array( $page, 'query_vars' ) ) );
		$this->assertNotFalse( has_action( 'template_redirect', array( $page, 'maybe_render' ) ) );
	}

	public function testTheQueryVarIsPublic(): void {
		$this->assertSame( array( 'p', ReturnPage::QUERY_VAR ), $this->page()->query_vars( array( 'p' ) ) );
	}

	/**
	 * Query var values that aren't an order ID.
	 *
	 * @return iterable<string, array{string}>
	 */
	public static function no_order(): iterable {
		yield 'empty' => array( '' );
		yield 'not a number' => array( 'abc' );
		yield 'zero' => array( '0' );
	}

	/**
	 * Without an order ID the request is left to WordPress.
	 *
	 * @param string $value The query var.
	 */
	#[DataProvider( 'no_order' )]
	public function testNothingHappensWithoutAnOrderId( string $value ): void {
		$this->query_var = $value;
		Functions\expect( 'wc_get_order' )->never();

		$this->assertSame( '', $this->run_page() );
		$this->assertNull( $this->redirected );
		$this->assertSame( 0, $this->nocache );
	}

	/**
	 * Requests that must look like no such page.
	 *
	 * @return iterable<string, array{string, string, string}>
	 */
	public static function not_found(): iterable {
		yield 'wrong key' => array( '42', 'wc_order_other', 'routable' );
		yield 'no key' => array( '42', '', 'routable' );
		yield 'unknown order' => array( '43', 'wc_order_abc', 'routable' );
		yield 'another gateway' => array( '42', 'wc_order_abc', 'bacs' );
	}

	/**
	 * A wrong key, an unknown order or another gateway's order is a 404, with no API call.
	 *
	 * @param string $id      The query var.
	 * @param string $key     The key.
	 * @param string $gateway The order's gateway.
	 */
	#[DataProvider( 'not_found' )]
	public function testAMismatchIsNotFound( string $id, string $key, string $gateway ): void {
		$this->query_var = $id;
		$_GET['key']     = $key;
		$this->order->set_payment_method( $gateway );
		$query = \Mockery::mock( 'WP_Query' );
		$query->shouldReceive( 'set_404' )->once();
		$GLOBALS['wp_query'] = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- No WordPress here: the test's query.
		Functions\expect( 'status_header' )->once()->with( 404 );

		$this->assertSame( '', $this->run_page() );

		$this->assertNull( $this->redirected );
		$this->assertSame( array(), $this->api->requests );
		unset( $GLOBALS['wp_query'] );
	}

	public function testAPaidOrderGoesToTheThankYouPageWithoutACall(): void {
		$this->order->payment_complete( 'pay_1' );

		$this->run_page();

		$this->assertSame( $this->order->get_checkout_order_received_url(), $this->redirected );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testAnApprovedPaymentPaysTheOrderAndGoesToTheThankYouPage(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->run_page();

		$this->assertSame( $this->order->get_checkout_order_received_url(), $this->redirected );
		$this->assertSame( 1, $this->order->get_payment_complete_count() );
	}

	public function testAnOrderPaidThroughAMethodsGatewayComesBackTheSameWay(): void {
		$this->order->set_payment_method( 'routable_paypal' );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->run_page();

		$this->assertSame( $this->order->get_checkout_order_received_url(), $this->redirected );
		$this->assertSame( 1, $this->order->get_payment_complete_count() );
	}

	public function testAFailedPaymentGoesBackToCheckoutWithTheDecline(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( self::declined( 'Insufficient funds.' ) ) );

		$this->run_page();

		$this->assertSame( 'https://shop.example/checkout/', $this->redirected );
		$this->assertSame( array( array( 'Insufficient funds.', 'error' ) ), $this->notices );
		$this->assertSame( 'failed', $this->order->get_status() );
	}

	public function testAFailedPaymentWithAnEmptyCartGoesToTheOrderPayPage(): void {
		$this->cart_empty = true;
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'expired' ) ) );

		$this->run_page();

		$this->assertSame( $this->order->get_checkout_payment_url(), $this->redirected );
		$this->assertSame( 'Your payment session expired. Please try again.', $this->notices[0][0] );
	}

	public function testAFailureSeenEarlierWithoutAnAnswerNowStillGoesBack(): void {
		$this->order->update_meta_data( OrderMeta::PAYMENT_STATUS, 'failed' );
		$this->api->unreachable( 'GET /payments/pay_1' );

		$this->run_page();

		$this->assertSame( 'https://shop.example/checkout/', $this->redirected );
		$this->assertSame( 'Your card was declined. Please try another card.', $this->notices[0][0] );
	}

	public function testAPaymentForAnOldTotalIsLetGoAndTheCustomerPaysAgain(): void {
		$this->api->json(
			'GET /payments/pay_1',
			self::payment_json(
				array(
					'status' => 'succeeded',
					'amount' => 3999,
				)
			)
		);

		$this->run_page();

		$this->assertSame( 'https://shop.example/checkout/', $this->redirected );
		$this->assertSame( array( array( 'Your order total changed. Please pay again.', 'error' ) ), $this->notices );
		$this->assertFalse( $this->order->is_paid() );
		$this->assertSame( '', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
	}

	public function testComingBackAfterThePaymentWasLetGoStillSendsTheCustomerToPayAgain(): void {
		$this->cart_empty = true;
		$this->order->delete_meta_data( OrderMeta::PAYMENT_ID );
		$this->order->delete_meta_data( OrderMeta::PAYMENT_STATUS );
		$this->order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );
		$this->order->update_meta_data( OrderMeta::REFUND_NOTED, 'pay_1' );

		$this->run_page();

		$this->assertSame( $this->order->get_checkout_payment_url(), $this->redirected );
		$this->assertSame( array( array( 'Your order total changed. Please pay again.', 'error' ) ), $this->notices );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testAnOrderWithNoPaymentYetStillShowsThePage(): void {
		$this->order->delete_meta_data( OrderMeta::PAYMENT_ID );
		$this->order->delete_meta_data( OrderMeta::PAYMENT_STATUS );

		$this->assertSame( '[header][confirm][footer]', $this->run_page() );
		$this->assertNull( $this->redirected );
	}

	/**
	 * Statuses the page waits on.
	 *
	 * @return iterable<string, array{string}>
	 */
	public static function waiting(): iterable {
		yield 'processing' => array( 'processing' );
		yield 'requires action' => array( 'requires_action' );
		yield 'requires capture' => array( 'requires_capture' );
	}

	/**
	 * Still open: the page inside the theme's header and footer, not indexed, not cached.
	 *
	 * @param string $status The payment's status.
	 */
	#[DataProvider( 'waiting' )]
	public function testAnOpenPaymentShowsTheConfirmingPage( string $status ): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => $status ) ) );
		$output = $this->run_page();

		$this->assertGreaterThan( 0, $this->nocache );
		$this->assertNull( $this->redirected );
		$this->assertSame( '[header][confirm][footer]', $output );
		$this->assertSame( 'confirm.php', $this->templates[0][0] );
		$this->assertSame( 'wp-routable/', $this->templates[0][2] );
		$this->assertSame( dirname( __DIR__, 4 ) . '/templates/', $this->templates[0][3] );
		$this->assertFileExists( $this->templates[0][3] . 'confirm.php' );
		$this->assertArrayHasKey( 'order_url', $this->templates[0][1] );
		$this->assertNotFalse( has_filter( 'wp_robots', 'wp_robots_no_robots' ) );
		$this->assertNotFalse( has_filter( 'pre_get_document_title' ) );
		$this->assertNotFalse( has_action( 'wp_enqueue_scripts' ) );
	}

	public function testAnApiOutageStillShowsThePage(): void {
		$this->api->unreachable( 'GET /payments/pay_1' );

		$this->assertSame( '[header][confirm][footer]', $this->run_page() );
		$this->assertNull( $this->redirected );
	}

	public function testABlockThemeGetsItsHeaderAndFooterParts(): void {
		$this->block_theme = true;
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'processing' ) ) );
		$parts = array();
		Functions\when( 'block_template_part' )->alias(
			static function ( string $part ) use ( &$parts ): void {
				$parts[] = $part;
			}
		);
		Functions\when( 'language_attributes' )->justReturn( null );
		Functions\when( 'bloginfo' )->justReturn( null );
		Functions\when( 'wp_head' )->justReturn( null );
		Functions\when( 'body_class' )->justReturn( null );
		Functions\when( 'wp_body_open' )->justReturn( null );
		Functions\when( 'wp_footer' )->alias(
			static function (): void {
				throw new Halt( 'footer' );
			}
		);
		Functions\expect( 'get_header' )->never();

		$output = $this->run_page();

		$this->assertSame( array( 'header', 'footer' ), $parts );
		$this->assertStringContainsString( '<!DOCTYPE html>', $output );
		$this->assertStringContainsString( '[confirm]', $output );
		$this->assertStringContainsString( 'wp-site-blocks', $output );
	}

	public function testTheConfirmScriptGetsItsDataFirst(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'processing' ) ) );
		$enqueue = null;
		Actions\expectAdded( 'wp_enqueue_scripts' )->once()->whenHappen(
			static function ( callable $callback, int $priority ) use ( &$enqueue ): void {
				$enqueue = $callback;
				self::assertGreaterThan( 10, $priority );
			}
		);
		$this->run_page();
		$this->assertIsCallable( $enqueue );

		Functions\expect( 'wp_enqueue_script' )->once()->with( Assets::CONFIRM );
		Functions\expect( 'wp_enqueue_style' )->once()->with( Assets::CONFIRM );
		Functions\when( 'wp_json_encode' )->alias( static fn ( $data ) => json_encode( $data ) );
		$inline = '';
		Functions\expect( 'wp_add_inline_script' )->once()->andReturnUsing(
			static function ( string $handle, string $script, string $position ) use ( &$inline ): bool {
				self::assertSame( Assets::CONFIRM, $handle );
				self::assertSame( 'before', $position );
				$inline = $script;

				return true;
			}
		);
		$enqueue();

		$this->assertStringStartsWith( 'window.routableConfirm = {', $inline );
		$this->assertStringContainsString( '"interval":5000', $inline );
		$this->assertStringNotContainsString( 'sk_test', $inline );
		$this->assertStringNotContainsString( 'whsec', $inline );
	}

	public function testTheDocumentTitleSaysConfirming(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'processing' ) ) );
		$title = null;
		Filters\expectAdded( 'pre_get_document_title' )->once()->whenHappen(
			static function ( callable $callback ) use ( &$title ): void {
				$title = $callback( '' );
			}
		);

		$this->run_page();

		$this->assertSame( 'Confirming your order', $title );
	}

	public function testScriptDataForAGuest(): void {
		$data = $this->page()->script_data( $this->order );

		$this->assertSame( 'https://shop.example/wp-json/routable/v1/orders/42/status?key=wc_order_abc', $data['statusUrl'] );
		$this->assertSame( 5000, $data['interval'] );
		$this->assertSame( 120000, $data['timeout'] );
		$this->assertSame( $this->order->get_checkout_order_received_url(), $data['orderUrl'] );
		$this->assertSame( array( 'confirming', 'stillConfirming', 'viewOrder', 'error' ), array_keys( $data['i18n'] ) );
		$this->assertStringContainsString( 'email', $data['i18n']['stillConfirming'] );
	}

	public function testTheTemplateHasAHeadingASpinnerAndTheMessageTheChecksRepeat(): void {
		Functions\stubEscapeFunctions();
		Functions\stubTranslationFunctions();
		$order_url = 'https://shop.example/my-account/view-order/42/';

		ob_start();
		include dirname( __DIR__, 4 ) . '/templates/confirm.php';
		$html = (string) ob_get_clean();

		$heading = strpos( $html, '<h1 class="routable-confirm__heading">Confirming your order</h1>' );
		$spinner = strpos( $html, '<span class="routable-confirm__spinner" aria-hidden="true"></span>' );
		$message = strpos( $html, 'data-routable-confirm-message>' );
		$this->assertNotFalse( $heading );
		$this->assertNotFalse( $spinner );
		$this->assertNotFalse( $message );
		$this->assertLessThan( $spinner, $heading, 'the heading first' );
		$this->assertLessThan( $message, $spinner, 'then the spinner' );
		$this->assertGreaterThan( strpos( $html, 'data-routable-confirm>' ), $heading, 'inside the confirming block' );
		$shown = trim( strip_tags( (string) strstr( substr( $html, $message + strlen( 'data-routable-confirm-message>' ) ), '</p>', true ) ) );
		$this->assertSame( 'This takes a few seconds. Please keep this page open.', $shown );
		$this->assertSame( $shown, $this->page()->script_data( $this->order )['i18n']['confirming'], 'the checks say the same' );
		$this->assertMatchesRegularExpression( '#data-routable-confirm-link hidden>\s*<a href="' . preg_quote( $order_url, '#' ) . '">View your order</a>#', $html );
	}

	public function testScriptDataForACustomerLinksTheirAccountsOrder(): void {
		$this->order->set_customer_id( 7 );

		$this->assertSame( $this->order->get_view_order_url(), $this->page()->script_data( $this->order )['orderUrl'] );
	}
}
