<?php

namespace Jacobv123\UrlData\Compression;

use Jacobv123\UrlData\Contracts\CompressionDriver;
use Jacobv123\UrlData\Exceptions\DriverUnavailableException;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\PayloadTooLargeException;
use Jacobv123\UrlData\Exceptions\SerializationException;

/**
 * Raw deflate, which avoids the 18 byte header and trailer of a gzip stream.
 * Legacy gzip streams are still accepted when decompressing.
 */
class GzipCompressionDriver implements CompressionDriver
{
    public const MAGIC = "\x1f\x8b";

    /** Input is inflated in small chunks so the output size can be checked as it grows. */
    private const CHUNK_SIZE = 64;

    public static function isAvailable(): bool
    {
        return function_exists('deflate_init') && function_exists('inflate_init');
    }

    public function compress(string $data, int $level = 9, ?string $dictionary = null): string
    {
        $this->ensureAvailable();

        $options = ['level' => max(1, min(9, $level))];

        if ($dictionary !== null) {
            $options['dictionary'] = $dictionary;
        }

        $context = deflate_init(ZLIB_ENCODING_RAW, $options);
        $compressed = $context === false ? false : deflate_add($context, $data, ZLIB_FINISH);

        if ($compressed === false) {
            throw new SerializationException('Failed to compress data with the gzip driver.');
        }

        return $compressed;
    }

    public function decompress(string $data, int $maxLength, ?string $dictionary = null): string
    {
        $this->ensureAvailable();

        $isGzip = str_starts_with($data, self::MAGIC);
        $options = $dictionary !== null && ! $isGzip ? ['dictionary' => $dictionary] : [];
        $context = @inflate_init($isGzip ? ZLIB_ENCODING_GZIP : ZLIB_ENCODING_RAW, $options);

        if ($context === false) {
            throw new InvalidPayloadException('Failed to decompress data with the gzip driver.');
        }

        $output = '';
        $length = strlen($data);

        for ($offset = 0; $offset < $length || $offset === 0; $offset += self::CHUNK_SIZE) {
            $isLast = $offset + self::CHUNK_SIZE >= $length;
            $chunk = @inflate_add($context, substr($data, $offset, self::CHUNK_SIZE), $isLast ? ZLIB_FINISH : ZLIB_NO_FLUSH);

            if ($chunk === false) {
                throw new InvalidPayloadException('Failed to decompress data with the gzip driver.');
            }

            $output .= $chunk;

            if (strlen($output) > $maxLength) {
                throw new PayloadTooLargeException("The decompressed payload exceeds the limit of {$maxLength} bytes.");
            }
        }

        if (inflate_get_status($context) !== ZLIB_STREAM_END) {
            throw new InvalidPayloadException('The compressed payload is truncated.');
        }

        return $output;
    }

    private function ensureAvailable(): void
    {
        if (! self::isAvailable()) {
            throw new DriverUnavailableException('The zlib extension is unavailable.');
        }
    }
}
