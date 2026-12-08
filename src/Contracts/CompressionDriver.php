<?php

namespace Jacobv123\UrlData\Contracts;

interface CompressionDriver
{
    public static function isAvailable(): bool;

    public function compress(string $data, int $level): string;

    public function decompress(string $data): string;
}
