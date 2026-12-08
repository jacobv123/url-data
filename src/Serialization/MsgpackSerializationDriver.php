<?php

namespace Jacobv123\UrlData\Serialization;

use Jacobv123\UrlData\Contracts\SerializationDriver;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\SerializationException;
use Jacobv123\UrlData\Serialization\Extensions\EnumExtension;
use Jacobv123\UrlData\Serialization\Extensions\ObjectExtension;
use MessagePack\BufferUnpacker;
use MessagePack\Exception\PackingFailedException;
use MessagePack\Exception\UnpackingFailedException;
use MessagePack\Extension;
use MessagePack\Extension\TimestampExtension;
use MessagePack\Packer;

class MsgpackSerializationDriver implements SerializationDriver
{
    /**
     * @param  list<class-string>  $allowedClasses  Classes that may be restored from a payload.
     */
    public function __construct(private readonly array $allowedClasses = []) {}

    public function serialize(array $payload): string
    {
        try {
            return (new Packer(null, $this->extensions()))->pack($payload);
        } catch (PackingFailedException $exception) {
            throw new SerializationException('Failed to serialize the data as MsgPack.', previous: $exception);
        }
    }

    public function unserialize(string $payload): array
    {
        try {
            $result = (new BufferUnpacker($payload, null, $this->extensions()))->unpack();
        } catch (UnpackingFailedException $exception) {
            throw new InvalidPayloadException('The payload does not contain valid MsgPack.', previous: $exception);
        }

        if (! is_array($result)) {
            throw new InvalidPayloadException('The serialized MsgPack payload must decode to an array.');
        }

        return $result;
    }

    /**
     * @return list<Extension>
     */
    private function extensions(): array
    {
        return [
            new TimestampExtension,
            new EnumExtension,
            new ObjectExtension($this->allowedClasses),
        ];
    }
}
