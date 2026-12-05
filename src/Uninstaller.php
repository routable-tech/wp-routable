<?php
/**
 * What deleting the plugin removes.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo;

use Routable\Woo\Vendor\Routable\Http\HttpClient;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Payments\Customers;
use Routable\Woo\Settings\Options;

/**
 * - Locks and transients (the per-user admin notices and the per-order status check throttles) always go.
 * - The webhook endpoint at Routable always goes: without the plugin it could only fail.
 * - The settings, secret keys included, and the customer IDs on users go too, unless the merchant chose to keep them
 *   ({@see Options::KEEP_DATA}). Kept settings forget the webhook, so a reinstall offers to create one.
 * - Orders and their `_routable_` meta always stay (they're the shop's records), and so do the customers at Routable.
 *
 * Runs without WooCommerce too. The local data goes first, and the settings are only read from memory after that, so
 * the call to Routable can't leave the keys behind however it ends. It's one short try: a failure never stops the
 * plugin being deleted, and {@see \Routable\Woo\Webhooks\EndpointManager::ensure()} reuses an endpoint it finds at this
 * site's URL.
 */
final class Uninstaller {

	/** The rows of the options table that are always removed. */
	private const TEMPORARY_PREFIXES = array( '_routable_lock_', '_transient_routable_notice_', '_transient_timeout_routable_notice_', '_transient_routable_status_', '_transient_timeout_routable_status_' );

	/**
	 * Not instantiable.
	 */
	private function __construct() {}

	/**
	 * Removes it all.
	 *
	 * @param HttpClient|null $http How requests are sent; null for the SDK's cURL client.
	 */
	public static function run( ?HttpClient $http = null ): void {
		$options = Options::load();

		self::remove_temporary();
		if ( $options->yes( Options::KEEP_DATA ) ) {
			self::forget_webhook( $options );
		} else {
			self::remove_data();
		}
		self::remove_webhook( $options, $http );
	}

	/**
	 * Removes the locks and transients.
	 */
	private static function remove_temporary(): void {
		global $wpdb;

		delete_transient( Plugin::WIZARD_TRANSIENT );
		foreach ( self::TEMPORARY_PREFIXES as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of the plugin's own rows.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		}
	}

	/**
	 * Removes the settings and the customer IDs.
	 */
	private static function remove_data(): void {
		global $wpdb;

		delete_option( Options::OPTION );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery -- One-off cleanup of the plugin's own rows.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( Customers::META_PREFIX ) . '%' ) );
	}

	/**
	 * Takes the webhook out of settings that stay.
	 *
	 * @param Options $options The settings.
	 */
	private static function forget_webhook( Options $options ): void {
		if ( '' !== $options->get( Options::WEBHOOK_ENDPOINT_ID ) || '' !== $options->get( Options::WEBHOOK_SECRET ) ) {
			$options->update(
				array(
					Options::WEBHOOK_ENDPOINT_ID => '',
					Options::WEBHOOK_SECRET      => '',
				)
			);
		}
	}

	/**
	 * Removes the webhook endpoint at Routable. Whatever happens, the plugin goes on being deleted.
	 *
	 * @param Options         $options The settings as they were.
	 * @param HttpClient|null $http    How requests are sent.
	 */
	private static function remove_webhook( Options $options, ?HttpClient $http ): void {
		$id = $options->get( Options::WEBHOOK_ENDPOINT_ID );
		if ( '' === $id ) {
			return;
		}
		try {
			( new ClientFactory( $options, $http ) )->one_try_client()->webhookEndpoints->delete( $id );
		} catch ( \Throwable $e ) {
			unset( $e ); // The API log has it, when it got that far.
		}
	}
}
