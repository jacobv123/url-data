<?php

namespace Jacobv123\UrlData\Compression;

use Jacobv123\UrlData\Contracts\CompressionDriver;
use RuntimeException;

class GzipCompressionDriver implements CompressionDriver
{
    /** Marks raw deflate data, which omits the 18 byte gzip header and trailer. */
    public const DEFLATE_MARKER = "\x01";

    private const GZIP_MAGIC = "\x1f\x8b";

    public static function isGzip(string $data): bool
    {
        return str_starts_with($data, self::GZIP_MAGIC);
    }

    public static function isDeflate(string $data): bool
    {
        return str_starts_with($data, self::DEFLATE_MARKER);
    }

    public static function isAvailable(): bool
    {
        return function_exists('gzdeflate') && function_exists('gzinflate') && function_exists('gzdecode');
    }

    public function compress(string $data, int $level): string
    {
        if (! function_exists('gzdeflate')) {
            throw new RuntimeException('The gzip compression extension is unavailable.');
        }

        $compressed = gzdeflate($data, $level);

        if ($compressed === false) {
            throw new RuntimeException('Failed to compress data with the gzip driver.');
        }

        return self::DEFLATE_MARKER.$compressed;
    }

    public function decompress(string $data): string
    {
        if (! self::isAvailable()) {
            throw new RuntimeException('The gzip decompression extension is unavailable.');
        }

        // Payloads without the deflate marker are legacy full gzip streams.
        $decompressed = str_starts_with($data, self::DEFLATE_MARKER)
            ? gzinflate(substr($data, 1))
            : gzdecode($data);

        if ($decompressed === false) {
            throw new RuntimeException('Failed to decompress data with the gzip driver.');
        }

        return $decompressed;
    }
}
