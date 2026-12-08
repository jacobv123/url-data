<?php

namespace Jacobv123\UrlData\Tests;

use InvalidArgumentException;
use Jacobv123\UrlData\Compression\GzipCompressionDriver;
use Jacobv123\UrlData\Compression\ZstdCompressionDriver;
use Jacobv123\UrlData\Config\UrlDataConfig;
use Jacobv123\UrlData\Serializer;
use Jacobv123\UrlData\UrlData;
use PHPUnit\Framework\TestCase;

enum SerializerTestStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}

enum SerializerTestUnit
{
    case Ready;
    case Pending;
}

readonly class SerializerTestObject
{
    public function __construct(
        public string $name,
    ) {}
}

class SerializerTest extends TestCase
{
    public function test_msgpack_serialization_round_trips_native_objects(): void
    {
        $payload = [
            'object' => new SerializerTestObject(name: 'Test object'),
        ];
        $config = new UrlDataConfig(serializationDriver: 'msgpack');

        $serialized = Serializer::fromArray($payload, $config)->get();
        $deserialized = Serializer::make($serialized, $config)->toArray();

        $this->assertInstanceOf(SerializerTestObject::class, $deserialized['object']);
        $this->assertSame('Test object', $deserialized['object']->name);
    }

    public function test_msgpack_serialization_round_trips_payload(): void
    {
        $payload = [
            'name' => 'Test formation',
            'tags' => ['formation', 'demo'],
            'elements' => [['type' => 'text', 'required' => true]],
        ];
        $config = new UrlDataConfig(serializationDriver: 'msgpack');

        $serialized = Serializer::fromArray($payload, $config)->get();
        $deserialized = Serializer::make($serialized, $config)->toArray();

        $this->assertSame($payload, $deserialized);
    }

    public function test_msgpack_serialization_round_trips_native_enums(): void
    {
        $payload = [
            'status' => SerializerTestStatus::Active,
            'state' => SerializerTestUnit::Ready,
        ];
        $config = new UrlDataConfig(serializationDriver: 'msgpack');

        $serialized = Serializer::fromArray($payload, $config)->get();
        $deserialized = Serializer::make($serialized, $config)->toArray();

        $this->assertSame($payload, $deserialized);
    }

    public function test_unknown_serialization_driver_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Serializer::fromArray(['name' => 'Test'], new UrlDataConfig(serializationDriver: 'yaml'));
    }

    public function test_default_config_prefers_zstd_when_available(): void
    {
        $config = new UrlDataConfig;

        $this->assertNull($config->compressionDriver);

        $serialized = Serializer::make('payload', $config)->compress()->get();
        $this->assertSame('payload', Serializer::make($serialized, $config)->decompress()->get());
    }

    public function test_gzip_compression_round_trips_payload(): void
    {
        $payload = 'compressible payload compressible payload';

        $config = new UrlDataConfig(compressionDriver: 'gzip');
        $serialized = Serializer::make($payload, $config)->compress()->get();
        $deserialized = Serializer::make($serialized, $config)->decompress()->get();

        $this->assertSame($payload, $deserialized);
    }

    public function test_zstd_compression_round_trips_payload(): void
    {
        $payload = 'compressible payload compressible payload';

        $config = new UrlDataConfig(compressionDriver: 'zstd');
        $serialized = Serializer::make($payload, $config)->compress()->get();
        $deserialized = Serializer::make($serialized, $config)->decompress()->get();

        $this->assertSame($payload, $deserialized);
    }

    public function test_config_can_be_overridden_for_compression(): void
    {
        $payload = 'compressible payload compressible payload';

        $gzipConfig = new UrlDataConfig(compressionDriver: 'gzip');
        $serialized = Serializer::make($payload)->compress($gzipConfig)->get();
        $deserialized = Serializer::make($serialized)->decompress($gzipConfig)->get();

        $this->assertSame($payload, $deserialized);
    }

    public function test_url_data_round_trips_with_config_dto(): void
    {
        $config = new UrlDataConfig(compressionDriver: 'gzip');

        $serialized = (new UrlData(['name' => 'Test formation'], $config))->toString();
        $deserialized = UrlData::from($serialized, $config);

        $this->assertSame('Test formation', $deserialized->data('name'));
    }

    public function test_unknown_compression_driver_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Serializer::make('payload', new UrlDataConfig(compressionDriver: 'brotli'))->compress();
    }

    public function test_dedicated_compression_drivers_round_trip_payloads(): void
    {
        $payload = 'dedicated compression payload';

        foreach ([new GzipCompressionDriver, new ZstdCompressionDriver] as $driver) {
            $compressed = $driver->compress($payload, 9);

            $this->assertSame($payload, $driver->decompress($compressed));
        }
    }

    public function test_encoded_payload_is_url_safe_without_percent_encoding(): void
    {
        $binary = implode('', array_map('chr', range(0, 255)));

        $encoded = Serializer::make($binary)->encode()->get();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $encoded);
        $this->assertSame($binary, Serializer::make($encoded)->decode()->get());
    }

    public function test_decode_accepts_legacy_percent_encoded_base64(): void
    {
        $binary = "\xfb\xff\xfe\x00data";
        $legacy = urlencode(base64_encode($binary));

        $this->assertStringContainsString('%', $legacy);
        $this->assertSame($binary, Serializer::make($legacy)->decode()->get());
    }

    public function test_incompressible_payload_is_stored_uncompressed(): void
    {
        foreach (['gzip', 'zstd'] as $driver) {
            $config = new UrlDataConfig(compressionDriver: $driver);

            $serialized = Serializer::make('{"a":1}', $config)->compress()->get();

            $this->assertSame("\x00{\"a\":1}", $serialized);
            $this->assertSame('{"a":1}', Serializer::make($serialized, $config)->decompress()->get());
        }
    }

    public function test_decompress_accepts_legacy_gzip_payloads(): void
    {
        $payload = str_repeat('legacy gzip payload ', 5);

        foreach ([null, 'gzip'] as $driver) {
            $config = new UrlDataConfig(compressionDriver: $driver);

            $this->assertSame($payload, Serializer::make(gzencode($payload, 9))->decompress($config)->get());
        }
    }

    public function test_gzip_driver_omits_the_gzip_header(): void
    {
        $payload = str_repeat('compressible ', 20);

        $this->assertLessThan(strlen(gzencode($payload, 9)), strlen((new GzipCompressionDriver)->compress($payload, 9)));
    }
}
