<?php

namespace Jacobv123\UrlData\Config;

readonly class UrlDataConfig
{
    public function __construct(
        public ?string $compressionDriver = null,
        public int $compressionLevel = 9,
        public string $serializationDriver = 'json',
    ) {}
}
