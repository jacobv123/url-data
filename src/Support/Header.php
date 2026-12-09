<?php

namespace Jacobv123\UrlData\Support;

use Jacobv123\UrlData\Enums\CompressionAlgorithm;
use Jacobv123\UrlData\Enums\SerializationFormat;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;

/**
 * The single byte at the start of every payload, which makes payloads self-describing.
 *
 *   bits 0-1  compression algorithm
 *   bits 2-3  serialization format
 *   bit  4    payload is signed (16 byte HMAC appended)
 *   bit  5    payload expires (4 byte timestamp follows the header)
 *   bit  6    compressed with the configured dictionary
 *   bit  7    reserved
 */
final readonly class Header
{
    private const SIGNED = 0x10;

    private const EXPIRES = 0x20;

    private const DICTIONARY = 0x40;

    private const RESERVED = 0x80;

    public function __construct(
        public CompressionAlgorithm $compression,
        public SerializationFormat $serialization,
        public bool $signed = false,
        public bool $expires = false,
        public bool $dictionary = false,
    ) {}

    public function toByte(): string
    {
        return chr(
            $this->compression->id()
            | ($this->serialization->id() << 2)
            | ($this->signed ? self::SIGNED : 0)
            | ($this->expires ? self::EXPIRES : 0)
            | ($this->dictionary ? self::DICTIONARY : 0)
        );
    }

    /**
     * @throws InvalidPayloadException
     */
    public static function fromByte(string $byte): self
    {
        $value = ord($byte);

        $compression = CompressionAlgorithm::fromId($value & 0b11);
        $serialization = SerializationFormat::fromId(($value >> 2) & 0b11);

        if ($compression === null || $serialization === null || ($value & self::RESERVED) !== 0) {
            throw new InvalidPayloadException('The payload header is not recognised.');
        }

        return new self(
            $compression,
            $serialization,
            signed: ($value & self::SIGNED) !== 0,
            expires: ($value & self::EXPIRES) !== 0,
            dictionary: ($value & self::DICTIONARY) !== 0,
        );
    }
}
