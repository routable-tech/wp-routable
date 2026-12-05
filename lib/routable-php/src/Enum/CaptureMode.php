<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * When an approved payment is captured.
 */
enum CaptureMode: string implements ApiEnum
{
    use UnknownFallback;

    /** Captured on approval. The default. */
    case Automatic = 'automatic';
    /** Authorized only: waits in `requires_capture` for a capture or cancel. */
    case Manual = 'manual';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
