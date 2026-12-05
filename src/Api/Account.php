<?php
/**
 * GET /v1/account, through the SDK's public account service.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Api;

use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\RoutableClient;

/**
 * The one place that knows how the account is fetched: `$client->account->retrieve()` mapped to
 * {@see AccountInfo} (id, name, mode, livemode). The client comes from {@see ClientFactory}.
 */
final class Account {

	/**
	 * Builds it.
	 *
	 * @param RoutableClient $client A client for the key being used or checked.
	 */
	public function __construct( private readonly RoutableClient $client ) {}

	/**
	 * Fetches the account the key belongs to.
	 *
	 * @throws RoutableException          The SDK's errors (bad key: AuthenticationException; no answer: TransportException).
	 * @throws \UnexpectedValueException An answer that isn't an account, or of a mode this plugin doesn't know.
	 */
	public function retrieve(): AccountInfo {
		$account = $this->client->account->retrieve();

		return AccountInfo::from_array(
			array(
				'object'   => 'account',
				'id'       => $account->id,
				'name'     => $account->name,
				'mode'     => $account->mode->value,
				'livemode' => $account->livemode,
			)
		);
	}

	/**
	 * Hides the key from debug output.
	 *
	 * @return array<string, string>
	 */
	public function __debugInfo(): array {
		return array( 'base_url' => $this->client->baseUrl() );
	}
}
