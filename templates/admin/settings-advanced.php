<?php
/**
 * Links under the Advanced tab's fields.
 *
 * @package Routable\Woo
 *
 * @var array{logs_url: string, wizard_url: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<p>
	<a href="<?php echo esc_url( $args['logs_url'] ); ?>"><?php esc_html_e( 'View logs', 'wp-routable' ); ?></a>
	&middot;
	<a href="<?php echo esc_url( $args['wizard_url'] ); ?>"><?php esc_html_e( 'Run the setup wizard again', 'wp-routable' ); ?></a>
</p>
