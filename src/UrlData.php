<?php

namespace Jacobv123\UrlData;

use ArrayAccess;
use Jacobv123\UrlData\Config\UrlDataConfig;
use Stringable;

class UrlData implements ArrayAccess, Stringable
{
    public function __construct(
        public array $data,
        public UrlDataConfig $config = new UrlDataConfig,
    ) {}

    public static function from(string $payload, UrlDataConfig $config = new UrlDataConfig): static
    {
        $data = Serializer::make($payload, $config)
            ->decode()
            ->decompress($config)
            ->toArray();

        return new self($data, $config);
    }

    public function data(?string $key = null, mixed $default = null): mixed
    {
        if (is_null($key)) {
            return $this->data;
        }

        return $this->data[$key] ?? $default;
    }

    public function toString(): string
    {
        return Serializer::fromArray($this->data, $this->config)
            ->compress($this->config)
            ->encode()
            ->get();
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->data[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->data[$offset] = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->data[$offset]);
    }
}
