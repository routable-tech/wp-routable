<?php
/**
 * Tests for the Routable gateway while the shop shows methods at checkout.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Gateway;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Blocks\PaymentMethod;
use Routable\Woo\Frontend\Assets;
use Routable\Woo\Gateway\Gateway;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Unit\Admin\AdminTestCase;

final class MethodsTest extends AdminTestCase {

	/**
	 * Notices added.
	 *
	 * @var list<string>
	 */
	private array $notices = array();

	private bool $admin = false;

	protected function setUp(): void {
		parent::setUp();
		$this->notices = array();
		$this->admin   = false;
		Functions\when( 'get_query_var' )->justReturn( '' );
		Functions\when( 'absint' )->alias( static fn ( $v ): int => abs( (int) $v ) );
		Functions\when( 'get_woocommerce_currency' )->justReturn( 'EUR' );
		Functions\when( 'is_admin' )->alias( fn (): bool => $this->admin );
		Functions\when( 'determine_locale' )->justReturn( 'en_US' );
		Functions\when( 'wpautop' )->returnArg();
		Functions\when( 'wptexturize' )->returnArg();
		Functions\when( 'wp_kses_post' )->returnArg();
		Functions\when( 'checked' )->alias( static fn ( $a, $b ) => print $a === $b ? ' checked="checked"' : '' );
		Functions\when( 'wc_get_template' )->alias(
			static function ( string $name, array $args, string $theme, string $dir ): void {
				extract( $args ); // phpcs:ignore WordPress.PHP.DontExtract
				require $dir . $name;
			}
		);
		Functions\when( 'wc_add_notice' )->alias(
			function ( string $message ): void {
				$this->notices[] = $message;
			}
		);
	}

	/**
	 * A connected shop showing these methods.
	 *
	 * @param list<string>          $ids    The methods.
	 * @param array<string, string> $change What differs.
	 */
	private function showing( array $ids, array $change = array() ): void {
		$this->connect_shop(
			$change + array(
				Options::ENABLED          => 'yes',
				Options::TITLE            => 'Online payments',
				Options::CHECKOUT_METHODS => 'choose',
				Options::METHOD_LIST      => (string) json_encode( array_map( static fn ( string $id ): array => array( 'id' => $id ), $ids ) ),
			)
		);
	}

	/**
	 * The classic checkout's box.
	 */
	private function box(): string {
		return $this->capture( static fn () => ( new Gateway() )->payment_fields() );
	}

	/**
	 * The Checkout block's data.
	 *
	 * @return array<string, mixed>
	 */
	private function block(): array {
		Functions\when( 'is_cart' )->justReturn( false );
		Functions\when( 'is_wc_endpoint_url' )->justReturn( false );
		Functions\when( 'is_checkout' )->justReturn( false );
		Functions\when( 'is_checkout_pay_page' )->justReturn( false );
		$services = new Services();

		return ( new PaymentMethod( $services->options(), new Assets( $services ) ) )->get_payment_method_data();
	}

	/**
	 * The methods picked from, in order.
	 *
	 * @param string $html The box.
	 * @return list<string>
	 */
	private static function radios( string $html ): array {
		preg_match_all( '/name="routable_method" value="([^"]+)"/', $html, $found );

		return $found[1];
	}

	public function testTheBoxListsTheMethodsWithCardLastAndPicked(): void {
		$this->showing( array( 'card', 'paypal', 'klarna', 'kakao_pay' ) );

		$html = $this->box();

		$this->assertSame( array( 'paypal', 'klarna', 'card' ), self::radios( $html ) );
		$this->assertSame( 1, substr_count( $html, 'checked="checked"' ) );
		$this->assertMatchesRegularExpression( '/value="card"[^>]*checked="checked"/', $html );
		$this->assertStringContainsString( 'You&#039;ll be taken to PayPal to pay.', $html );
		$this->assertStringNotContainsString( 'data-routable-card-fields', $html, 'redirect: no card form' );
		$this->assertSame( array( 'paypal', 'klarna', 'card' ), array_column( $this->block()['methods'], 'id' ) );
		$this->assertSame( 'card', $this->block()['preselected'] );
	}

	public function testInlineCardsFormIsInItsBox(): void {
		$this->showing( array( 'paypal', 'card' ), array( Options::INTEGRATION => 'inline' ) );

		$html = $this->box();

		$this->assertSame( array( 'paypal', 'card' ), self::radios( $html ) );
		$this->assertSame( 1, substr_count( $html, 'data-routable-card-fields' ) );
		$this->assertGreaterThan( strpos( $html, 'value="card"' ), strpos( $html, 'data-routable-card-fields' ) );
		$this->assertSame( 'inline', $this->block()['integration'] );
	}

	public function testInlineWithoutCardHasNoCardForm(): void {
		$this->showing( array( 'paypal', 'klarna' ), array( Options::INTEGRATION => 'inline' ) );

		$this->assertStringNotContainsString( 'data-routable-card-fields', $this->box() );
		$this->assertSame( 'redirect', $this->block()['integration'] );
		$this->assertArrayNotHasKey( 'publicKey', $this->block() );
	}

	public function testTheShopsTextIsEscaped(): void {
		$this->showing( array(), array( Options::METHOD_LIST => (string) json_encode( array( array( 'id' => 'paypal', 'label' => '<script>x</script>' ), array( 'id' => 'card' ) ) ) ) ); // phpcs:ignore WordPress.Arrays

		$this->assertStringNotContainsString( '<script>', $this->box() );
	}

	public function testNoMethodsShownHasNoList(): void {
		$this->showing( array( 'paypal', 'card' ), array( Options::CHECKOUT_METHODS => 'one' ) );

		$this->assertSame( array(), self::radios( $this->box() ) );
		$this->assertSame( array(), $this->block()['methods'] );
		$this->assertSame( 'Online payments', ( new Gateway() )->get_title() );
	}

	public function testTheOnlyMethodIsTheWholeOption(): void {
		$this->showing( array( 'paypal' ) );
		$gateway = new Gateway();

		$this->assertSame( 'PayPal', $gateway->get_title() );
		$this->assertStringContainsString( 'logos/paypal.svg', $gateway->get_icon() );
		$this->assertSame( array(), self::radios( $this->box() ) );
		$this->assertStringContainsString( 'You&#039;ll be taken to PayPal to pay.', $this->box() );
		$this->assertSame( 'PayPal', $this->block()['title'] );
		$this->assertSame( array( 'paypal' ), array_column( $this->block()['methods'], 'id' ) );
		$this->admin = true;
		$this->assertSame( 'Online payments', $gateway->get_title(), 'in the admin, the shop\'s' );
	}

	public function testOnlyCardIsAsWithNoMethodsShown(): void {
		$this->showing( array( 'card' ), array( Options::INTEGRATION => 'inline' ) );

		$this->assertSame( 'Online payments', ( new Gateway() )->get_title() );
		$this->assertSame( array(), self::radios( $this->box() ) );
		$this->assertStringContainsString( 'data-routable-card-fields', $this->box() );
		$this->assertSame( array(), $this->block()['methods'] );
	}

	/**
	 * @return iterable<string, array{list<string>, mixed}>
	 */
	public static function notPicked(): iterable {
		yield 'nothing' => array( array( 'paypal', 'card' ), null );
		yield 'not shown' => array( array( 'paypal', 'card' ), 'klarna' );
		yield 'not in this currency' => array( array( 'paypal', 'kakao_pay' ), 'kakao_pay' );
		yield 'unknown' => array( array( 'paypal', 'card' ), 'bitcoin' );
		yield 'a list' => array( array( 'paypal', 'card' ), array( 'paypal' ) );
		yield 'another, with only one' => array( array( 'paypal' ), 'card' );
	}

	/**
	 * @param list<string> $ids    The methods shown.
	 * @param mixed        $posted What was posted.
	 */
	#[DataProvider( 'notPicked' )]
	public function testAMethodMustBePicked( array $ids, mixed $posted ): void {
		$this->showing( $ids );
		$order = new \WC_Order( 77 );
		$order->set_currency( 'EUR' );
		Functions\when( 'wc_get_order' )->justReturn( $order );
		$_POST = null === $posted ? array() : array( 'routable_method' => $posted );

		$this->assertSame( array( 'result' => 'failure' ), ( new Gateway() )->process_payment( 77 ) );
		$this->assertSame( array( 'Please choose how to pay.' ), $this->notices );
		$this->assertSame( '', $order->get_payment_method_title() );
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function picked(): iterable {
		yield 'PayPal' => array( 'paypal', 'PayPal' );
		yield 'card' => array( 'card', 'Card' );
	}

	#[DataProvider( 'picked' )]
	public function testTheOrderSaysTheMethodPicked( string $method, string $title ): void {
		$this->showing( array( 'paypal', 'card' ), array( Options::INTEGRATION => 'inline' ) );
		$order = new \WC_Order( 77 );
		$order->set_currency( 'EUR' );
		Functions\when( 'wc_get_order' )->justReturn( $order );
		$wpdb          = \Mockery::mock()->shouldIgnoreMissing(); // The order's lock is taken: no payment is made here.
		$wpdb->options = 'wp_options';
		$wpdb->shouldReceive( 'query' )->andReturn( 0 );
		$wpdb->shouldReceive( 'get_var' )->andReturn( (string) ( time() + 60 ) );
		$GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$_POST           = array( 'routable_method' => $method );

		( new Gateway() )->process_payment( 77 );

		$this->assertSame( $title, $order->get_payment_method_title() );
		$this->assertSame( array( 'card' === $method ? 'Please enter your card details again.' : 'This order is being paid already.' ), $this->notices );
	}

	public function testThePickerHasARowForEveryMethodShowingThePickedOnes(): void {
		$this->showing( array( 'klarna', 'card' ) );

		$html = ( new Gateway() )->generate_routable_methods_html( Options::METHOD_LIST, array( 'title' => 'Methods to show' ) );

		preg_match_all( '/data-routable-row="([^"]+)"( hidden)?>/', $html, $rows );
		$this->assertCount( 14, $rows[1] );
		$this->assertSame( 'klarna', $rows[1][0], 'the picked ones first' );
		$this->assertSame( 'card', end( $rows[1] ), 'card last' );
		$this->assertSame( array( 'klarna', 'card' ), array_values( array_filter( $rows[1], static fn ( $i ): bool => '' === $rows[2][ $i ], ARRAY_FILTER_USE_KEY ) ) );
		preg_match_all( '/<option value="([^"]+)"[^>]* selected>/', $html, $selected );
		$this->assertSame( array( 'klarna', 'card' ), $selected[1] );
	}
}
