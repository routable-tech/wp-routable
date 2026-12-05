<?php
/**
 * Notices left by the last action.
 *
 * @package Routable\Woo
 *
 * @var array{notices: list<array{type: string, message: string}>} $args
 */

defined( 'ABSPATH' ) || exit;

foreach ( $args['notices'] as $routable_notice ) : ?>
	<div class="notice notice-<?php echo esc_attr( $routable_notice['type'] ); ?> inline" role="<?php echo 'error' === $routable_notice['type'] ? 'alert' : 'status'; ?>">
		<p><?php echo esc_html( $routable_notice['message'] ); ?></p>
	</div>
	<?php
endforeach;
