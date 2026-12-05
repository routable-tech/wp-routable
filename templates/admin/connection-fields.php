<?php
/**
 * The connection inputs (table rows): endpoint, secret key and, for a Pro account, public key. The secret key is
 * never filled in.
 *
 * @package Routable\Woo
 *
 * @var array{endpoint: string, public_key: string, show_public_key: bool, field: string, connected: bool} $args
 */

defined( 'ABSPATH' ) || exit;

use Routable\Woo\Admin\ConnectForm;

$routable_inputs = array(
	'endpoint'   => array(
		'name'         => ConnectForm::ENDPOINT,
		'label'        => __( 'API endpoint', 'wp-routable' ),
		'type'         => 'text',
		'value'        => $args['endpoint'],
		'placeholder'  => 'api.example.com',
		'autocomplete' => 'url',
	),
	'secret_key' => array(
		'name'         => ConnectForm::SECRET_KEY,
		'label'        => __( 'Secret key', 'wp-routable' ),
		'type'         => 'password',
		'value'        => '',
		'placeholder'  => $args['connected'] ? __( 'Saved. Leave empty to keep it.', 'wp-routable' ) : 'sk_live_…',
		'autocomplete' => 'new-password',
	),
);

if ( $args['show_public_key'] ) {
	$routable_inputs['public_key'] = array(
		'name'         => ConnectForm::PUBLIC_KEY,
		'label'        => __( 'Public key', 'wp-routable' ),
		'type'         => 'text',
		'value'        => $args['public_key'],
		'placeholder'  => 'pk_live_…',
		'autocomplete' => 'off',
	);
}

foreach ( $routable_inputs as $routable_field => $routable_input ) : ?>
	<tr valign="top">
		<th scope="row" class="titledesc">
			<label for="<?php echo esc_attr( $routable_input['name'] ); ?>"><?php echo esc_html( $routable_input['label'] ); ?></label>
		</th>
		<td class="forminp">
			<input
				type="<?php echo esc_attr( $routable_input['type'] ); ?>"
				id="<?php echo esc_attr( $routable_input['name'] ); ?>"
				name="<?php echo esc_attr( $routable_input['name'] ); ?>"
				class="regular-text code"
				value="<?php echo esc_attr( $routable_input['value'] ); ?>"
				placeholder="<?php echo esc_attr( $routable_input['placeholder'] ); ?>"
				autocomplete="<?php echo esc_attr( $routable_input['autocomplete'] ); ?>"
				spellcheck="false"
				<?php echo $routable_field === $args['field'] ? 'aria-invalid="true"' : ''; ?>
			/>
		</td>
	</tr>
	<?php
endforeach;
