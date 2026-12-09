<?php

namespace Jacobv123\UrlData;

/**
 * The result of decoding a payload.
 */
final readonly class Payload
{
    public function __construct(
        public array $data,
        public ?int $expiresAt = null,
    ) {}
}
