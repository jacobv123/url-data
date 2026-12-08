<?php

namespace Jacobv123\UrlData\Contracts;

use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\SerializationException;

interface SerializationDriver
{
    /**
     * @throws SerializationException
     */
    public function serialize(array $payload): string;

    /**
     * @throws InvalidPayloadException
     */
    public function unserialize(string $payload): array;
}
