<?php
/**
 * A connection that can't be saved.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

/**
 * The message is translated and safe to show the merchant as is (escaped on output): never a key, never the SDK's
 * raw message. `field` names the input to mark: `endpoint`, `secret_key`, `public_key` or ''.
 */
final class ConnectionException extends \RuntimeException {

	/**
	 * Builds it.
	 *
	 * @param string          $message  Translated, plain text.
	 * @param string          $field    The input it's about, or ''.
	 * @param \Throwable|null $previous The cause (logged, never shown).
	 */
	public function __construct( string $message, public readonly string $field = '', ?\Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );
	}
}
