<?php

namespace Jacobv123\UrlData\Contracts;

use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\PayloadTooLargeException;
use Jacobv123\UrlData\Exceptions\SerializationException;

interface CompressionDriver
{
    public static function isAvailable(): bool;

    /**
     * @throws SerializationException
     */
    public function compress(string $data, int $level = 9, ?string $dictionary = null): string;

    /**
     * @param  int  $maxLength  The decompressed data must not exceed this many bytes.
     *
     * @throws InvalidPayloadException
     * @throws PayloadTooLargeException
     */
    public function decompress(string $data, int $maxLength, ?string $dictionary = null): string;
}
