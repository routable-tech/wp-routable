<?php
/**
 * What GET /v1/account answers.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Api;

/**
 * `{object: "account", id, name, mode: "pro"|"lite", livemode}`. It never carries the public key.
 */
final class AccountInfo {

	/** The modes an account can be in. */
	public const MODES = array( 'pro', 'lite' );

	/**
	 * Builds it.
	 *
	 * @param string $id       The account's ID.
	 * @param string $name     The account's name.
	 * @param string $mode     `pro` or `lite`.
	 * @param bool   $livemode Whether the key is a live one.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly string $mode,
		public readonly bool $livemode,
	) {}

	/**
	 * Reads the API's answer.
	 *
	 * @param array<mixed> $data The decoded body.
	 * @throws \UnexpectedValueException Not an account, or a field is missing or of the wrong type, or an unknown mode.
	 */
	public static function from_array( array $data ): self {
		if ( 'account' !== ( $data['object'] ?? null ) ) {
			throw new \UnexpectedValueException( 'The answer is not an account.' );
		}
		$id   = $data['id'] ?? null;
		$name = $data['name'] ?? null;
		$mode = $data['mode'] ?? null;
		$live = $data['livemode'] ?? null;
		if ( ! is_string( $id ) || '' === $id ) {
			throw new \UnexpectedValueException( 'The account has no id.' );
		}
		if ( ! is_string( $name ) ) {
			throw new \UnexpectedValueException( 'The account has no name.' );
		}
		if ( ! in_array( $mode, self::MODES, true ) ) {
			throw new \UnexpectedValueException( 'The account has an unknown mode.' );
		}
		if ( ! is_bool( $live ) ) {
			throw new \UnexpectedValueException( 'The account has no livemode.' );
		}

		return new self( $id, $name, $mode, $live );
	}

	/**
	 * Whether card fields (inline) are allowed.
	 */
	public function is_pro(): bool {
		return 'pro' === $this->mode;
	}
}
