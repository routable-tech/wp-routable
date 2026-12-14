<?php
/**
 * The "Confirming your order" page.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Frontend;

use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Payments\Outcome;
use Routable\Woo\Payments\StatusSync;
use Routable\Woo\Plugin;
use Routable\Woo\Rest\StatusController;
use Routable\Woo\Services;

/**
 * Owner: builder 2 (PHP, templates/confirm.php); builder 3 (assets/src/confirm: JS and CSS).
 *
 * `return_url` for redirect payments and for inline ones with 3-D Secure:
 * `home_url( '/?routable-return={order_id}&key={order_key}' )`. On template_redirect: a wrong key → 404; an order
 * paid already → its thank-you page; a failed one → checkout with the decline notice; else the page, inside the
 * theme's header and footer (classic and block themes), `noindex`, `no-store`, with the confirm bundle and
 * {@see self::script_data()}.
 *
 * The payment is read server side ({@see StatusSync::refresh_payment()}); no answer from the API shows the page,
 * which keeps polling. A failed payment goes back to checkout while the cart still holds the order, else to the
 * order's pay page; so does one let go because the order's total changed ({@see StatusSync::was_let_go()}), with
 * "Your order total changed. Please pay again.". The Checkout block doesn't print session notices:
 * {@see \Routable\Woo\Blocks\PaymentMethod} takes them out and its script shows them.
 */
final class ReturnPage implements Registrable {

	public const QUERY_VAR = 'routable-return';

	/** Seconds between polls. */
	public const POLL_INTERVAL = 5;

	/** Seconds before "still confirming". */
	public const TIMEOUT = 120;

	/**
	 * Builds it.
	 *
	 * @param Services $services The container.
	 */
	public function __construct( private readonly Services $services ) {}

	/**
	 * Hooks: query_vars, template_redirect.
	 */
	public function register(): void {
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render' ) );
	}

	/**
	 * On query_vars: makes {@see self::QUERY_VAR} public.
	 *
	 * @param array<int, string> $vars The public query vars.
	 * @return array<int, string>
	 */
	public function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * The page's URL for an order (the payment's `return_url`).
	 *
	 * @param \WC_Order $order The order.
	 */
	public function url( \WC_Order $order ): string {
		$query = http_build_query(
			array(
				self::QUERY_VAR => $order->get_id(),
				'key'           => (string) $order->get_order_key(),
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);

		return home_url( '/?' . $query );
	}

	/**
	 * On template_redirect: serves the page when the query var is set.
	 */
	public function maybe_render(): void {
		$id = absint( get_query_var( self::QUERY_VAR ) );
		if ( $id <= 0 ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A link from the payment page; the order key is the check.
		$key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['key'] ) ) : '';
		$order = wc_get_order( $id );
		if ( ! $order instanceof \WC_Order
			|| ! Plugin::is_gateway( $order->get_payment_method() )
			|| '' === $key
			|| ! hash_equals( (string) $order->get_order_key(), $key ) ) {
			self::not_found();

			return;
		}

		nocache_headers();
		$status  = $this->services->status();
		$payment = Outcome::Approved === $status->saved_outcome( $order ) ? null : $status->refresh_payment( $order );
		$outcome = null === $payment ? $status->saved_outcome( $order ) : StatusSync::outcome_on( $order, $payment );

		if ( Outcome::Approved === $outcome ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		if ( null === $payment && StatusSync::was_let_go( $order ) ) {
			wc_add_notice( esc_html( StatusSync::let_go_message() ), 'error' );
			wp_safe_redirect( self::retry_url( $order ) );
			exit;
		}
		if ( Outcome::Failed === $outcome ) {
			$message = null === $payment ? __( 'Your card was declined. Please try another card.', 'wp-routable' ) : StatusSync::message_of( $payment );
			wc_add_notice( esc_html( $message ), 'error' );
			wp_safe_redirect( self::retry_url( $order ) );
			exit;
		}

		$this->render( $order );
		exit;
	}

	/**
	 * `window.routableConfirm` for the confirm bundle.
	 *
	 * @param \WC_Order $order The order.
	 * @return array{statusUrl: string, interval: int, timeout: int, orderUrl: string, i18n: array<string, string>}
	 */
	public function script_data( \WC_Order $order ): array {
		return array(
			'statusUrl' => StatusController::url( $order ),
			'interval'  => self::POLL_INTERVAL * 1000,
			'timeout'   => self::TIMEOUT * 1000,
			'orderUrl'  => self::order_url( $order ),
			'i18n'      => array(
				'confirming'      => __( 'This takes a few seconds. Please keep this page open.', 'wp-routable' ),
				'stillConfirming' => __( 'Still confirming your payment. We will email you when it is done.', 'wp-routable' ),
				'viewOrder'       => __( 'View your order', 'wp-routable' ),
				'error'           => __( 'Could not check your payment. Trying again…', 'wp-routable' ),
			),
		);
	}

	/**
	 * Outputs the page: the theme's header, templates/confirm.php, the theme's footer.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function render( \WC_Order $order ): void {
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter(
			'pre_get_document_title',
			static function (): string {
				return __( 'Confirming your order', 'wp-routable' );
			}
		);
		add_action(
			'wp_enqueue_scripts',
			function () use ( $order ): void {
				$this->enqueue( $order );
			},
			20
		);

		if ( wp_is_block_theme() ) {
			$this->render_block_theme( $order );

			return;
		}
		get_header();
		$this->content( $order );
		get_footer();
	}

	/**
	 * A block theme has no header.php: the page's own document around its header and footer parts.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function render_block_theme( \WC_Order $order ): void {
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
		<?php wp_body_open(); ?>
<div class="wp-site-blocks">
		<?php block_template_part( 'header' ); ?>
<main class="wp-block-group is-layout-constrained">
		<?php $this->content( $order ); ?>
</main>
		<?php block_template_part( 'footer' ); ?>
</div>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
	}

	/**
	 * Outputs templates/confirm.php (overridable in yourtheme/wp-routable/confirm.php).
	 *
	 * @param \WC_Order $order The order.
	 */
	private function content( \WC_Order $order ): void {
		wc_get_template( 'confirm.php', array( 'order_url' => self::order_url( $order ) ), 'wp-routable/', dirname( __DIR__, 2 ) . '/templates/' );
	}

	/**
	 * On wp_enqueue_scripts, after {@see Assets} registered the handles: the confirm bundle and its data.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function enqueue( \WC_Order $order ): void {
		wp_enqueue_script( Assets::CONFIRM );
		wp_enqueue_style( Assets::CONFIRM );
		wp_add_inline_script( Assets::CONFIRM, 'window.routableConfirm = ' . wp_json_encode( $this->script_data( $order ) ) . ';', 'before' );
	}

	/**
	 * Where the customer sees the order: their account's order page when signed up, else the order received page.
	 *
	 * @param \WC_Order $order The order.
	 */
	private static function order_url( \WC_Order $order ): string {
		return $order->get_customer_id() > 0 ? $order->get_view_order_url() : $order->get_checkout_order_received_url();
	}

	/**
	 * Where a failed payment is tried again, and where the hosted page's cancel link goes: checkout while the cart
	 * still holds the order, else its pay page.
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function retry_url( \WC_Order $order ): string {
		$cart = WC()->cart;

		return $cart instanceof \WC_Cart && ! $cart->is_empty() ? wc_get_checkout_url() : $order->get_checkout_payment_url();
	}

	/**
	 * The theme's 404 page.
	 */
	private static function not_found(): void {
		global $wp_query;
		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
	}
}
