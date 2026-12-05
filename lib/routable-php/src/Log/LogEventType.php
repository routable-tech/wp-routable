<?php

declare(strict_types=1);

namespace Routable\Log;

/**
 * Which moment of an API call a {@see LogEvent} describes.
 */
enum LogEventType: string
{
    /** An attempt is about to be sent. */
    case Request = 'request';

    /** An attempt was answered with a 2xx. */
    case Response = 'response';

    /** An attempt failed: an error status, no response at all, or a 2xx that can't be read. */
    case Error = 'error';
}
