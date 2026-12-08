<?php

namespace Jacobv123\UrlData\Serialization;

use Jacobv123\UrlData\Contracts\SerializationDriver;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\SerializationException;
use JsonException;

class JsonSerializationDriver implements SerializationDriver
{
    public function serialize(array $payload): string
    {
        try {
            return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new SerializationException('Failed to serialize the data as JSON.', previous: $exception);
        }
    }

    public function unserialize(string $payload): array
    {
        try {
            $result = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidPayloadException('The payload does not contain valid JSON.', previous: $exception);
        }

        if (! is_array($result)) {
            throw new InvalidPayloadException('The serialized JSON payload must decode to an array.');
        }

        return $result;
    }
}
