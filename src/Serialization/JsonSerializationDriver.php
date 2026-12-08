<?php

namespace Jacobv123\UrlData\Serialization;

use InvalidArgumentException;
use Jacobv123\UrlData\Contracts\SerializationDriver;
use JsonException;

class JsonSerializationDriver implements SerializationDriver
{
    public function serialize(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR);
    }

    /**
     * @throws JsonException
     */
    public function unserialize(string $payload): array
    {
        $result = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($result)) {
            throw new InvalidArgumentException('The serialized JSON payload must decode to an array.');
        }

        return $result;
    }
}
