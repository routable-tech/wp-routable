<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Http\Response;

/**
 * A file the API answered with instead of JSON, e.g. a checkout brand's logo: its bytes, untouched, and their
 * media type.
 *
 * ```php
 * $logo = $routable->checkoutBrands->retrieveLogo('cb_…', LogoVariant::Light);
 * file_put_contents('logo.png', $logo->content);
 * ```
 *
 * `var_dump()`/`print_r()` show the media type and size, not the bytes.
 */
final class File
{
    /** The media type when the API sends none. */
    public const DEFAULT_CONTENT_TYPE = 'application/octet-stream';

    /**
     * @param string $contentType The answer's `Content-Type` as sent, parameters included (e.g. `image/png`).
     * @param string $content     The bytes.
     */
    public function __construct(
        public readonly string $contentType,
        public readonly string $content,
    ) {}

    /**
     * @internal
     */
    public static function fromResponse(Response $response): self
    {
        return new self($response->header('Content-Type') ?? self::DEFAULT_CONTENT_TYPE, $response->body);
    }

    /**
     * Size in bytes.
     */
    public function size(): int
    {
        return \strlen($this->content);
    }

    /**
     * The media type and size, without the bytes.
     *
     * @return array{contentType: string, size: int}
     */
    public function __debugInfo(): array
    {
        return ['contentType' => $this->contentType, 'size' => $this->size()];
    }
}
