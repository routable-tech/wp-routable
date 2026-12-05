<?php
/**
 * Wizard step 4: done.
 *
 * @package Routable\Woo
 *
 * @var array{account_name: string, enabled_name: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Ready', 'wp-routable' ); ?></h2>
<?php /* translators: %s: the Routable account's name. */ ?>
<p><?php echo esc_html( sprintf( __( 'Connected to %s.', 'wp-routable' ), $args['account_name'] ) ); ?></p>
<p>
	<label>
		<input type="checkbox" id="<?php echo esc_attr( $args['enabled_name'] ); ?>" name="<?php echo esc_attr( $args['enabled_name'] ); ?>" value="1" checked />
		<?php esc_html_e( 'Show Routable at checkout', 'wp-routable' ); ?>
	</label>
</p>
<p class="submit">
	<button type="submit" class="button button-primary"><?php esc_html_e( 'Finish', 'wp-routable' ); ?></button>
</p>
