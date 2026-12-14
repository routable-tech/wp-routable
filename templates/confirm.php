<?php
/**
 * The "Confirming your order" page's content (inside the theme's header and footer).
 *
 * Owner: builder 2 (markup), builder 3 (assets/src/confirm drives it). The data attributes are the contract with
 * the confirm bundle; theme overrides go in yourtheme/wp-routable/confirm.php.
 *
 * @package Routable\Woo
 *
 * @var string $order_url The order's page, linked once confirming takes longer than two minutes.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="routable-confirm" data-routable-confirm>
	<h1 class="routable-confirm__heading"><?php esc_html_e( 'Confirming your order', 'wp-routable' ); ?></h1>
	<span class="routable-confirm__spinner" aria-hidden="true"></span>
	<p class="routable-confirm__message" role="status" aria-live="polite" data-routable-confirm-message>
		<?php esc_html_e( 'This takes a few seconds. Please keep this page open.', 'wp-routable' ); ?>
	</p>
	<p class="routable-confirm__link" data-routable-confirm-link hidden>
		<a href="<?php echo esc_url( $order_url ); ?>"><?php esc_html_e( 'View your order', 'wp-routable' ); ?></a>
	</p>
</div>
