<?php
/**
 * Wizard step 3: webhooks.
 *
 * @package Routable\Woo
 *
 * @var array{url: string, set_up: bool, skip_url: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Webhooks', 'wp-routable' ); ?></h2>
<table class="form-table" role="presentation">
	<tr valign="top">
		<th scope="row" class="titledesc"><?php esc_html_e( 'Webhook URL', 'wp-routable' ); ?></th>
		<td class="forminp"><code><?php echo esc_html( $args['url'] ); ?></code></td>
	</tr>
	<?php if ( $args['set_up'] ) : ?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Status', 'wp-routable' ); ?></th>
			<td class="forminp"><?php esc_html_e( 'Set up', 'wp-routable' ); ?></td>
		</tr>
	<?php endif; ?>
</table>
<p class="submit">
	<button type="submit" class="button button-primary">
		<?php echo $args['set_up'] ? esc_html__( 'Check and continue', 'wp-routable' ) : esc_html__( 'Set up webhooks', 'wp-routable' ); ?>
	</button>
	<a class="button button-link" href="<?php echo esc_url( $args['skip_url'] ); ?>"><?php esc_html_e( 'Skip for now', 'wp-routable' ); ?></a>
</p>
