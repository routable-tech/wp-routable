<?php
/**
 * The admin notice shown until Routable is connected.
 *
 * @package Routable\Woo
 *
 * @var array{url: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="notice notice-info">
	<p>
		<?php esc_html_e( 'Routable is not connected yet.', 'wp-routable' ); ?>
		<a href="<?php echo esc_url( $args['url'] ); ?>"><?php esc_html_e( 'Set up Routable', 'wp-routable' ); ?></a>
	</p>
</div>
