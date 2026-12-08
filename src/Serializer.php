<?php

namespace Jacobv123\UrlData;

use InvalidArgumentException;
use Jacobv123\UrlData\Compression\GzipCompressionDriver;
use Jacobv123\UrlData\Compression\ZstdCompressionDriver;
use Jacobv123\UrlData\Config\UrlDataConfig;
use Jacobv123\UrlData\Contracts\CompressionDriver;
use Jacobv123\UrlData\Contracts\SerializationDriver;
use Jacobv123\UrlData\Serialization\JsonSerializationDriver;
use Jacobv123\UrlData\Serialization\MsgpackSerializationDriver;
use JsonException;
use RuntimeException;

class Serializer
{
    public function __construct(
        public string $data,
        public UrlDataConfig $config = new UrlDataConfig,
    ) {}

    public static function make(string $data, UrlDataConfig $config = new UrlDataConfig): static
    {
        return new self($data, $config);
    }

    /**
     * @throws JsonException
     */
    public static function fromArray(array $payload, UrlDataConfig $config = new UrlDataConfig): self
    {
        return new self(self::serializationDriver($config->serializationDriver)->serialize($payload), $config);
    }

    public function compress(?UrlDataConfig $config = null): self
    {
        $config = $config ?? $this->config;
        $this->data = $this->compressionDriver($config->compressionDriver)->compress(
            $this->data,
            $config->compressionLevel,
        );

        return $this;
    }

    public function decompress(?UrlDataConfig $config = null): self
    {
        $config = $config ?? $this->config;
        $driver = strtolower(trim((string) $config->compressionDriver));
        $compressionDriver = match ($driver) {
            '', 'zstd' => str_starts_with($this->data, "\x1f\x8b")
                ? new GzipCompressionDriver
                : new ZstdCompressionDriver,
            default => $this->compressionDriver($driver),
        };

        $this->data = $compressionDriver->decompress($this->data);

        return $this;
    }

    public function encode(): self
    {
        $this->data = urlencode(base64_encode($this->data));

        return $this;
    }

    public function decode(): self
    {
        $this->data = base64_decode(urldecode($this->data));

        return $this;
    }

    public function get(): string
    {
        return $this->data;
    }

    public function toArray(): array
    {
        return $this->serializationDriver($this->config->serializationDriver)->unserialize($this->data);
    }

    private function compressionDriver(?string $driver): CompressionDriver
    {
        $driver = strtolower(trim((string) $driver));

        if ($driver === '') {
            $driver = ZstdCompressionDriver::isAvailable() ? 'zstd' : 'gzip';
        }

        if ($driver === 'zstd') {
            if (ZstdCompressionDriver::isAvailable()) {
                return new ZstdCompressionDriver;
            }

            if (GzipCompressionDriver::isAvailable()) {
                return new GzipCompressionDriver;
            }

            throw new RuntimeException('No supported compression extension is available.');
        }

        if ($driver === 'gzip') {
            if (GzipCompressionDriver::isAvailable()) {
                return new GzipCompressionDriver;
            }

            throw new RuntimeException('The gzip compression extension is unavailable.');
        }

        throw new InvalidArgumentException("Unsupported compression driver [{$driver}].");
    }

    private static function serializationDriver(string $driver): SerializationDriver
    {
        return match (strtolower(trim($driver))) {
            'json' => new JsonSerializationDriver,
            'msgpack' => new MsgpackSerializationDriver,
            default => throw new InvalidArgumentException("Unsupported serialization driver [{$driver}]."),
        };
    }
}
