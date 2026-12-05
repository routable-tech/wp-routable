<?php
/**
 * The settings screen's Connection tab (inside WooCommerce's settings form).
 *
 * @package Routable\Woo
 *
 * @var array{connected: bool, account_name: string, mode: string, environment: string, endpoint: string, public_key: string, show_public_key: bool, field: string, wizard_url: string, nonce_action: string, nonce_field: string, action_field: string} $args
 */

defined( 'ABSPATH' ) || exit;

use Routable\Woo\Admin\View;

wp_nonce_field( $args['nonce_action'], $args['nonce_field'] );
?>
<table class="form-table" role="presentation">
	<?php if ( $args['connected'] ) : ?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Account', 'wp-routable' ); ?></th>
			<td class="forminp">
				<strong><?php echo esc_html( $args['account_name'] ); ?></strong>
				<span>&middot; <?php echo esc_html( $args['mode'] ); ?> &middot; <?php echo esc_html( $args['environment'] ); ?></span>
			</td>
		</tr>
	<?php endif; ?>
	<?php
	View::render(
		'connection-fields',
		array(
			'endpoint'        => $args['endpoint'],
			'public_key'      => $args['public_key'],
			'show_public_key' => $args['show_public_key'],
			'field'           => $args['field'],
			'connected'       => $args['connected'],
		)
	);
	?>
</table>
<p class="submit">
	<button type="submit" class="button button-primary" name="<?php echo esc_attr( $args['action_field'] ); ?>" value="connect">
		<?php echo $args['connected'] ? esc_html__( 'Save connection', 'wp-routable' ) : esc_html__( 'Connect', 'wp-routable' ); ?>
	</button>
	<?php if ( $args['connected'] ) : ?>
		<button type="submit" class="button" name="<?php echo esc_attr( $args['action_field'] ); ?>" value="refresh"><?php esc_html_e( 'Check again', 'wp-routable' ); ?></button>
		<button type="submit" class="button button-link-delete" name="<?php echo esc_attr( $args['action_field'] ); ?>" value="disconnect" data-routable-confirm="confirmDisconnect"><?php esc_html_e( 'Disconnect', 'wp-routable' ); ?></button>
	<?php else : ?>
		<a class="button" href="<?php echo esc_url( $args['wizard_url'] ); ?>"><?php esc_html_e( 'Use the setup wizard', 'wp-routable' ); ?></a>
	<?php endif; ?>
</p>
