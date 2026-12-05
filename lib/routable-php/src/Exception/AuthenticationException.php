<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * `authentication_error` (401): the secret key is missing, invalid, revoked or expired, or a sandbox key was used
 * in production (`wrong_environment`).
 */
final class AuthenticationException extends ApiException {}
