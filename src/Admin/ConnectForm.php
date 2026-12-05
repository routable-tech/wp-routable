<?php
/**
 * The connection form: endpoint, secret key, public key.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

use Routable\Woo\Services;
use Routable\Woo\Settings\Endpoint;
use Routable\Woo\Settings\Options;

/**
 * Shared by the Connection tab and the wizard's first step. The secret key input is never filled in: left empty
 * while connected to the same endpoint, the saved key is checked again (to change only the public key). It's never
 * sent to an endpoint other than the one it was saved with. The public key shows only to an account saved as Pro.
 */
final class ConnectForm {

	public const ENDPOINT   = 'routable_endpoint';
	public const SECRET_KEY = 'routable_secret_key';
	public const PUBLIC_KEY = 'routable_public_key';

	/**
	 * Checks and saves the posted connection; leaves a notice for the next page. The caller has checked the
	 * capability and the nonce.
	 *
	 * @param Services $services The container.
	 * @return bool Whether it was saved.
	 */
	public static function submit( Services $services ): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller checked the nonce.
		$endpoint = isset( $_POST[ self::ENDPOINT ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::ENDPOINT ] ) ) : '';
		$secret   = isset( $_POST[ self::SECRET_KEY ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::SECRET_KEY ] ) ) : '';
		$asked    = isset( $_POST[ self::PUBLIC_KEY ] );
		$public   = $asked ? sanitize_text_field( wp_unslash( $_POST[ self::PUBLIC_KEY ] ) ) : '';
		// phpcs:enable

		$options = $services->options();
		if ( '' === $secret && $options->is_connected() && self::same_endpoint( $endpoint, $options->endpoint() ) ) {
			$secret = $options->secret_key();
		}
		if ( ! $asked ) {
			$public = self::kept_public_key( $endpoint, $secret, $options->public_key(), $options->endpoint() );
		}

		try {
			$info = $services->connection()->connect( $endpoint, $secret, $public );
		} catch ( ConnectionException $e ) {
			Flash::add(
				'error',
				$e->getMessage(),
				$e->field,
				array(
					self::ENDPOINT   => $endpoint,
					self::PUBLIC_KEY => $public,
				)
			);

			return false;
		}

		/* translators: %s: the Routable account's name. */
		Flash::add( 'success', sprintf( __( 'Connected to %s.', 'wp-routable' ), $info->name ) );
		self::replace_webhook( $services, $options );

		return true;
	}

	/**
	 * A webhook belongs to the key it was set up with: when the key or endpoint changed, it's deleted and a new one
	 * made, so orders keep updating. A shop that had none gets none here.
	 *
	 * @param Services $services The container.
	 * @param Options  $before   The settings before the connection was saved.
	 */
	private static function replace_webhook( Services $services, Options $before ): void {
		$id  = $before->get( Options::WEBHOOK_ENDPOINT_ID );
		$now = $services->options();
		if ( '' === $id || ( $now->secret_key() === $before->secret_key() && $now->endpoint() === $before->endpoint() ) ) {
			return;
		}
		if ( ! $services->webhooks()->delete_old( $id, $before->endpoint(), $before->secret_key() ) ) {
			Flash::add( 'warning', __( 'The old webhook could not be deleted. Delete it in your Routable dashboard.', 'wp-routable' ) );
		}
		SettingsScreen::set_up_webhooks( $services->webhooks() );
	}

	/**
	 * Whether the form just submitted should now ask for the public key: it didn't show the field, and the account
	 * turned out to be Pro.
	 *
	 * @param Services $services The container.
	 */
	public static function needs_public_key( Services $services ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller checked the nonce.
		return ! isset( $_POST[ self::PUBLIC_KEY ] ) && $services->options()->is_pro();
	}

	/**
	 * The saved public key when the form didn't show the field (the account wasn't known to be Pro): kept for the same
	 * endpoint and environment, so a Pro account that spent a while on Lite needn't retype it.
	 *
	 * @param string $endpoint What the merchant typed.
	 * @param string $secret   The secret key to use.
	 * @param string $saved    The saved public key.
	 * @param string $origin   The saved endpoint.
	 */
	private static function kept_public_key( string $endpoint, #[\SensitiveParameter] string $secret, string $saved, string $origin ): string {
		$same_environment = substr( $saved, 2, 6 ) === substr( trim( $secret ), 2, 6 );

		return $same_environment && self::same_endpoint( $endpoint, $origin ) ? $saved : '';
	}

	/**
	 * Whether what was typed is the saved endpoint.
	 *
	 * @param string $typed What the merchant typed.
	 * @param string $saved The saved origin.
	 */
	private static function same_endpoint( string $typed, string $saved ): bool {
		try {
			return '' !== $saved && Endpoint::normalise( $typed ) === $saved;
		} catch ( \InvalidArgumentException ) {
			return false;
		}
	}
}
