<?php

namespace Jacobv123\UrlData\Serialization\Extensions;

use InvalidArgumentException;
use MessagePack\BufferUnpacker;
use MessagePack\Extension;
use MessagePack\Packer;
use Throwable;

class ObjectExtension implements Extension
{
    private const int TYPE = 43;

    public function getType(): int
    {
        return self::TYPE;
    }

    public function pack(Packer $packer, $value): ?string
    {
        if (! is_object($value)) {
            return null;
        }

        return $packer->packExt(self::TYPE, serialize($value));
    }

    public function unpackExt(BufferUnpacker $unpacker, int $extLength)
    {
        $data = $unpacker->read($extLength);

        try {
            $value = unserialize($data, ['allowed_classes' => true]);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('Failed to unserialize the PHP object.', previous: $exception);
        }

        if (! is_object($value)) {
            throw new InvalidArgumentException('The MsgPack payload did not contain a serialized PHP object.');
        }

        return $value;
    }
}
