<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\Mode;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * The account your secret key belongs to, from {@see \Routable\Service\AccountService::retrieve()}.
 */
final class Account
{
    public const OBJECT = 'account';

    /**
     * @param string               $id       `acct_…`.
     * @param string               $name     The name the account trades under: its display name (Settings → Business).
     * @param Mode                 $mode     The account's checkout mode, set by its plan.
     * @param bool                 $livemode True in production, false in the sandbox.
     * @param array<string, mixed> $raw      The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly Mode $mode,
        public readonly bool $livemode,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `Account` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            name: Data::string($data, 'name'),
            mode: Data::enum($data, 'mode', Mode::class),
            livemode: Data::bool($data, 'livemode'),
            raw: $data,
        );
    }
}
