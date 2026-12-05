<?php
/**
 * Wizard step 2: checkout. Inputs carry the gateway's own field names and IDs, so the admin bundle and the saving
 * code are the same as on the settings screen.
 *
 * @package Routable\Woo
 *
 * @var array{integration: array<string, mixed>, selects: array<string, array{name: string, title: string, choices: array<string, string>, value: string}>, colors: array<string, array{name: string, title: string, value: string}>, send_items: array{name: string, title: string, label: string, checked: bool}} $args
 */

defined( 'ABSPATH' ) || exit;

use Routable\Woo\Admin\View;
?>
<h2><?php esc_html_e( 'Checkout', 'wp-routable' ); ?></h2>
<table class="form-table" role="presentation">
	<?php View::render( 'integration-row', $args['integration'] ); ?>
	<?php foreach ( $args['selects'] as $routable_select ) : ?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $routable_select['name'] ); ?>"><?php echo esc_html( $routable_select['title'] ); ?></label></th>
			<td class="forminp">
				<select id="<?php echo esc_attr( $routable_select['name'] ); ?>" name="<?php echo esc_attr( $routable_select['name'] ); ?>">
					<?php foreach ( $routable_select['choices'] as $routable_value => $routable_label ) : ?>
						<option value="<?php echo esc_attr( (string) $routable_value ); ?>"<?php echo (string) $routable_value === $routable_select['value'] ? ' selected' : ''; ?>><?php echo esc_html( $routable_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
	<?php endforeach; ?>
	<?php foreach ( $args['colors'] as $routable_color ) : ?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $routable_color['name'] ); ?>"><?php echo esc_html( $routable_color['title'] ); ?></label></th>
			<td class="forminp">
				<input type="text" id="<?php echo esc_attr( $routable_color['name'] ); ?>" name="<?php echo esc_attr( $routable_color['name'] ); ?>" value="<?php echo esc_attr( $routable_color['value'] ); ?>" placeholder="#rrggbb" maxlength="7" spellcheck="false" data-routable-color />
			</td>
		</tr>
	<?php endforeach; ?>
	<tr valign="top">
		<th scope="row" class="titledesc"><?php echo esc_html( $args['send_items']['title'] ); ?></th>
		<td class="forminp">
			<label>
				<input type="checkbox" id="<?php echo esc_attr( $args['send_items']['name'] ); ?>" name="<?php echo esc_attr( $args['send_items']['name'] ); ?>" value="1"<?php echo $args['send_items']['checked'] ? ' checked' : ''; ?> />
				<?php echo esc_html( $args['send_items']['label'] ); ?>
			</label>
		</td>
	</tr>
</table>
<p class="submit">
	<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue', 'wp-routable' ); ?></button>
</p>
