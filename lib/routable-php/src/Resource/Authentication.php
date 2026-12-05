<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\AuthenticationFlow;
use Routable\Enum\AuthenticationResult;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * 3-D Secure on an attempt, when the acquirer ran it.
 */
final class Authentication
{
    /**
     * @param AuthenticationFlow   $flow   Challenge (the customer used the bank's page) or frictionless.
     * @param AuthenticationResult $result How it ended.
     * @param array<string, mixed> $raw    The object as the API sent it.
     */
    public function __construct(
        public readonly AuthenticationFlow $flow,
        public readonly AuthenticationResult $result,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function fromArray(array $data): self
    {
        return new self(
            flow: Data::enum($data, 'flow', AuthenticationFlow::class),
            result: Data::enum($data, 'result', AuthenticationResult::class),
            raw: $data,
        );
    }
}
