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
    /** Marks data that was left uncompressed because compression would not make it smaller. */
    private const STORED_MARKER = "\x00";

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
        $compressed = $this->compressionDriver($config->compressionDriver)->compress(
            $this->data,
            $config->compressionLevel,
        );

        $this->data = strlen($compressed) <= strlen($this->data)
            ? $compressed
            : self::STORED_MARKER.$this->data;

        return $this;
    }

    public function decompress(?UrlDataConfig $config = null): self
    {
        if (str_starts_with($this->data, self::STORED_MARKER)) {
            $this->data = substr($this->data, 1);

            return $this;
        }

        $config = $config ?? $this->config;
        $driver = strtolower(trim((string) $config->compressionDriver));
        $compressionDriver = match ($driver) {
            '', 'zstd' => GzipCompressionDriver::isGzip($this->data) || GzipCompressionDriver::isDeflate($this->data)
                ? new GzipCompressionDriver
                : new ZstdCompressionDriver,
            default => $this->compressionDriver($driver),
        };

        $this->data = $compressionDriver->decompress($this->data);

        return $this;
    }

    public function encode(): self
    {
        $this->data = rtrim(strtr(base64_encode($this->data), '+/', '-_'), '=');

        return $this;
    }

    public function decode(): self
    {
        // Legacy payloads were percent-encoded standard base64.
        $data = str_contains($this->data, '%') ? urldecode($this->data) : $this->data;

        $this->data = base64_decode(strtr($data, '-_', '+/'));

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
