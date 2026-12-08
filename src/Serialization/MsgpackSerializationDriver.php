<?php

namespace Jacobv123\UrlData\Serialization;

use InvalidArgumentException;
use Jacobv123\UrlData\Contracts\SerializationDriver;
use Jacobv123\UrlData\Serialization\Extensions\EnumExtension;
use Jacobv123\UrlData\Serialization\Extensions\ObjectExtension;
use MessagePack\BufferUnpacker;
use MessagePack\Extension;
use MessagePack\Extension\TimestampExtension;
use MessagePack\Packer;

class MsgpackSerializationDriver implements SerializationDriver
{
    public function serialize(array $payload): string
    {
        return (new Packer(null, $this->extensions()))->pack($payload);
    }

    public function unserialize(string $payload): array
    {
        $result = (new BufferUnpacker($payload, null, $this->extensions()))->unpack();

        if (! is_array($result)) {
            throw new InvalidArgumentException('The serialized MsgPack payload must decode to an array.');
        }

        return $result;
    }

    /**
     * @return Extension[]
     */
    private function extensions(): array
    {
        return [
            new TimestampExtension,
            new EnumExtension,
            new ObjectExtension,
        ];
    }
}
