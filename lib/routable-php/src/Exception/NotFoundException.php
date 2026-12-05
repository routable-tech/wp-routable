<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * `not_found_error` (404): no such object in this account and environment. `param` names the reference at fault
 * when it was in the request body (`routing_profile`, `customer.id`, …).
 */
final class NotFoundException extends ApiException {}
