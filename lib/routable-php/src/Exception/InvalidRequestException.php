<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * `invalid_request_error`: the request was malformed (400) or a field is invalid (422), or a feature isn't
 * available yet (501). `errorCode` says how and `param` names the field. Fix the request; retrying won't help.
 */
final class InvalidRequestException extends ApiException {}
