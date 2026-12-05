<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Exception\ApiException;
use Routable\Exception\AuthenticationException;
use Routable\Exception\InvalidArgumentException;
use Routable\Exception\NotFoundException;
use Routable\Exception\PermissionException;
use Routable\Exception\RateLimitException;
use Routable\Exception\TransportException;
use Routable\Exception\UnexpectedValueException;
use Routable\Resource\Card;

/**
 * Cards: vaulted cards by token, whether saved to a customer or kept for one payment.
 *
 * Reached as `$routable->cards`. Needs a key with `vault:read` to retrieve and `customers:write` to delete. For a
 * customer's saved cards, see {@see CustomerService::listCards()}.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class CardService extends AbstractService
{
    /**
     * Retrieves a vaulted card's summary, never its number (`GET /cards/{card_token}`).
     *
     * @param string $cardToken `tok_…`.
     *
     * @throws NotFoundException No such card in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty token; nothing was sent.
     */
    public function retrieve(string $cardToken): Card
    {
        return Card::fromArray($this->request('GET', '/cards/' . self::segment($cardToken, 'cardToken')));
    }

    /**
     * Permanently deletes a card from the vault (`DELETE /cards/{card_token}`). A customer's saved card is also
     * removed from the customer. Irreversible.
     *
     * @param string $cardToken `tok_…`.
     *
     * @throws NotFoundException No such card (or already deleted).
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty token; nothing was sent.
     */
    public function delete(string $cardToken): void
    {
        $this->request('DELETE', '/cards/' . self::segment($cardToken, 'cardToken'));
    }
}
