<?php

namespace Jacobv123\UrlData;

use ArrayAccess;
use ArrayIterator;
use Countable;
use DateTimeInterface;
use IteratorAggregate;
use Jacobv123\UrlData\Config\UrlDataConfig;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\UrlDataException;
use Stringable;
use Traversable;

/**
 * An array that can be turned into a compact string for use in a URL, and back.
 *
 * @implements ArrayAccess<array-key, mixed>
 * @implements IteratorAggregate<array-key, mixed>
 */
class UrlData implements ArrayAccess, Countable, IteratorAggregate, Stringable
{
    public function __construct(
        public array $data = [],
        public UrlDataConfig $config = new UrlDataConfig,
        public ?int $expiresAt = null,
    ) {}

    public static function make(array $data = [], UrlDataConfig $config = new UrlDataConfig): static
    {
        return new static($data, $config);
    }

    /**
     * @throws UrlDataException When the payload is invalid, tampered with, expired or too large.
     */
    public static function from(string $payload, UrlDataConfig $config = new UrlDataConfig): static
    {
        $decoded = (new Serializer($config))->decode($payload);

        return new static($decoded->data, $config, $decoded->expiresAt);
    }

    /**
     * Like from(), but returns null instead of throwing when the payload cannot be decoded.
     */
    public static function tryFrom(string $payload, UrlDataConfig $config = new UrlDataConfig): ?static
    {
        try {
            return static::from($payload, $config);
        } catch (UrlDataException) {
            return null;
        }
    }

    /**
     * Reads the payload from a query string parameter of the given URL.
     *
     * @throws UrlDataException
     */
    public static function fromUrl(string $url, string $parameter = 'data', UrlDataConfig $config = new UrlDataConfig): static
    {
        $query = (string) parse_url($url, PHP_URL_QUERY);

        foreach (explode('&', $query) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');

            if (rawurldecode($name) === $parameter) {
                return static::from($value, $config);
            }
        }

        throw new InvalidPayloadException("The URL has no [{$parameter}] query parameter.");
    }

    public function data(?string $key = null, mixed $default = null): mixed
    {
        if (is_null($key)) {
            return $this->data;
        }

        return $this->data[$key] ?? $default;
    }

    public function has(string|int $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Rejects the payload when decoding it after the given time. Combine with a signing key
     * to prevent the expiry from being changed.
     */
    public function expireAt(DateTimeInterface|int|null $at): static
    {
        $this->expiresAt = $at instanceof DateTimeInterface ? $at->getTimestamp() : $at;

        return $this;
    }

    public function expireIn(int $seconds): static
    {
        $this->expiresAt = time() + $seconds;

        return $this;
    }

    /**
     * @throws UrlDataException
     */
    public function toString(): string
    {
        return (new Serializer($this->config))->encode($this->data, $this->expiresAt);
    }

    /**
     * Appends the payload to a URL as a query string parameter, keeping any fragment.
     *
     * @throws UrlDataException
     */
    public function toUrl(string $url, string $parameter = 'data'): string
    {
        $fragment = '';
        $position = strpos($url, '#');

        if ($position !== false) {
            $fragment = substr($url, $position);
            $url = substr($url, 0, $position);
        }

        $separator = match (true) {
            ! str_contains($url, '?') => '?',
            str_ends_with($url, '?'), str_ends_with($url, '&') => '',
            default => '&',
        };

        return $url.$separator.rawurlencode($parameter).'='.$this->toString().$fragment;
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    public function count(): int
    {
        return count($this->data);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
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
        if ($offset === null) {
            $this->data[] = $value;

            return;
        }

        $this->data[$offset] = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->data[$offset]);
    }
}
