<?php
/**
 * The payment methods picker (a table row): a searchable list, and a row per method with its label and icon.
 *
 * @package Routable\Woo
 *
 * @var array{name: string, title: string, rows: list<array{id: string, name: string, picked: bool, last: bool, label: string, icon: int, icon_url: string, default_icon: string}>} $args
 */

defined( 'ABSPATH' ) || exit;

$routable_name = $args['name'];
?>
<tr valign="top" data-routable-methods-row>
	<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $routable_name ); ?>"><?php echo esc_html( $args['title'] ); ?></label></th>
	<td class="forminp">
		<div class="routable-methods-picker" data-routable-methods>
			<select multiple="multiple" id="<?php echo esc_attr( $routable_name ); ?>" name="<?php echo esc_attr( $routable_name ); ?>[ids][]" class="routable-methods-picker__select" data-placeholder="<?php esc_attr_e( 'Search payment methods', 'wp-routable' ); ?>" data-routable-methods-select>
				<?php foreach ( $args['rows'] as $routable_row ) : ?>
					<option value="<?php echo esc_attr( $routable_row['id'] ); ?>" data-icon="<?php echo esc_url( $routable_row['default_icon'] ); ?>"<?php echo $routable_row['picked'] ? ' selected' : ''; ?>><?php echo esc_html( $routable_row['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<ul class="routable-methods-picker__list" data-routable-methods-list>
				<?php foreach ( $args['rows'] as $routable_row ) : ?>
					<?php
					$routable_id    = $routable_row['id'];
					$routable_label = $routable_name . '-label-' . $routable_id;
					?>
					<li class="routable-methods-picker__row<?php echo $routable_row['last'] ? ' is-last' : ''; ?>" data-routable-row="<?php echo esc_attr( $routable_id ); ?>"<?php echo $routable_row['picked'] ? '' : ' hidden'; ?>>
						<input type="hidden" name="<?php echo esc_attr( $routable_name ); ?>[order][]" value="<?php echo esc_attr( $routable_id ); ?>" />
						<input type="hidden" name="<?php echo esc_attr( $routable_name . '[icon][' . $routable_id . ']' ); ?>" value="<?php echo esc_attr( $routable_row['icon'] > 0 ? (string) $routable_row['icon'] : '' ); ?>" data-routable-icon />
						<span class="routable-methods-picker__handle" aria-hidden="true">
							<?php if ( ! $routable_row['last'] ) : ?>
								<span class="dashicons dashicons-menu"></span>
							<?php endif; ?>
						</span>
						<?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage -- The plugin's own file, or the shop's. ?>
						<img src="<?php echo esc_url( $routable_row['icon_url'] ); ?>" alt="" data-routable-icon-image data-default="<?php echo esc_url( $routable_row['default_icon'] ); ?>" />
						<label class="screen-reader-text" for="<?php echo esc_attr( $routable_label ); ?>">
							<?php
							/* translators: %s: the payment method, e.g. PayPal. */
							echo esc_html( sprintf( __( 'Label for %s', 'wp-routable' ), $routable_row['name'] ) );
							?>
						</label>
						<input type="text" id="<?php echo esc_attr( $routable_label ); ?>" name="<?php echo esc_attr( $routable_name . '[label][' . $routable_id . ']' ); ?>" value="<?php echo esc_attr( $routable_row['label'] ); ?>" placeholder="<?php echo esc_attr( $routable_row['name'] ); ?>" maxlength="60" class="routable-methods-picker__label" />
						<button type="button" class="button" data-routable-icon-change><?php esc_html_e( 'Change icon', 'wp-routable' ); ?></button>
						<button type="button" class="button-link" data-routable-icon-reset<?php echo $routable_row['icon'] > 0 ? '' : ' hidden'; ?>><?php esc_html_e( 'Reset icon', 'wp-routable' ); ?></button>
						<span class="routable-methods-picker__moves">
							<?php if ( ! $routable_row['last'] ) : ?>
								<button type="button" class="button-link" data-routable-move="up" aria-label="<?php esc_attr_e( 'Move up', 'wp-routable' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
								<button type="button" class="button-link" data-routable-move="down" aria-label="<?php esc_attr_e( 'Move down', 'wp-routable' ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
							<?php endif; ?>
							<button type="button" class="button-link" data-routable-remove aria-label="<?php echo esc_attr( /* translators: %s: the payment method, e.g. PayPal. */ sprintf( __( 'Remove %s', 'wp-routable' ), $routable_row['name'] ) ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="description"><?php esc_html_e( 'Show only methods your Routable account has set up. Card always comes last.', 'wp-routable' ); ?></p>
		</div>
	</td>
</tr>
