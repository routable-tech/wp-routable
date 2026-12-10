<?php
/**
 * The classic checkout's payment methods to pick from. Card's card fields (inline) are in its box.
 *
 * Theme overrides go in yourtheme/wp-routable/checkout/methods.php.
 *
 * @package Routable\Woo
 *
 * @var string $description The gateway's description, already escaped.
 * @var list<array{id: string, label: string, icon: string, description: string}> $methods The methods, in order.
 * @var string $picked The one picked already.
 * @var string $field The radios' name.
 * @var string $card_fields Card's fields as HTML (checkout/card-fields.php); '' by redirect.
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( '' !== $description ) : ?>
	<?php echo $description; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller (wp_kses_post). ?>
<?php endif; ?>
<fieldset class="routable-methods">
	<legend class="routable-methods__legend"><?php esc_html_e( 'How to pay', 'wp-routable' ); ?></legend>
	<?php foreach ( $methods as $routable_method ) : ?>
		<?php
		$routable_id  = 'routable-method-' . $routable_method['id'];
		$routable_box = 'card' === $routable_method['id'] && '' !== $card_fields ? $card_fields : '<p>' . esc_html( $routable_method['description'] ) . '</p>';
		?>
		<div class="routable-method">
				<input type="radio" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $routable_method['id'] ); ?>" id="<?php echo esc_attr( $routable_id ); ?>" data-routable-method<?php checked( $picked, $routable_method['id'] ); ?> />
				<label for="<?php echo esc_attr( $routable_id ); ?>">
					<span><?php echo esc_html( $routable_method['label'] ); ?></span>
					<?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage -- The plugin's own file, or the shop's. ?>
					<img class="routable-method__icon" src="<?php echo esc_url( $routable_method['icon'] ); ?>" alt="" height="24" />
				</label>
			<div class="routable-method__box"><?php echo $routable_box; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above, or a template's. ?></div>
		</div>
	<?php endforeach; ?>
</fieldset>
