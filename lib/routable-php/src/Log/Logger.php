<?php

declare(strict_types=1);

namespace Routable\Log;

/**
 * Receives what the client does, through the `logger` option of {@see \Routable\RoutableClient}.
 *
 * Called on every attempt of every API call, retries included. It runs inline, so keep it quick. Anything it throws
 * is ignored: a logger can't change a call's result.
 */
interface Logger
{
    public function log(LogEvent $event): void;
}
