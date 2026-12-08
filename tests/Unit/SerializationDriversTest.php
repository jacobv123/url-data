<?php

namespace Jacobv123\UrlData\Tests\Unit;

use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Serialization\JsonSerializationDriver;
use Jacobv123\UrlData\Serialization\MsgpackSerializationDriver;
use Jacobv123\UrlData\Tests\Fixtures\Person;
use Jacobv123\UrlData\Tests\Fixtures\Status;
use Jacobv123\UrlData\Tests\Fixtures\Unit;
use PHPUnit\Framework\TestCase;

class SerializationDriversTest extends TestCase
{
    public function test_json_leaves_unicode_and_slashes_unescaped(): void
    {
        $this->assertSame('{"path":"a/b","name":"Zoë"}', (new JsonSerializationDriver)->serialize(['path' => 'a/b', 'name' => 'Zoë']));
    }

    public function test_json_rejects_invalid_payloads(): void
    {
        $this->expectException(InvalidPayloadException::class);

        (new JsonSerializationDriver)->unserialize('"scalar"');
    }

    public function test_msgpack_round_trips_a_payload(): void
    {
        $payload = ['name' => 'Test', 'tags' => ['a', 'b'], 'nested' => [['required' => true, 'ratio' => 1.0]]];
        $driver = new MsgpackSerializationDriver;

        $this->assertSame($payload, $driver->unserialize($driver->serialize($payload)));
    }

    public function test_msgpack_round_trips_enums(): void
    {
        $payload = ['status' => Status::Active, 'unit' => Unit::Pending];
        $driver = new MsgpackSerializationDriver;

        $this->assertSame($payload, $driver->unserialize($driver->serialize($payload)));
    }

    public function test_msgpack_restores_only_allowed_classes(): void
    {
        $serialized = (new MsgpackSerializationDriver)->serialize(['person' => new Person('Ada')]);

        $restored = (new MsgpackSerializationDriver([Person::class]))->unserialize($serialized);

        $this->assertEquals(new Person('Ada'), $restored['person']);

        $this->expectException(InvalidPayloadException::class);

        (new MsgpackSerializationDriver)->unserialize($serialized);
    }

    public function test_msgpack_rejects_invalid_enums(): void
    {
        $driver = new MsgpackSerializationDriver;
        $serialized = $driver->serialize(['status' => Status::Active]);

        $this->expectException(InvalidPayloadException::class);

        $driver->unserialize(str_replace('active', 'bogus!', $serialized));
    }
}
