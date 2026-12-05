<?php
/**
 * The dialog that opens on the Plugins page when deactivating.
 *
 * @package Routable\Woo
 *
 * @var array{plugin: string, post_url: string, action: string, nonce_field: string, keep_field: string, keep: bool} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="routable-deactivate" data-routable-deactivate data-routable-plugin="<?php echo esc_attr( $args['plugin'] ); ?>" aria-labelledby="routable-deactivate-title">
	<form method="post" action="<?php echo esc_url( $args['post_url'] ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $args['action'] ); ?>" />
		<?php wp_nonce_field( $args['action'], $args['nonce_field'] ); ?>
		<h2 id="routable-deactivate-title"><?php esc_html_e( 'Deactivate Routable', 'wp-routable' ); ?></h2>
		<p><?php esc_html_e( 'If you delete this plugin later, its webhook is removed from Routable, and its settings, secret keys and saved customer IDs are permanently deleted. Orders are not affected.', 'wp-routable' ); ?></p>
		<p>
			<label>
				<input type="checkbox" name="<?php echo esc_attr( $args['keep_field'] ); ?>" value="yes"<?php echo $args['keep'] ? ' checked' : ''; ?> />
				<?php esc_html_e( 'Keep this data if the plugin is deleted', 'wp-routable' ); ?>
			</label>
		</p>
		<div class="routable-deactivate__actions">
			<button type="button" class="button" data-routable-deactivate-cancel><?php esc_html_e( 'Cancel', 'wp-routable' ); ?></button>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Deactivate', 'wp-routable' ); ?></button>
		</div>
	</form>
</dialog>
