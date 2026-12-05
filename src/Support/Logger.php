<?php
/**
 * The plugin's log.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Support;

use Routable\Woo\Vendor\Routable\Log\LogSanitizer;
use Routable\Woo\Settings\Options;

/**
 * Owner: builder 2.
 *
 * `wc_get_logger()` with source `wp-routable` (WooCommerce → Status → Logs; WooCommerce's own log clean-up applies).
 * `error` and `warning` always; `info` only when the Advanced tab's debug log is on; {@see self::request()},
 * {@see self::response()} and {@see self::webhook()} only with their own switch on. Every line carries `trace` and
 * the scope's IDs ({@see LogContext}), then its context as `key=value`, a flat array of IDs and codes
 * (`order_id`, `payment_id`, `event_id`, `code`, `status`): keys named like a secret, card data or customer data
 * ({@see self::DENIED_KEYS}) and non-scalar values are dropped, values are cut to 200 characters, everything stays on
 * one line, and anything shaped like a key, signing secret, card token, card number, URL, email or IP address is
 * redacted, message included. The one body a line can carry goes through {@see LogSanitizer::body()} here, whatever
 * cleaned it before, then through the same redaction. Never put a body in the context.
 */
final class Logger {

	public const SOURCE = 'wp-routable';

	/** Parts of a context key that drop it. */
	private const DENIED_KEYS = array( 'key', 'secret', 'token', 'card', 'number', 'cvc', 'authorization', 'signature', 'password', 'email', 'phone', 'address', 'name', 'url', 'ticket' );

	/** What a secret or customer data looks like in free text. */
	private const SECRET_PATTERNS = array(
		'#\bhttps?://[^\s"]+#i',
		'/[^\s"=@]+@[^\s"@]+\.[^\s"@]+/',
		'/(?:sk|rk|pk)_(?:test|live)_[A-Za-z0-9]+/',
		'/whsec_[A-Za-z0-9_]+/',
		'/(?:otok|tgtok)_[A-Za-z0-9]+/',
		'/(?<![A-Za-z0-9])(?:tok|fp)_[A-Za-z0-9]+/',
		'/(?<!\d)\d(?:[ -]?\d){12,18}(?!\d)/',
		'/(?<![\d.])\d{1,3}(?:\.\d{1,3}){3}(?![\d.])/',
	);

	/** Longest value kept. */
	private const MAX_VALUE = 200;

	/** Longest body kept. */
	private const MAX_BODY = 4000;

	/**
	 * Builds it.
	 *
	 * @param Options $options The settings.
	 */
	public function __construct( private readonly Options $options ) {}

	/**
	 * A debug-only line.
	 *
	 * @param string               $message Plain text.
	 * @param array<string, mixed> $context IDs and codes.
	 */
	public function info( string $message, array $context = array() ): void {
		if ( $this->options->yes( Options::DEBUG_LOG ) ) {
			$this->write( 'info', $message, $context );
		}
	}

	/**
	 * Something unexpected the plugin recovered from.
	 *
	 * @param string               $message Plain text.
	 * @param array<string, mixed> $context IDs and codes.
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->write( 'warning', $message, $context );
	}

	/**
	 * A failure.
	 *
	 * @param string               $message Plain text.
	 * @param array<string, mixed> $context IDs and codes.
	 */
	public function error( string $message, array $context = array() ): void {
		$this->write( 'error', $message, $context );
	}

	/**
	 * An API request, with "Log all requests" on.
	 *
	 * @param string            $message Plain text.
	 * @param array<mixed>      $context IDs and codes.
	 * @param array<mixed>|null $body    The body, cleaned again here.
	 */
	public function request( string $message, array $context = array(), ?array $body = null ): void {
		if ( $this->options->yes( Options::LOG_REQUESTS ) ) {
			$this->write( 'info', $message, $context, $body );
		}
	}

	/**
	 * An API response, with "Log all responses" on.
	 *
	 * @param string            $message Plain text.
	 * @param array<mixed>      $context IDs and codes.
	 * @param array<mixed>|null $body    The body, cleaned again here.
	 */
	public function response( string $message, array $context = array(), ?array $body = null ): void {
		if ( $this->options->yes( Options::LOG_RESPONSES ) ) {
			$this->write( 'info', $message, $context, $body );
		}
	}

	/**
	 * A step of a webhook delivery, with "Log webhook activity" on. A summary only: there's no body here.
	 *
	 * @param string       $message Plain text.
	 * @param array<mixed> $context IDs and codes.
	 */
	public function webhook( string $message, array $context = array() ): void {
		if ( $this->options->yes( Options::LOG_WEBHOOKS ) ) {
			$this->write( 'info', $message, $context );
		}
	}

	/**
	 * An API error, always: a warning while it's retried, an error once it's final. The answer's body goes with it
	 * only with "Log all responses" on.
	 *
	 * @param string            $message  Plain text.
	 * @param array<mixed>      $context  IDs and codes.
	 * @param bool              $retrying Whether another attempt follows.
	 * @param array<mixed>|null $body     The body, cleaned again here.
	 */
	public function api_error( string $message, array $context, bool $retrying, ?array $body = null ): void {
		$this->write( $retrying ? 'warning' : 'error', $message, $context, $this->options->yes( Options::LOG_RESPONSES ) ? $body : null );
	}

	/**
	 * Writes one line.
	 *
	 * @param string            $level   A PSR-3 level.
	 * @param string            $message Plain text.
	 * @param array<mixed>      $context IDs and codes.
	 * @param array<mixed>|null $body    A body to clean and add.
	 */
	private function write( string $level, string $message, array $context, ?array $body = null ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$logger = wc_get_logger();
		if ( ! $logger instanceof \WC_Logger_Interface ) {
			return;
		}

		$line = self::clean( $message );
		foreach ( self::fields( $context ) as $key => $value ) {
			$key = (string) $key;
			if ( self::denied( $key ) || ! ( is_scalar( $value ) || null === $value ) ) {
				continue;
			}
			$line .= ' ' . self::clean( $key ) . '=' . mb_substr( self::clean( self::text( $value ) ), 0, self::MAX_VALUE );
		}
		if ( null !== $body ) {
			$line .= ' body=' . self::body_text( $body );
		}

		$logger->log( $level, $line, array( 'source' => self::SOURCE ) );
	}

	/**
	 * What a line says, in order: the trace, the IDs (the context's, else the scope's), the rest of the context.
	 *
	 * @param array<mixed> $context IDs and codes.
	 * @return array<mixed>
	 */
	private static function fields( array $context ): array {
		$fields = array( 'trace' => LogContext::trace() );
		$scope  = LogContext::fields();
		foreach ( LogContext::FIELDS as $field ) {
			if ( isset( $context[ $field ] ) || isset( $scope[ $field ] ) ) {
				$fields[ $field ] = $context[ $field ] ?? $scope[ $field ];
			}
		}

		return $fields + $context;
	}

	/**
	 * A body on one line: through the allowlist, redacted, cut.
	 *
	 * @param array<mixed> $body The body.
	 */
	private static function body_text( array $body ): string {
		$text = self::clean( (string) wp_json_encode( LogSanitizer::body( $body ), JSON_UNESCAPED_SLASHES ) );

		return mb_strlen( $text ) > self::MAX_BODY ? mb_substr( $text, 0, self::MAX_BODY ) . '[cut]' : $text;
	}

	/**
	 * Whether a context key names something that must never be logged.
	 *
	 * @param string $key The key.
	 */
	private static function denied( string $key ): bool {
		$key = strtolower( $key );
		if ( 'ip' === $key ) {
			return true;
		}
		foreach ( self::DENIED_KEYS as $denied ) {
			if ( str_contains( $key, $denied ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A scalar as text.
	 *
	 * @param bool|float|int|string|null $value The value.
	 */
	private static function text( bool|float|int|string|null $value ): string {
		return match ( true ) {
			null === $value  => 'null',
			true === $value  => 'true',
			false === $value => 'false',
			default          => (string) $value,
		};
	}

	/**
	 * One line, secrets redacted.
	 *
	 * @param string $text Free text.
	 */
	private static function clean( string $text ): string {
		$text = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text );
		$text = (string) preg_replace( self::SECRET_PATTERNS, '[redacted]', $text );

		return trim( (string) preg_replace( '/ {2,}/', ' ', $text ) );
	}
}
