<?php

namespace Jacobv123\UrlData\Compression;

use Jacobv123\UrlData\Contracts\CompressionDriver;
use RuntimeException;

class GzipCompressionDriver implements CompressionDriver
{
    public static function isAvailable(): bool
    {
        return function_exists('gzencode') && function_exists('gzdecode');
    }

    public function compress(string $data, int $level): string
    {
        if (! function_exists('gzencode')) {
            throw new RuntimeException('The gzip compression extension is unavailable.');
        }

        $compressed = gzencode($data, $level);

        if ($compressed === false) {
            throw new RuntimeException('Failed to compress data with the gzip driver.');
        }

        return $compressed;
    }

    public function decompress(string $data): string
    {
        if (! function_exists('gzdecode')) {
            throw new RuntimeException('The gzip decompression extension is unavailable.');
        }

        $decompressed = gzdecode($data);

        if ($decompressed === false) {
            throw new RuntimeException('Failed to decompress data with the gzip driver.');
        }

        return $decompressed;
    }
}
