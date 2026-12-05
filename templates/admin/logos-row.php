<?php
/**
 * The payment logo picker (a table row): a dropdown of checkboxes by category, showing the ticked logos while closed.
 *
 * @package Routable\Woo
 *
 * @var array{name: string, title: string, categories: list<array{label: string, choices: list<array{id: string, label: string, url: string, checked: bool}>}>} $args
 */

defined( 'ABSPATH' ) || exit;

$routable_choices = array_merge( ...array_column( $args['categories'], 'choices' ) );
$routable_any     = (bool) array_filter( array_column( $routable_choices, 'checked' ) );
?>
<tr valign="top">
	<th scope="row" class="titledesc"><?php echo esc_html( $args['title'] ); ?></th>
	<td class="forminp">
		<details class="routable-logo-picker" data-routable-logos>
			<summary class="routable-logo-picker__toggle" aria-label="<?php echo esc_attr( $args['title'] ); ?>">
				<span class="routable-logo-picker__value">
					<?php foreach ( $routable_choices as $routable_choice ) : ?>
						<?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage -- The plugin's own file. ?>
						<img src="<?php echo esc_url( $routable_choice['url'] ); ?>" alt="<?php echo esc_attr( $routable_choice['label'] ); ?>" width="38" height="24" data-routable-logo="<?php echo esc_attr( $routable_choice['id'] ); ?>"<?php echo $routable_choice['checked'] ? '' : ' hidden'; ?> />
					<?php endforeach; ?>
					<span class="routable-logo-picker__none" data-routable-logos-none<?php echo $routable_any ? ' hidden' : ''; ?>><?php esc_html_e( 'None', 'wp-routable' ); ?></span>
				</span>
			</summary>
			<div class="routable-logo-picker__menu">
				<?php foreach ( $args['categories'] as $routable_category ) : ?>
					<fieldset class="routable-logo-picker__category">
						<legend><?php echo esc_html( $routable_category['label'] ); ?></legend>
						<?php foreach ( $routable_category['choices'] as $routable_choice ) : ?>
							<label class="routable-logo-picker__option">
								<input type="checkbox" name="<?php echo esc_attr( $args['name'] ); ?>[]" value="<?php echo esc_attr( $routable_choice['id'] ); ?>"<?php echo $routable_choice['checked'] ? ' checked' : ''; ?> />
								<?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage -- The plugin's own file. ?>
								<img src="<?php echo esc_url( $routable_choice['url'] ); ?>" alt="" width="38" height="24" />
								<span><?php echo esc_html( $routable_choice['label'] ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
				<?php endforeach; ?>
			</div>
		</details>
	</td>
</tr>
