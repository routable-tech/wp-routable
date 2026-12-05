<?php
/**
 * Fake of WordPress's WP_HTTP_Response.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * Data, status and headers.
 */
class WP_HTTP_Response {

	/**
	 * Response data.
	 *
	 * @var mixed
	 */
	public $data;

	/**
	 * Header => value.
	 *
	 * @var array<string, string>
	 */
	public $headers;

	/**
	 * HTTP status.
	 *
	 * @var int
	 */
	public $status;

	/**
	 * @param mixed                 $data    Data.
	 * @param int                   $status  Status.
	 * @param array<string, string> $headers Headers.
	 */
	public function __construct( $data = null, $status = 200, $headers = array() ) {
		$this->set_data( $data );
		$this->set_status( $status );
		$this->set_headers( $headers );
	}

	/**
	 * @return array<string, string>
	 */
	public function get_headers() {
		return $this->headers;
	}

	/**
	 * @param array<string, string> $headers Headers.
	 */
	public function set_headers( $headers ) {
		$this->headers = $headers;
	}

	/**
	 * Sets a header, or appends to it when $replace is false (WordPress's behaviour).
	 *
	 * @param string $key     Header name.
	 * @param string $value   Value.
	 * @param bool   $replace Replace an existing value.
	 */
	public function header( $key, $value, $replace = true ) {
		if ( $replace || ! isset( $this->headers[ $key ] ) ) {
			$this->headers[ $key ] = $value;
		} else {
			$this->headers[ $key ] .= ', ' . $value;
		}
	}

	public function get_status() {
		return $this->status;
	}

	/**
	 * @param int $code Status.
	 */
	public function set_status( $code ) {
		$this->status = (int) $code;
	}

	/**
	 * @return mixed
	 */
	public function get_data() {
		return $this->data;
	}

	/**
	 * @param mixed $data Data.
	 */
	public function set_data( $data ) {
		$this->data = $data;
	}
}
