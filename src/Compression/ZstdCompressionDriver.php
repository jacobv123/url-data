<?php

namespace Jacobv123\UrlData\Compression;

use Jacobv123\UrlData\Contracts\CompressionDriver;
use Jacobv123\UrlData\Exceptions\DriverUnavailableException;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\PayloadTooLargeException;
use Jacobv123\UrlData\Exceptions\SerializationException;

/**
 * Zstandard compression. The 4 byte frame magic number is omitted from compressed data and restored
 * when decompressing, so the output is not a standalone zstd file.
 */
class ZstdCompressionDriver implements CompressionDriver
{
    public const MAGIC = "\x28\xb5\x2f\xfd";

    public static function isAvailable(): bool
    {
        return function_exists('zstd_compress') && function_exists('zstd_uncompress')
            && function_exists('zstd_compress_dict') && function_exists('zstd_uncompress_dict');
    }

    public function compress(string $data, int $level = 9, ?string $dictionary = null): string
    {
        $this->ensureAvailable();

        $level = max(1, min(22, $level));
        $compressed = $dictionary === null
            ? zstd_compress($data, $level)
            : zstd_compress_dict($data, $dictionary, $level);

        if (! is_string($compressed) || ! str_starts_with($compressed, self::MAGIC)) {
            throw new SerializationException('Failed to compress data with the zstd driver.');
        }

        return substr($compressed, strlen(self::MAGIC));
    }

    public function decompress(string $data, int $maxLength, ?string $dictionary = null): string
    {
        $this->ensureAvailable();

        $size = self::frameContentSize($data);

        if ($size === null) {
            throw new InvalidPayloadException('The zstd frame does not declare its decompressed size.');
        }

        if ($size > $maxLength) {
            throw new PayloadTooLargeException("The decompressed payload exceeds the limit of {$maxLength} bytes.");
        }

        $frame = self::MAGIC.$data;
        $decompressed = $dictionary === null
            ? @zstd_uncompress($frame)
            : @zstd_uncompress_dict($frame, $dictionary);

        if (! is_string($decompressed)) {
            throw new InvalidPayloadException('Failed to decompress data with the zstd driver.');
        }

        return $decompressed;
    }

    /**
     * Reads the decompressed size from a frame header (without its magic number), if the frame declares one.
     */
    public static function frameContentSize(string $data): ?int
    {
        if ($data === '') {
            return null;
        }

        $descriptor = ord($data[0]);
        $sizeFlag = $descriptor >> 6;
        $singleSegment = ($descriptor >> 5) & 1;
        $dictionaryIdLength = [0, 1, 2, 4][$descriptor & 0b11];

        $sizeLength = match ($sizeFlag) {
            0 => $singleSegment,
            1 => 2,
            2 => 4,
            3 => 8,
        };

        if ($sizeLength === 0) {
            return null;
        }

        $offset = 1 + (1 - $singleSegment) + $dictionaryIdLength;
        $raw = substr($data, $offset, $sizeLength);

        if (strlen($raw) !== $sizeLength) {
            return null;
        }

        return match ($sizeLength) {
            1 => ord($raw),
            2 => unpack('v', $raw)[1] + 256,
            4 => unpack('V', $raw)[1],
            // A 64-bit value above PHP_INT_MAX unpacks as a negative number.
            8 => (unpack('P', $raw)[1] < 0) ? PHP_INT_MAX : unpack('P', $raw)[1],
        };
    }

    private function ensureAvailable(): void
    {
        if (! self::isAvailable()) {
            throw new DriverUnavailableException('The zstd compression extension is unavailable.');
        }
    }
}
