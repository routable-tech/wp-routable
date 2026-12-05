<?php
/**
 * Fake of WordPress's WP_Error (same behaviour for the parts the plugin uses).
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * Codes, messages and data, as WordPress keeps them.
 */
class WP_Error {

	/**
	 * Code => messages.
	 *
	 * @var array<string|int, list<string>>
	 */
	public $errors = array();

	/**
	 * Code => data.
	 *
	 * @var array<string|int, mixed>
	 */
	public $error_data = array();

	/**
	 * @param string|int $code    Error code.
	 * @param string     $message Message.
	 * @param mixed      $data    Data.
	 */
	public function __construct( $code = '', $message = '', $data = '' ) {
		if ( empty( $code ) ) {
			return;
		}
		$this->add( $code, $message, $data );
	}

	/**
	 * @return list<string|int>
	 */
	public function get_error_codes() {
		return array_keys( $this->errors );
	}

	/**
	 * @return string|int
	 */
	public function get_error_code() {
		$codes = $this->get_error_codes();

		return $codes[0] ?? '';
	}

	/**
	 * @param string|int $code Code, or all.
	 * @return list<string>
	 */
	public function get_error_messages( $code = '' ) {
		if ( empty( $code ) ) {
			return array_merge( array(), ...array_values( $this->errors ) );
		}

		return $this->errors[ $code ] ?? array();
	}

	/**
	 * @param string|int $code Code, or the first.
	 */
	public function get_error_message( $code = '' ) {
		if ( empty( $code ) ) {
			$code = $this->get_error_code();
		}

		return $this->get_error_messages( $code )[0] ?? '';
	}

	/**
	 * @param string|int $code Code, or the first.
	 * @return mixed
	 */
	public function get_error_data( $code = '' ) {
		if ( empty( $code ) ) {
			$code = $this->get_error_code();
		}

		return $this->error_data[ $code ] ?? null;
	}

	public function has_errors() {
		return ! empty( $this->errors );
	}

	/**
	 * @param string|int $code    Code.
	 * @param string     $message Message.
	 * @param mixed      $data    Data.
	 */
	public function add( $code, $message, $data = '' ) {
		$this->errors[ $code ][] = $message;
		if ( ! empty( $data ) ) {
			$this->error_data[ $code ] = $data;
		}
	}

	/**
	 * @param mixed      $data Data.
	 * @param string|int $code Code, or the first.
	 */
	public function add_data( $data, $code = '' ) {
		if ( empty( $code ) ) {
			$code = $this->get_error_code();
		}
		$this->error_data[ $code ] = $data;
	}

	/**
	 * @param string|int $code Code.
	 */
	public function remove( $code ) {
		unset( $this->errors[ $code ], $this->error_data[ $code ] );
	}
}
