<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Exception\ApiException;
use Routable\Exception\AuthenticationException;
use Routable\Exception\PermissionException;
use Routable\Exception\RateLimitException;
use Routable\Exception\TransportException;
use Routable\Exception\UnexpectedValueException;
use Routable\Resource\Account;

/**
 * The account your secret key belongs to: how to check a key works, and which account and mode it's for.
 *
 * Reached as `$routable->account`. Any working key may call it, whatever its permissions, and a suspended account's
 * key too.
 *
 * Every method can also throw {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class AccountService extends AbstractService
{
    /**
     * Retrieves the key's account (`GET /account`).
     *
     * ```php
     * $account = $routable->account->retrieve();
     * if ($account->mode === \Routable\Enum\Mode::Lite) { ... }
     * ```
     *
     * @throws AuthenticationException The key doesn't work; `errorCode` says why (`api_key_invalid`,
     *                                 `api_key_revoked`, `api_key_expired`, `wrong_environment`).
     * @throws PermissionException     The account is restricted, or this address is outside its API allowlist.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     */
    public function retrieve(): Account
    {
        return Account::fromArray($this->request('GET', '/account'));
    }
}
