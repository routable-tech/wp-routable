<?php
/**
 * The setup wizard's frame: steps, notices and the current step's form.
 *
 * @package Routable\Woo
 *
 * @var array{steps: array<string, string>, step: string, notices: list<array{type: string, message: string}>, form_url: string, nonce_action: string, nonce_field: string, step_field: string, body: array<string, mixed>} $args
 */

defined( 'ABSPATH' ) || exit;

use Routable\Woo\Admin\View;

$routable_index = (int) array_search( $args['step'], array_keys( $args['steps'] ), true );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Set up Routable', 'wp-routable' ); ?></h1>
	<ol class="subsubsub" style="float:none;margin:1em 0">
		<?php foreach ( array_keys( $args['steps'] ) as $routable_i => $routable_slug ) : ?>
			<li>
				<?php if ( $routable_slug === $args['step'] ) : ?>
					<strong aria-current="step"><?php echo esc_html( $args['steps'][ $routable_slug ] ); ?></strong>
				<?php else : ?>
					<span<?php echo $routable_i < $routable_index ? '' : ' style="opacity:.6"'; ?>><?php echo esc_html( $args['steps'][ $routable_slug ] ); ?></span>
				<?php endif; ?>
				<?php echo $routable_i < count( $args['steps'] ) - 1 ? ' &rsaquo; ' : ''; ?>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php View::render( 'notices', array( 'notices' => $args['notices'] ) ); ?>
	<form method="post" action="<?php echo esc_url( $args['form_url'] ); ?>" novalidate>
		<?php wp_nonce_field( $args['nonce_action'], $args['nonce_field'] ); ?>
		<input type="hidden" name="<?php echo esc_attr( $args['step_field'] ); ?>" value="<?php echo esc_attr( $args['step'] ); ?>" />
		<?php View::render( 'wizard-' . $args['step'], $args['body'] ); ?>
	</form>
</div>
