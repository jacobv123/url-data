<?php

namespace Jacobv123\UrlData\Serialization\Extensions;

use BackedEnum;
use InvalidArgumentException;
use JsonException;
use MessagePack\BufferUnpacker;
use MessagePack\Extension;
use MessagePack\Packer;
use UnitEnum;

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

        $payload = $value instanceof BackedEnum
            ? ['class' => $value::class, 'value' => $value->value]
            : ['class' => $value::class, 'name' => $value->name];

        try {
            $data = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Failed to encode the enum for MsgPack serialization.', previous: $exception);
        }

        return $packer->packExt(self::TYPE, $data);
    }

    public function unpackExt(BufferUnpacker $unpacker, int $extLength)
    {
        $data = $unpacker->read($extLength);

        try {
            $payload = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Failed to decode the enum from MsgPack serialization.', previous: $exception);
        }

        if (! is_array($payload) || ! isset($payload['class']) || ! is_string($payload['class']) || ! enum_exists($payload['class'])) {
            throw new InvalidArgumentException('The MsgPack payload contains an invalid enum.');
        }

        $enumClass = $payload['class'];

        if (isset($payload['value']) && is_a($enumClass, BackedEnum::class, true)) {
            return $enumClass::from($payload['value']);
        }

        if (isset($payload['name']) && is_string($payload['name']) && is_a($enumClass, UnitEnum::class, true)) {
            foreach ($enumClass::cases() as $case) {
                if ($case->name === $payload['name']) {
                    return $case;
                }
            }
        }

        throw new InvalidArgumentException("Could not restore enum [{$enumClass}] from the MsgPack payload.");
    }
}
