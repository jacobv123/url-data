<?php

namespace Jacobv123\UrlData\Compression;

use Jacobv123\UrlData\Contracts\CompressionDriver;
use RuntimeException;

class ZstdCompressionDriver implements CompressionDriver
{
    public static function isAvailable(): bool
    {
        return function_exists('zstd_compress') && function_exists('zstd_uncompress');
    }

    public function compress(string $data, int $level): string
    {
        if (! function_exists('zstd_compress')) {
            throw new RuntimeException('The zstd compression extension is unavailable.');
        }

        $compressed = zstd_compress($data, $level);

        if ($compressed === false) {
            throw new RuntimeException('Failed to compress data with the zstd driver.');
        }

        return $compressed;
    }

    public function decompress(string $data): string
    {
        if (! function_exists('zstd_uncompress')) {
            throw new RuntimeException('The zstd decompression extension is unavailable.');
        }

        $decompressed = zstd_uncompress($data);

        if ($decompressed === false) {
            throw new RuntimeException('Failed to decompress data with the zstd driver.');
        }

        return $decompressed;
    }
}
