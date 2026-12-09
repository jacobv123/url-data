<?php

namespace Jacobv123\UrlData\Enums;

use Jacobv123\UrlData\Exceptions\InvalidConfigurationException;

enum SerializationFormat: string
{
    case Json = 'json';
    case Msgpack = 'msgpack';

    /** The identifier stored in the payload header. */
    public function id(): int
    {
        return match ($this) {
            self::Json => 0,
            self::Msgpack => 1,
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

    public static function resolve(self|string $format): self
    {
        if ($format instanceof self) {
            return $format;
        }

        return self::tryFrom(strtolower(trim($format)))
            ?? throw new InvalidConfigurationException("Unsupported serialization driver [{$format}].");
    }
}
