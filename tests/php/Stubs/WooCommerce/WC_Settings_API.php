<?php
/**
 * Fake of WooCommerce's WC_Settings_API: settings in one option, field keys, defaults, post data, errors.
 *
 * Test helper: get_generated_settings() lists the field sets passed to generate_settings_html().
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * The Settings API, as WooCommerce's gateways use it.
 */
abstract class WC_Settings_API {

	/**
	 * Option prefix.
	 *
	 * @var string
	 */
	public $plugin_id = 'woocommerce_';

	/**
	 * Integration ID.
	 *
	 * @var string
	 */
	public $id = '';

	/**
	 * Validation errors.
	 *
	 * @var list<string>
	 */
	public $errors = array();

	/**
	 * Saved settings.
	 *
	 * @var array<string, mixed>
	 */
	public $settings = array();

	/**
	 * Field definitions.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public $form_fields = array();

	/**
	 * Posted data (else $_POST).
	 *
	 * @var array<string, mixed>
	 */
	public $data = array();

	/**
	 * `yes` / `no`, from the `enabled` setting.
	 *
	 * @var string
	 */
	public $enabled = 'yes';

	/**
	 * Field sets generate_settings_html() was asked for.
	 *
	 * @var list<array<string, array<string, mixed>>>
	 */
	private $generated = array();

	public function init_form_fields() {}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function get_form_fields() {
		return $this->form_fields;
	}

	public function get_option_key() {
		return $this->plugin_id . $this->id . '_settings';
	}

	/**
	 * @param string $key Field key.
	 */
	public function get_field_key( $key ) {
		return $this->plugin_id . $this->id . '_' . $key;
	}

	/**
	 * Loads the option; without one, every field's default.
	 */
	public function init_settings() {
		$this->settings = get_option( $this->get_option_key(), null );
		if ( ! is_array( $this->settings ) ) {
			$this->settings = array();
			foreach ( $this->get_form_fields() as $key => $field ) {
				$this->settings[ $key ] = $this->get_field_default( $field );
			}
		}
		$this->enabled = ( 'yes' === ( $this->settings['enabled'] ?? '' ) ) ? 'yes' : 'no';
	}

	/**
	 * A setting; missing → the field's default; '' → $empty_value when given (WooCommerce's rules).
	 *
	 * @param string $key         Setting.
	 * @param mixed  $empty_value Value for an empty setting.
	 * @return mixed
	 */
	public function get_option( $key, $empty_value = null ) {
		if ( empty( $this->settings ) ) {
			$this->init_settings();
		}
		if ( ! isset( $this->settings[ $key ] ) ) {
			$fields                 = $this->get_form_fields();
			$this->settings[ $key ] = isset( $fields[ $key ] ) ? $this->get_field_default( $fields[ $key ] ) : '';
		}
		if ( null !== $empty_value && '' === $this->settings[ $key ] ) {
			$this->settings[ $key ] = $empty_value;
		}

		return $this->settings[ $key ];
	}

	/**
	 * @param string $key   Setting.
	 * @param mixed  $value Value.
	 */
	public function update_option( $key, $value = '' ) {
		if ( empty( $this->settings ) ) {
			$this->init_settings();
		}
		$this->settings[ $key ] = $value;

		return update_option( $this->get_option_key(), $this->settings, 'yes' );
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @return mixed
	 */
	public function get_field_default( $field ) {
		return empty( $field['default'] ) ? '' : $field['default'];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_post_data() {
		if ( ! empty( $this->data ) && is_array( $this->data ) ) {
			return $this->data;
		}

		return $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * A posted field's value: checkboxes `yes`/`no`, others trimmed strings ('' when missing).
	 *
	 * @param string               $key       Field key.
	 * @param array<string, mixed> $field     Field.
	 * @param array<string, mixed> $post_data Posted data.
	 */
	public function get_field_value( $key, $field, $post_data = array() ) {
		$post_data = empty( $post_data ) ? $this->get_post_data() : $post_data;
		$value     = $post_data[ $this->get_field_key( $key ) ] ?? null;
		if ( 'checkbox' === ( $field['type'] ?? 'text' ) ) {
			return null === $value ? 'no' : 'yes';
		}

		return null === $value ? '' : trim( (string) $value );
	}

	/**
	 * Saves every field from the posted data.
	 */
	public function process_admin_options() {
		$this->init_settings();
		$post_data = $this->get_post_data();
		foreach ( $this->get_form_fields() as $key => $field ) {
			if ( 'title' !== ( $field['type'] ?? 'text' ) ) {
				$this->settings[ $key ] = $this->get_field_value( $key, $field, $post_data );
			}
		}

		return update_option( $this->get_option_key(), $this->settings, 'yes' );
	}

	/**
	 * One `<tr data-field="…"></tr>` per field (records the set).
	 *
	 * @param array<string, array<string, mixed>> $form_fields Fields, or all.
	 * @param bool                                $echo        Echo instead of return.
	 */
	public function generate_settings_html( $form_fields = array(), $echo = true ) {
		if ( empty( $form_fields ) ) {
			$form_fields = $this->get_form_fields();
		}
		$this->generated[] = $form_fields;
		$html              = '';
		foreach ( array_keys( $form_fields ) as $key ) {
			$html .= '<tr data-field="' . $this->get_field_key( $key ) . '"></tr>';
		}
		if ( ! $echo ) {
			return $html;
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		return '';
	}

	/**
	 * Test helper: the field sets generate_settings_html() was asked for.
	 *
	 * @return list<array<string, array<string, mixed>>>
	 */
	public function get_generated_settings(): array {
		return $this->generated;
	}

	public function admin_options() {
		$this->generate_settings_html();
	}

	/**
	 * @param string $error Message.
	 */
	public function add_error( $error ) {
		$this->errors[] = $error;
	}

	/**
	 * @return list<string>
	 */
	public function get_errors() {
		return $this->errors;
	}

	public function display_errors() {
		foreach ( $this->errors as $error ) {
			echo '<div class="error inline"><p>' . $error . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
