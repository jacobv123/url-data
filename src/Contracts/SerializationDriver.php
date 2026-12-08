<?php

namespace Jacobv123\UrlData\Contracts;

interface SerializationDriver
{
    public function serialize(array $payload): string;

    public function unserialize(string $payload): array;
}
