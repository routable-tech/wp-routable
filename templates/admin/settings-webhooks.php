<?php
/**
 * The settings screen's Webhooks tab. The signing secret is never shown.
 *
 * @package Routable\Woo
 *
 * @var array{url: string, set_up: bool, status: string, failing_since: string, error: string, nonce_action: string, nonce_field: string, action_field: string} $args
 */

defined( 'ABSPATH' ) || exit;

wp_nonce_field( $args['nonce_action'], $args['nonce_field'] );

if ( '' !== $args['error'] ) {
	\Routable\Woo\Admin\View::render(
		'notices',
		array(
			'notices' => array(
				array(
					'type'    => 'warning',
					'message' => $args['error'],
				),
			),
		)
	);
}
?>
<table class="form-table" role="presentation">
	<tr valign="top">
		<th scope="row" class="titledesc"><?php esc_html_e( 'Webhook URL', 'wp-routable' ); ?></th>
		<td class="forminp"><code><?php echo esc_html( $args['url'] ); ?></code></td>
	</tr>
	<?php if ( '' === $args['error'] ) : ?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Status', 'wp-routable' ); ?></th>
			<td class="forminp">
				<?php echo esc_html( $args['status'] ); ?>
				<?php if ( '' !== $args['failing_since'] ) : ?>
					<?php /* translators: %s: date and time, e.g. 2026-11-05 10:00 UTC. */ ?>
					<p class="description"><?php echo esc_html( sprintf( __( 'Failing since %s', 'wp-routable' ), $args['failing_since'] ) ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
	<?php endif; ?>
</table>
<p class="submit">
	<?php if ( $args['set_up'] ) : ?>
		<button type="submit" class="button button-primary" name="<?php echo esc_attr( $args['action_field'] ); ?>" value="webhooks_ensure"><?php esc_html_e( 'Check and repair', 'wp-routable' ); ?></button>
		<button type="submit" class="button" name="<?php echo esc_attr( $args['action_field'] ); ?>" value="webhooks_recreate" data-routable-confirm="confirmRecreate"><?php esc_html_e( 'Recreate', 'wp-routable' ); ?></button>
		<button type="submit" class="button button-link-delete" name="<?php echo esc_attr( $args['action_field'] ); ?>" value="webhooks_delete" data-routable-confirm="confirmDeleteWebhook"><?php esc_html_e( 'Delete', 'wp-routable' ); ?></button>
	<?php else : ?>
		<button type="submit" class="button button-primary" name="<?php echo esc_attr( $args['action_field'] ); ?>" value="webhooks_ensure"><?php esc_html_e( 'Create webhook', 'wp-routable' ); ?></button>
	<?php endif; ?>
</p>
