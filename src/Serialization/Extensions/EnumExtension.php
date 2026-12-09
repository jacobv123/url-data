<?php

namespace Jacobv123\UrlData\Serialization\Extensions;

use BackedEnum;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use MessagePack\BufferUnpacker;
use MessagePack\Extension;
use MessagePack\Packer;
use Throwable;
use UnitEnum;

/**
 * Stores an enum case as a MsgPack `[class, value]` (backed) or `[class, name]` (unit) pair.
 */
class EnumExtension implements Extension
{
    private const int TYPE = 42;

    public function getType(): int
    {
        return self::TYPE;
    }

    public function pack(Packer $packer, $value): ?string
    {
        if (! $value instanceof UnitEnum) {
            return null;
        }

        $identifier = $value instanceof BackedEnum ? $value->value : $value->name;

        return $packer->packExt(self::TYPE, (new Packer)->pack([$value::class, $identifier]));
    }

    public function unpackExt(BufferUnpacker $unpacker, int $extLength)
    {
        try {
            $payload = (new BufferUnpacker($unpacker->read($extLength)))->unpack();
        } catch (Throwable $exception) {
            throw new InvalidPayloadException('Failed to decode the enum from the MsgPack payload.', previous: $exception);
        }

        if (! is_array($payload) || count($payload) !== 2 || ! is_string($payload[0] ?? null) || ! enum_exists($payload[0])) {
            throw new InvalidPayloadException('The MsgPack payload contains an invalid enum.');
        }

        [$class, $identifier] = $payload;

        if (is_a($class, BackedEnum::class, true)) {
            if (is_int($identifier) || is_string($identifier)) {
                $case = $class::tryFrom($identifier);
            }
        } else {
            foreach ($class::cases() as $candidate) {
                if ($candidate->name === $identifier) {
                    $case = $candidate;
                }
            }
        }

        return $case ?? throw new InvalidPayloadException("Could not restore enum [{$class}] from the MsgPack payload.");
    }
}
