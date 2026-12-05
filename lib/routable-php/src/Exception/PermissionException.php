<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * `permission_error` (403): the key lacks the operation's permission (`permission_denied`), the account is
 * restricted (`account_restricted`), or the caller's IP isn't on the account's allowlist (`ip_not_allowed`).
 */
final class PermissionException extends ApiException {}
