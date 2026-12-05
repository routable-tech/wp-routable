<?php
/**
 * Wizard step 1: connect.
 *
 * @package Routable\Woo
 *
 * @var array{endpoint: string, public_key: string, show_public_key: bool, field: string, connected: bool} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Connect your Routable account', 'wp-routable' ); ?></h2>
<table class="form-table" role="presentation">
	<?php \Routable\Woo\Admin\View::render( 'connection-fields', $args ); ?>
</table>
<p class="submit">
	<button type="submit" class="button button-primary"><?php echo $args['connected'] ? esc_html__( 'Continue', 'wp-routable' ) : esc_html__( 'Connect', 'wp-routable' ); ?></button>
</p>
