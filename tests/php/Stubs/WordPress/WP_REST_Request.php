<?php
/**
 * Fake of WordPress's WP_REST_Request: headers, raw body, JSON and the parameter order WordPress uses.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * A REST request.
 *
 * @implements ArrayAccess<string, mixed>
 */
class WP_REST_Request implements ArrayAccess {

	/**
	 * HTTP method.
	 *
	 * @var string
	 */
	protected $method = '';

	/**
	 * Parameters by source.
	 *
	 * @var array{URL: array<string, mixed>, GET: array<string, mixed>, POST: array<string, mixed>, FILES: array<string, mixed>, JSON: array<string, mixed>|null, defaults: array<string, mixed>}
	 */
	protected $params = array(
		'URL'      => array(),
		'GET'      => array(),
		'POST'     => array(),
		'FILES'    => array(),
		'JSON'     => null,
		'defaults' => array(),
	);

	/**
	 * Canonical header name => values.
	 *
	 * @var array<string, list<string>>
	 */
	protected $headers = array();

	/**
	 * Raw body.
	 *
	 * @var string
	 */
	protected $body = '';

	/**
	 * Route.
	 *
	 * @var string
	 */
	protected $route = '';

	/**
	 * Route attributes.
	 *
	 * @var array<string, mixed>
	 */
	protected $attributes = array();

	/**
	 * @param string               $method     Method.
	 * @param string               $route      Route.
	 * @param array<string, mixed> $attributes Attributes.
	 */
	public function __construct( $method = '', $route = '', $attributes = array() ) {
		$this->method     = strtoupper( (string) $method );
		$this->route      = (string) $route;
		$this->attributes = $attributes;
	}

	public function get_method() {
		return $this->method;
	}

	/**
	 * @param string $method Method.
	 */
	public function set_method( $method ) {
		$this->method = strtoupper( $method );
	}

	public function get_route() {
		return $this->route;
	}

	/**
	 * @param string $route Route.
	 */
	public function set_route( $route ) {
		$this->route = $route;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_attributes() {
		return $this->attributes;
	}

	/**
	 * @param string $key Header name.
	 */
	public static function canonicalize_header_name( $key ) {
		return strtolower( str_replace( '-', '_', $key ) );
	}

	/**
	 * @return array<string, list<string>>
	 */
	public function get_headers() {
		return $this->headers;
	}

	/**
	 * @param string $key Header name.
	 */
	public function get_header( $key ) {
		$values = $this->get_header_as_array( $key );

		return null === $values ? null : implode( ',', $values );
	}

	/**
	 * @param string $key Header name.
	 * @return list<string>|null
	 */
	public function get_header_as_array( $key ) {
		return $this->headers[ self::canonicalize_header_name( $key ) ] ?? null;
	}

	/**
	 * @param string              $key   Header name.
	 * @param string|list<string> $value Value(s).
	 */
	public function set_header( $key, $value ) {
		$this->headers[ self::canonicalize_header_name( $key ) ] = array_values( (array) $value );
	}

	/**
	 * @param string              $key   Header name.
	 * @param string|list<string> $value Value(s).
	 */
	public function add_header( $key, $value ) {
		$key                   = self::canonicalize_header_name( $key );
		$this->headers[ $key ] = array_merge( $this->headers[ $key ] ?? array(), array_values( (array) $value ) );
	}

	/**
	 * @param string $key Header name.
	 */
	public function remove_header( $key ) {
		unset( $this->headers[ self::canonicalize_header_name( $key ) ] );
	}

	/**
	 * @param array<string, string|list<string>> $headers Headers.
	 * @param bool                               $override Replace all headers.
	 */
	public function set_headers( $headers, $override = true ) {
		if ( $override ) {
			$this->headers = array();
		}
		foreach ( $headers as $key => $value ) {
			$this->set_header( $key, $value );
		}
	}

	/**
	 * @return array{value: string, type: string, subtype: string, parameters: string}|null
	 */
	public function get_content_type() {
		$value = $this->get_header( 'content-type' );
		if ( null === $value || '' === $value ) {
			return null;
		}
		$parameters = '';
		if ( str_contains( $value, ';' ) ) {
			list( $value, $parameters ) = explode( ';', $value, 2 );
		}
		$value = strtolower( trim( $value ) );
		if ( ! str_contains( $value, '/' ) ) {
			return null;
		}
		list( $type, $subtype ) = explode( '/', $value, 2 );

		return array(
			'value'      => $value,
			'type'       => $type,
			'subtype'    => $subtype,
			'parameters' => trim( $parameters ),
		);
	}

	public function is_json_content_type() {
		$content_type = $this->get_content_type();

		return null !== $content_type && ( 'application/json' === $content_type['value'] || str_ends_with( $content_type['subtype'], '+json' ) );
	}

	public function get_body() {
		return $this->body;
	}

	/**
	 * @param string $data Raw body.
	 */
	public function set_body( $data ) {
		$this->body           = (string) $data;
		$this->params['JSON'] = null;
	}

	/**
	 * Where get_param() looks, in order (WordPress's rules).
	 *
	 * @return list<string>
	 */
	protected function get_parameter_order() {
		$order = array();
		if ( $this->is_json_content_type() ) {
			$order[] = 'JSON';
		}
		$this->parse_json_params();
		if ( in_array( $this->method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
			$order[] = 'POST';
		}
		$order[] = 'GET';
		$order[] = 'URL';
		$order[] = 'defaults';

		return $order;
	}

	/**
	 * Decodes a JSON body once.
	 */
	protected function parse_json_params() {
		if ( null !== $this->params['JSON'] || ! $this->is_json_content_type() ) {
			return;
		}
		$decoded              = json_decode( $this->body, true );
		$this->params['JSON'] = is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * @param string $key Parameter.
	 * @return mixed
	 */
	public function get_param( $key ) {
		foreach ( $this->get_parameter_order() as $type ) {
			if ( is_array( $this->params[ $type ] ) && array_key_exists( $key, $this->params[ $type ] ) ) {
				return $this->params[ $type ][ $key ];
			}
		}

		return null;
	}

	/**
	 * @param string $key Parameter.
	 */
	public function has_param( $key ) {
		foreach ( $this->get_parameter_order() as $type ) {
			if ( is_array( $this->params[ $type ] ) && array_key_exists( $key, $this->params[ $type ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sets the parameter wherever it is found, else in the first source.
	 *
	 * @param string $key   Parameter.
	 * @param mixed  $value Value.
	 */
	public function set_param( $key, $value ) {
		$order = $this->get_parameter_order();
		$found = false;
		foreach ( $order as $type ) {
			if ( is_array( $this->params[ $type ] ) && array_key_exists( $key, $this->params[ $type ] ) ) {
				$this->params[ $type ][ $key ] = $value;
				$found                         = true;
			}
		}
		if ( ! $found ) {
			$this->params[ $order[0] ][ $key ] = $value;
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_params() {
		$params = array();
		foreach ( array_reverse( $this->get_parameter_order() ) as $type ) {
			$params = array_merge( $params, (array) $this->params[ $type ] );
		}

		return $params;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_url_params() {
		return $this->params['URL'];
	}

	/**
	 * @param array<string, mixed> $params Params.
	 */
	public function set_url_params( $params ) {
		$this->params['URL'] = $params;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_query_params() {
		return $this->params['GET'];
	}

	/**
	 * @param array<string, mixed> $params Params.
	 */
	public function set_query_params( $params ) {
		$this->params['GET'] = $params;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_body_params() {
		return $this->params['POST'];
	}

	/**
	 * @param array<string, mixed> $params Params.
	 */
	public function set_body_params( $params ) {
		$this->params['POST'] = $params;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_default_params() {
		return $this->params['defaults'];
	}

	/**
	 * @param array<string, mixed> $params Params.
	 */
	public function set_default_params( $params ) {
		$this->params['defaults'] = $params;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function get_json_params() {
		$this->parse_json_params();

		return $this->params['JSON'];
	}

	/**
	 * @param mixed $offset Parameter.
	 */
	public function offsetExists( $offset ): bool {
		return $this->has_param( (string) $offset );
	}

	/**
	 * @param mixed $offset Parameter.
	 */
	public function offsetGet( $offset ): mixed {
		return $this->get_param( (string) $offset );
	}

	/**
	 * @param mixed $offset Parameter.
	 * @param mixed $value  Value.
	 */
	public function offsetSet( $offset, $value ): void {
		$this->set_param( (string) $offset, $value );
	}

	/**
	 * @param mixed $offset Parameter.
	 */
	public function offsetUnset( $offset ): void {
		foreach ( array_keys( $this->params ) as $type ) {
			if ( is_array( $this->params[ $type ] ) ) {
				unset( $this->params[ $type ][ (string) $offset ] );
			}
		}
	}
}
