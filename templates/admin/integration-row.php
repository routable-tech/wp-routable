<?php
/**
 * The integration choice (a table row): redirect or card fields. Card fields are disabled with a note unless the
 * account is Pro and a public key is saved.
 *
 * @package Routable\Woo
 *
 * @var array{name: string, title: string, choices: array<string, string>, value: string, inline_disabled: bool, note: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<tr valign="top">
	<th scope="row" class="titledesc"><?php echo esc_html( $args['title'] ); ?></th>
	<td class="forminp">
		<fieldset>
			<legend class="screen-reader-text"><span><?php echo esc_html( $args['title'] ); ?></span></legend>
			<?php foreach ( $args['choices'] as $routable_value => $routable_label ) : ?>
				<?php $routable_disabled = 'inline' === $routable_value && $args['inline_disabled']; ?>
				<label style="display:block;margin-bottom:.5em">
					<input type="radio" name="<?php echo esc_attr( $args['name'] ); ?>" value="<?php echo esc_attr( (string) $routable_value ); ?>" id="<?php echo esc_attr( $args['name'] . '_' . $routable_value ); ?>" data-routable-integration<?php echo $routable_value === $args['value'] ? ' checked' : ''; ?><?php echo $routable_disabled ? ' disabled' : ''; ?> />
					<?php echo esc_html( $routable_label ); ?>
				</label>
			<?php endforeach; ?>
			<?php if ( '' !== $args['note'] ) : ?>
				<p class="description"><?php echo esc_html( $args['note'] ); ?></p>
			<?php endif; ?>
		</fieldset>
	</td>
</tr>
