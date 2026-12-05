<?php
/**
 * The API endpoint the merchant types in, and the URLs that follow from it.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

/**
 * The merchant enters the API endpoint by hand (`api.example.com`). It is saved as an https origin; the API root and
 * the card fields script follow from it: `api.X` → `https://api.X/v1` and `https://pay.X/elements/v1/elements.js`.
 */
final class Endpoint {

	/** Path of the card fields script on the payment host. */
	public const ELEMENTS_PATH = '/elements/v1/elements.js';

	/** One DNS label: letters, digits and inner dashes. */
	private const LABEL = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

	/**
	 * Normalises what the merchant typed: trims, prepends `https://`, turns `http://` into `https://`, drops any
	 * path, query, fragment, credentials and trailing slash, lower-cases the host. The host must start with `api.`.
	 *
	 * @param string $input E.g. `api.example.com`, `http://api.example.com/`, `https://api.example.com/v1`.
	 * @return string The origin, e.g. `https://api.example.com` (a port is kept).
	 * @throws \InvalidArgumentException Not a host name starting with `api.` (message is translated, shown as is).
	 */
	public static function normalise( string $input ): string {
		$input = trim( $input );
		if ( '' === $input || str_contains( $input, '\\' ) ) {
			self::refuse();
		}

		if ( str_starts_with( $input, '//' ) ) {
			$input = 'https:' . $input;
		} elseif ( 1 === preg_match( '#^([a-z][a-z0-9+.\-]*)://#i', $input, $scheme ) ) {
			if ( ! in_array( strtolower( $scheme[1] ), array( 'http', 'https' ), true ) ) {
				self::refuse();
			}
			$input = 'https://' . substr( $input, strlen( $scheme[0] ) );
		} else {
			$input = 'https://' . $input;
		}

		$parts = wp_parse_url( $input );
		if ( ! is_array( $parts ) || ! isset( $parts['host'] ) || ! is_string( $parts['host'] ) ) {
			self::refuse();
		}

		$host = rtrim( strtolower( $parts['host'] ), '.' );
		if ( ! self::valid_host( $host ) ) {
			self::refuse();
		}

		$origin = 'https://' . $host;
		if ( isset( $parts['port'] ) ) {
			$port = (int) $parts['port'];
			if ( $port < 1 || $port > 65535 ) {
				self::refuse();
			}
			$origin .= ':' . $port;
		}

		return $origin;
	}

	/**
	 * The SDK's `base_url` for an origin from {@see self::normalise()}: `https://api.example.com/v1`.
	 *
	 * @param string $origin A normalised origin.
	 */
	public static function api_base( string $origin ): string {
		$origin = rtrim( $origin, '/' );

		return '' === $origin ? '' : $origin . '/v1';
	}

	/**
	 * The card fields script for an origin from {@see self::normalise()}:
	 * `https://pay.example.com/elements/v1/elements.js`.
	 *
	 * @param string $origin A normalised origin.
	 */
	public static function elements_script( string $origin ): string {
		$pay = self::pay_origin( $origin );

		return '' === $pay ? '' : $pay . self::ELEMENTS_PATH;
	}

	/**
	 * The payment host's origin, `https://pay.example.com` (for CSP notes and the script's origin check).
	 *
	 * @param string $origin A normalised origin.
	 */
	public static function pay_origin( string $origin ): string {
		$origin = rtrim( $origin, '/' );
		if ( '' === $origin ) {
			return '';
		}

		return (string) preg_replace( '#^https://api\.#', 'https://pay.', $origin );
	}

	/**
	 * Whether a lower-cased host is `api.` followed by at least one more valid label.
	 *
	 * @param string $host The host.
	 */
	private static function valid_host( string $host ): bool {
		if ( ! str_starts_with( $host, 'api.' ) || strlen( $host ) > 253 ) {
			return false;
		}
		$labels = explode( '.', $host );
		if ( count( $labels ) < 2 ) {
			return false;
		}
		foreach ( $labels as $label ) {
			if ( 1 !== preg_match( self::LABEL, $label ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Refuses the input.
	 *
	 * @throws \InvalidArgumentException Always.
	 */
	private static function refuse(): never {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text, escaped where it's shown.
		throw new \InvalidArgumentException( __( 'Enter the API endpoint, e.g. api.example.com.', 'wp-routable' ) );
	}
}
