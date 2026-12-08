<?php

namespace Jacobv123\UrlData\Config;

use Jacobv123\UrlData\Enums\CompressionAlgorithm;
use Jacobv123\UrlData\Enums\SerializationFormat;
use Jacobv123\UrlData\Exceptions\InvalidConfigurationException;

readonly class UrlDataConfig
{
    /**
     * @param  CompressionAlgorithm|string|null  $compressionDriver  `null`/`auto` (smallest result), `none`, `gzip` or `zstd`.
     * @param  int  $compressionLevel  Clamped to the range supported by the chosen algorithm (gzip 1-9, zstd 1-22).
     * @param  SerializationFormat|string  $serializationDriver  `json` or `msgpack`.
     * @param  string|null  $signingKey  Signs payloads (HMAC) and rejects unsigned or tampered ones when decoding.
     * @param  string|null  $dictionary  A shared string of common keys/values that improves compression of small payloads. Encoder and decoder must use the same dictionary.
     * @param  int|null  $maxLength  Maximum length of an encoded payload, applied when encoding and decoding.
     * @param  int  $maxDecompressedLength  Maximum size of the decompressed data, which guards against decompression bombs.
     * @param  list<class-string>  $allowedClasses  Classes the `msgpack` driver may restore from untrusted input. Enums are always restored.
     */
    public function __construct(
        public CompressionAlgorithm|string|null $compressionDriver = null,
        public int $compressionLevel = 9,
        public SerializationFormat|string $serializationDriver = 'json',
        public ?string $signingKey = null,
        public ?string $dictionary = null,
        public ?int $maxLength = null,
        public int $maxDecompressedLength = 1_048_576,
        public array $allowedClasses = [],
    ) {
        CompressionAlgorithm::resolve($compressionDriver);
        SerializationFormat::resolve($serializationDriver);

        if ($signingKey === '' || $dictionary === '') {
            throw new InvalidConfigurationException('The signing key and dictionary must not be empty strings.');
        }

        if ($maxLength !== null && $maxLength < 1) {
            throw new InvalidConfigurationException('The maximum payload length must be at least 1.');
        }

        if ($maxDecompressedLength < 1) {
            throw new InvalidConfigurationException('The maximum decompressed length must be at least 1.');
        }
    }

    /**
     * The configured compression algorithm, or null to pick the smallest result.
     */
    public function compression(): ?CompressionAlgorithm
    {
        return CompressionAlgorithm::resolve($this->compressionDriver);
    }

    public function serialization(): SerializationFormat
    {
        return SerializationFormat::resolve($this->serializationDriver);
    }
}
