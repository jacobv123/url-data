<?php

namespace Jacobv123\UrlData\Enums;

use Jacobv123\UrlData\Exceptions\InvalidConfigurationException;

enum CompressionAlgorithm: string
{
    case None = 'none';
    case Gzip = 'gzip';
    case Zstd = 'zstd';

    /** The identifier stored in the payload header. */
    public function id(): int
    {
        return match ($this) {
            self::None => 0,
            self::Gzip => 1,
            self::Zstd => 2,
        };
    }

    public static function fromId(int $id): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->id() === $id) {
                return $case;
            }
        }

        return null;
    }

    /**
     * Resolves a configured driver name. `null` and `auto` return null, meaning "pick the smallest result".
     */
    public static function resolve(self|string|null $algorithm): ?self
    {
        if ($algorithm instanceof self || $algorithm === null) {
            return $algorithm;
        }

        $name = strtolower(trim($algorithm));

        if ($name === '' || $name === 'auto') {
            return null;
        }

        return self::tryFrom($name)
            ?? throw new InvalidConfigurationException("Unsupported compression driver [{$algorithm}].");
    }
}
