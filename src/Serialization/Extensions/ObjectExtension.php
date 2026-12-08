<?php

namespace Jacobv123\UrlData\Serialization\Extensions;

use __PHP_Incomplete_Class;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use MessagePack\BufferUnpacker;
use MessagePack\Extension;
use MessagePack\Packer;
use Throwable;

/**
 * Stores PHP objects using native serialization. Only classes in the allow-list are restored.
 */
class ObjectExtension implements Extension
{
    private const int TYPE = 43;

    /**
     * @param  list<class-string>  $allowedClasses
     */
    public function __construct(private readonly array $allowedClasses = []) {}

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
            $value = unserialize($data, ['allowed_classes' => $this->allowedClasses]);
        } catch (Throwable $exception) {
            throw new InvalidPayloadException('Failed to unserialize the PHP object.', previous: $exception);
        }

        if (! is_object($value) || $value instanceof __PHP_Incomplete_Class) {
            throw new InvalidPayloadException('The MsgPack payload contains an object whose class is not allowed. Add it to the `allowedClasses` option.');
        }

        return $value;
    }
}
