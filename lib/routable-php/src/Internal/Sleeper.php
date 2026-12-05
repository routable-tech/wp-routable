<?php

declare(strict_types=1);

namespace Routable\Internal;

/**
 * Waits between retries. Swapped out in tests so they never sleep.
 *
 * @internal
 */
interface Sleeper
{
    public function sleep(float $seconds): void;
}
