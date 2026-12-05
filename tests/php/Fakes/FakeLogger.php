<?php
/**
 * A WC_Logger_Interface for tests: records every line.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Fakes;

/**
 * Return it from a mocked wc_get_logger(); read back entries, messages() or contains() (e.g. to prove no secret was
 * logged).
 */
final class FakeLogger implements \WC_Logger_Interface {

	/**
	 * Lines logged, in order.
	 *
	 * @var list<array{level: string, message: string, context: array<string, mixed>}>
	 */
	public array $entries = array();

	/**
	 * @param string $handle  Source.
	 * @param string $message Message.
	 * @param string $level   Level.
	 */
	public function add( $handle, $message, $level = 'notice' ) {
		$this->log( $level, $message, array( 'source' => $handle ) );

		return true;
	}

	/**
	 * @param string               $level   Level.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function log( $level, $message, $context = array() ): void {
		$this->entries[] = array(
			'level'   => (string) $level,
			'message' => (string) $message,
			'context' => $context,
		);
	}

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function emergency( $message, $context = array() ): void {
		$this->log( 'emergency', $message, $context );
	}

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function alert( $message, $context = array() ): void {
		$this->log( 'alert', $message, $context );
	}

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function critical( $message, $context = array() ): void {
		$this->log( 'critical', $message, $context );
	}

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function error( $message, $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function warning( $message, $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function notice( $message, $context = array() ): void {
		$this->log( 'notice', $message, $context );
	}

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function info( $message, $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function debug( $message, $context = array() ): void {
		$this->log( 'debug', $message, $context );
	}

	/**
	 * Messages logged at a level.
	 *
	 * @param string $level Level.
	 * @return list<string>
	 */
	public function messages( string $level ): array {
		return array_values( array_column( array_filter( $this->entries, fn ( array $entry ) => $entry['level'] === $level ), 'message' ) );
	}

	/**
	 * Whether a text appears in any message or context value.
	 *
	 * @param string $needle Text.
	 */
	public function contains( string $needle ): bool {
		$found = false;
		array_walk_recursive(
			$this->entries,
			function ( $value ) use ( $needle, &$found ): void {
				$found = $found || ( is_scalar( $value ) && str_contains( (string) $value, $needle ) );
			}
		);

		return $found;
	}
}
