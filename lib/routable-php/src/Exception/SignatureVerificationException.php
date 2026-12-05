<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * A webhook request failed signature verification: treat it as forged and answer 400.
 *
 * Thrown by {@see \Routable\Webhook::verifySignature()} and {@see \Routable\Webhook::constructEvent()}.
 * `$reason` is one of the constants below, stable for logging and branching; the message is for humans and may
 * change. Messages never contain the secret or the expected signature.
 *
 * A payload that is signed correctly but isn't a valid event is NOT this exception: `constructEvent()` throws a
 * plain `\UnexpectedValueException` for that (the request is authentic; the body is the problem).
 */
final class SignatureVerificationException extends \UnexpectedValueException implements RoutableException
{
    /** The Webhook-Signature header is missing or blank. */
    public const MISSING_HEADER = 'missing_header';

    /** The header isn't a comma-separated list of key=value pairs, has an empty v1, or has two timestamps. */
    public const MALFORMED_HEADER = 'malformed_header';

    /** The header has no `t=` timestamp. */
    public const MISSING_TIMESTAMP = 'missing_timestamp';

    /** The `t=` value isn't a whole number of Unix seconds. */
    public const INVALID_TIMESTAMP = 'invalid_timestamp';

    /** The header has no `v1=` signature (other schemes are ignored). */
    public const MISSING_SIGNATURE = 'missing_signature';

    /** No `v1` signature matches any of the secrets: wrong secret, tampered body, or a forged request. */
    public const NO_MATCHING_SIGNATURE = 'no_matching_signature';

    /** The signature is valid but older than the tolerance: possibly a replay. */
    public const TIMESTAMP_TOO_OLD = 'timestamp_too_old';

    /** The signature is valid but its timestamp is further in the future than the tolerance: check your clock. */
    public const TIMESTAMP_IN_FUTURE = 'timestamp_in_future';

    /** No secret was given, or a list of secrets holds an empty or non-string value (a configuration error). */
    public const EMPTY_SECRET = 'empty_secret';

    /** The request body is empty (often a framework that already consumed or parsed the body). */
    public const EMPTY_PAYLOAD = 'empty_payload';

    /**
     * @param string $reason one of this class's constants
     */
    public function __construct(string $message, public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
