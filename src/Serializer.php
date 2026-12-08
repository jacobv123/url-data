<?php

namespace Jacobv123\UrlData;

use Jacobv123\UrlData\Compression\GzipCompressionDriver;
use Jacobv123\UrlData\Compression\ZstdCompressionDriver;
use Jacobv123\UrlData\Config\UrlDataConfig;
use Jacobv123\UrlData\Contracts\CompressionDriver;
use Jacobv123\UrlData\Contracts\SerializationDriver;
use Jacobv123\UrlData\Encoding\Base64Url;
use Jacobv123\UrlData\Enums\CompressionAlgorithm;
use Jacobv123\UrlData\Enums\SerializationFormat;
use Jacobv123\UrlData\Exceptions\DriverUnavailableException;
use Jacobv123\UrlData\Exceptions\ExpiredPayloadException;
use Jacobv123\UrlData\Exceptions\InvalidConfigurationException;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\InvalidSignatureException;
use Jacobv123\UrlData\Exceptions\PayloadTooLargeException;
use Jacobv123\UrlData\Exceptions\UrlDataException;
use Jacobv123\UrlData\Serialization\JsonSerializationDriver;
use Jacobv123\UrlData\Serialization\MsgpackSerializationDriver;
use Jacobv123\UrlData\Support\Header;
use Throwable;

/**
 * Turns arrays into compact, URL-safe strings and back.
 *
 * An encoded payload is the base64url form of:
 *
 *   header (1 byte) | expiry (4 bytes, optional) | body | signature (16 bytes, optional)
 *
 * The header records how the body was serialized and compressed, so a payload can be decoded
 * without knowing how it was encoded.
 */
class Serializer
{
    private const SIGNATURE_LENGTH = 16;

    public function __construct(public readonly UrlDataConfig $config = new UrlDataConfig) {}

    /**
     * @param  int|null  $expiresAt  Unix timestamp after which the payload is rejected.
     *
     * @throws UrlDataException
     */
    public function encode(array $data, ?int $expiresAt = null): string
    {
        if ($expiresAt !== null && ($expiresAt < 0 || $expiresAt > 0xFFFFFFFF)) {
            throw new InvalidConfigurationException('The expiry must be a Unix timestamp between 0 and 4294967295.');
        }

        $format = $this->config->serialization();
        $serialized = $this->serializationDriver($format)->serialize($data);
        [$algorithm, $body] = $this->compress($serialized);

        $header = new Header(
            $algorithm,
            $format,
            signed: $this->config->signingKey !== null,
            expires: $expiresAt !== null,
            dictionary: $algorithm !== CompressionAlgorithm::None && $this->config->dictionary !== null,
        );

        $binary = $header->toByte().($expiresAt !== null ? pack('N', $expiresAt) : '').$body;

        if ($this->config->signingKey !== null) {
            $binary .= $this->sign($binary, $this->config->signingKey);
        }

        $encoded = Base64Url::encode($binary);

        if ($this->config->maxLength !== null && strlen($encoded) > $this->config->maxLength) {
            throw new PayloadTooLargeException(sprintf(
                'The encoded payload is %d characters long, which exceeds the limit of %d.',
                strlen($encoded),
                $this->config->maxLength,
            ));
        }

        return $encoded;
    }

    /**
     * @throws UrlDataException
     */
    public function decode(string $payload): Payload
    {
        $maxLength = $this->config->maxLength;

        if ($maxLength !== null && strlen($payload) > $maxLength) {
            throw new PayloadTooLargeException("The payload exceeds the limit of {$maxLength} characters.");
        }

        $binary = Base64Url::decode($payload);

        if ($binary === '') {
            throw new InvalidPayloadException('The payload is empty.');
        }

        $legacy = $this->legacyAlgorithm($binary);

        return $legacy !== null
            ? $this->decodeLegacy($binary, $legacy)
            : $this->decodeCurrent($binary);
    }

    private function decodeCurrent(string $binary): Payload
    {
        $header = Header::fromByte($binary[0]);
        $key = $this->config->signingKey;

        if ($key !== null && ! $header->signed) {
            throw new InvalidSignatureException('The payload is not signed.');
        }

        if ($header->signed) {
            if ($key === null) {
                throw new InvalidSignatureException('The payload is signed, but no signing key is configured.');
            }

            if (strlen($binary) < 1 + self::SIGNATURE_LENGTH) {
                throw new InvalidPayloadException('The payload is truncated.');
            }

            $signature = substr($binary, -self::SIGNATURE_LENGTH);
            $binary = substr($binary, 0, -self::SIGNATURE_LENGTH);

            if (! hash_equals($this->sign($binary, $key), $signature)) {
                throw new InvalidSignatureException('The payload signature is invalid.');
            }
        }

        $offset = 1;
        $expiresAt = null;

        if ($header->expires) {
            if (strlen($binary) < 5) {
                throw new InvalidPayloadException('The payload is truncated.');
            }

            $expiresAt = unpack('N', $binary, 1)[1];
            $offset = 5;

            if (time() > $expiresAt) {
                throw new ExpiredPayloadException('The payload has expired.');
            }
        }

        if ($header->dictionary && $this->config->dictionary === null) {
            throw new InvalidPayloadException('The payload was compressed with a dictionary, but none is configured.');
        }

        $data = $this->unpack(
            (string) substr($binary, $offset),
            $header->compression,
            $header->serialization,
            $header->dictionary ? $this->config->dictionary : null,
        );

        return new Payload($data, $expiresAt);
    }

    /**
     * Payloads from earlier versions are a bare gzip or zstd stream with no header.
     */
    private function decodeLegacy(string $binary, CompressionAlgorithm $algorithm): Payload
    {
        if ($this->config->signingKey !== null) {
            throw new InvalidSignatureException('The payload is not signed.');
        }

        $body = $algorithm === CompressionAlgorithm::Zstd
            ? substr($binary, strlen(ZstdCompressionDriver::MAGIC))
            : $binary;

        return new Payload($this->unpack($body, $algorithm, $this->config->serialization(), null));
    }

    private function legacyAlgorithm(string $binary): ?CompressionAlgorithm
    {
        return match (true) {
            str_starts_with($binary, GzipCompressionDriver::MAGIC) => CompressionAlgorithm::Gzip,
            str_starts_with($binary, ZstdCompressionDriver::MAGIC) => CompressionAlgorithm::Zstd,
            default => null,
        };
    }

    private function unpack(string $body, CompressionAlgorithm $algorithm, SerializationFormat $format, ?string $dictionary): array
    {
        $maxLength = $this->config->maxDecompressedLength;

        $serialized = $algorithm === CompressionAlgorithm::None
            ? $body
            : $this->compressionDriver($algorithm)->decompress($body, $maxLength, $dictionary);

        if (strlen($serialized) > $maxLength) {
            throw new PayloadTooLargeException("The decompressed payload exceeds the limit of {$maxLength} bytes.");
        }

        try {
            return $this->serializationDriver($format)->unserialize($serialized);
        } catch (UrlDataException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new InvalidPayloadException('The payload could not be unserialized.', previous: $exception);
        }
    }

    /**
     * Returns the algorithm that produced the smallest output, which is no compression at all
     * when compressing would not make the data smaller.
     *
     * @return array{CompressionAlgorithm, string}
     */
    private function compress(string $data): array
    {
        $best = [CompressionAlgorithm::None, $data];

        foreach ($this->compressionCandidates() as $algorithm) {
            $compressed = $this->compressionDriver($algorithm)->compress(
                $data,
                $this->config->compressionLevel,
                $this->config->dictionary,
            );

            if (strlen($compressed) < strlen($best[1])) {
                $best = [$algorithm, $compressed];
            }
        }

        return $best;
    }

    /**
     * @return list<CompressionAlgorithm>
     */
    private function compressionCandidates(): array
    {
        $configured = $this->config->compression();

        return match (true) {
            $configured === null => array_values(array_filter(
                [CompressionAlgorithm::Gzip, CompressionAlgorithm::Zstd],
                fn (CompressionAlgorithm $algorithm) => $this->compressionDriverClass($algorithm)::isAvailable(),
            )),
            $configured === CompressionAlgorithm::None => [],
            $configured === CompressionAlgorithm::Zstd && ! ZstdCompressionDriver::isAvailable() => [CompressionAlgorithm::Gzip],
            default => [$configured],
        };
    }

    /**
     * @return class-string<CompressionDriver>
     */
    private function compressionDriverClass(CompressionAlgorithm $algorithm): string
    {
        return match ($algorithm) {
            CompressionAlgorithm::Gzip => GzipCompressionDriver::class,
            CompressionAlgorithm::Zstd => ZstdCompressionDriver::class,
            CompressionAlgorithm::None => throw new DriverUnavailableException('There is no driver for uncompressed data.'),
        };
    }

    private function compressionDriver(CompressionAlgorithm $algorithm): CompressionDriver
    {
        return new ($this->compressionDriverClass($algorithm));
    }

    private function serializationDriver(SerializationFormat $format): SerializationDriver
    {
        return match ($format) {
            SerializationFormat::Json => new JsonSerializationDriver,
            SerializationFormat::Msgpack => new MsgpackSerializationDriver($this->config->allowedClasses),
        };
    }

    private function sign(string $data, string $key): string
    {
        return substr(hash_hmac('sha256', $data, $key, true), 0, self::SIGNATURE_LENGTH);
    }
}
