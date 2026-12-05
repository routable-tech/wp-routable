<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * Marker for every exception the SDK throws.
 *
 * Catch this to handle anything that went wrong with a Routable call in one place:
 *
 * ```php
 * try {
 *     $payment = $routable->payments->create([...]);
 * } catch (\Routable\Exception\RoutableException $e) {
 *     // API errors, network errors, bad responses and invalid arguments.
 * }
 * ```
 *
 * The concrete classes:
 * - {@see ApiException} and its subclasses: the API answered with an error.
 * - {@see TransportException}: no HTTP response was received (DNS, TLS, timeout, connection reset).
 * - {@see UnexpectedValueException}: the API answered 2xx with a body the SDK can't read.
 * - {@see InvalidArgumentException}: the SDK was called wrongly (bad option, empty ID); nothing was sent.
 * - `SignatureVerificationException`: a webhook's signature didn't verify.
 */
interface RoutableException extends \Throwable {}
