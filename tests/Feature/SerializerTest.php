<?php

namespace Jacobv123\UrlData\Tests\Feature;

use Jacobv123\UrlData\Compression\ZstdCompressionDriver;
use Jacobv123\UrlData\Config\UrlDataConfig;
use Jacobv123\UrlData\Encoding\Base64Url;
use Jacobv123\UrlData\Exceptions\ExpiredPayloadException;
use Jacobv123\UrlData\Exceptions\InvalidConfigurationException;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\InvalidSignatureException;
use Jacobv123\UrlData\Exceptions\PayloadTooLargeException;
use Jacobv123\UrlData\Serializer;
use Jacobv123\UrlData\Tests\Fixtures\Person;
use Jacobv123\UrlData\Tests\Fixtures\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SerializerTest extends TestCase
{
    private const DATA = [
        'user_id' => 12345,
        'filters' => ['status' => 'active', 'tags' => ['a', 'b', 'c']],
        'page' => 2,
        'sort' => 'created_at',
    ];

    public static function configurations(): iterable
    {
        foreach (['json', 'msgpack'] as $serializer) {
            foreach (['auto', 'none', 'gzip', 'zstd'] as $compression) {
                yield "{$serializer} + {$compression}" => [new UrlDataConfig($compression, 9, $serializer)];
            }
        }
    }

    #[DataProvider('configurations')]
    public function test_it_round_trips_with_every_driver_combination(UrlDataConfig $config): void
    {
        $serializer = new Serializer($config);

        $this->assertSame(self::DATA, $serializer->decode($serializer->encode(self::DATA))->data);
    }

    public function test_payloads_are_self_describing(): void
    {
        $encoded = (new Serializer(new UrlDataConfig('gzip', serializationDriver: 'msgpack')))->encode(self::DATA);

        $this->assertSame(self::DATA, (new Serializer(new UrlDataConfig('none', serializationDriver: 'json')))->decode($encoded)->data);
    }

    public function test_encoded_payloads_only_contain_url_safe_characters(): void
    {
        $encoded = (new Serializer)->encode(self::DATA + ['text' => 'ü/+?&=#']);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $encoded);
    }

    public function test_auto_compression_is_never_larger_than_any_single_algorithm(): void
    {
        $large = array_map(fn ($i) => ['id' => $i, 'name' => "Item {$i}", 'tags' => ['red', 'green']], range(1, 40));

        foreach ([self::DATA, ['name' => 'Example'], $large] as $data) {
            $auto = strlen((new Serializer)->encode($data));

            foreach (['none', 'gzip', 'zstd'] as $algorithm) {
                $this->assertLessThanOrEqual(
                    strlen((new Serializer(new UrlDataConfig($algorithm)))->encode($data)),
                    $auto,
                    "auto was larger than {$algorithm}",
                );
            }
        }
    }

    public function test_incompressible_data_is_stored_uncompressed(): void
    {
        $encoded = (new Serializer(new UrlDataConfig('gzip')))->encode(['a' => 1]);

        // header byte + `{"a":1}`
        $this->assertSame(1 + strlen('{"a":1}'), strlen(Base64Url::decode($encoded)));
    }

    public function test_a_dictionary_makes_small_payloads_smaller_and_must_match(): void
    {
        $dictionary = 'user_id filters status active tags sort created_at page';
        $plain = (new Serializer)->encode(self::DATA);
        $withDictionary = new Serializer(new UrlDataConfig(dictionary: $dictionary));

        $encoded = $withDictionary->encode(self::DATA);

        $this->assertLessThan(strlen($plain), strlen($encoded));
        $this->assertSame(self::DATA, $withDictionary->decode($encoded)->data);
        $this->assertSame(self::DATA, $withDictionary->decode($plain)->data);

        $this->expectException(InvalidPayloadException::class);

        (new Serializer)->decode($encoded);
    }

    public function test_signed_payloads_round_trip_and_reject_tampering(): void
    {
        $serializer = new Serializer(new UrlDataConfig(signingKey: 'secret'));
        $encoded = $serializer->encode(self::DATA);

        $this->assertSame(self::DATA, $serializer->decode($encoded)->data);

        $binary = Base64Url::decode($encoded);
        $binary[3] = $binary[3] ^ "\x01";

        $this->expectException(InvalidSignatureException::class);

        $serializer->decode(Base64Url::encode($binary));
    }

    public function test_signed_payloads_reject_the_wrong_key(): void
    {
        $encoded = (new Serializer(new UrlDataConfig(signingKey: 'secret')))->encode(self::DATA);

        $this->expectException(InvalidSignatureException::class);

        (new Serializer(new UrlDataConfig(signingKey: 'other')))->decode($encoded);
    }

    public function test_a_signing_key_rejects_unsigned_payloads(): void
    {
        $unsigned = (new Serializer)->encode(self::DATA);

        $this->expectException(InvalidSignatureException::class);

        (new Serializer(new UrlDataConfig(signingKey: 'secret')))->decode($unsigned);
    }

    public function test_signed_payloads_require_a_signing_key_to_decode(): void
    {
        $signed = (new Serializer(new UrlDataConfig(signingKey: 'secret')))->encode(self::DATA);

        $this->expectException(InvalidSignatureException::class);

        (new Serializer)->decode($signed);
    }

    public function test_expiry_is_enforced(): void
    {
        $serializer = new Serializer;
        $future = time() + 60;

        $this->assertSame($future, $serializer->decode($serializer->encode(self::DATA, $future))->expiresAt);

        $this->expectException(ExpiredPayloadException::class);

        $serializer->decode($serializer->encode(self::DATA, time() - 1));
    }

    public function test_expiry_must_be_a_valid_timestamp(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new Serializer)->encode(self::DATA, -1);
    }

    public function test_the_expiry_cannot_be_changed_on_a_signed_payload(): void
    {
        $serializer = new Serializer(new UrlDataConfig(signingKey: 'secret'));
        $binary = Base64Url::decode($serializer->encode(self::DATA, time() - 1));
        $binary = substr_replace($binary, pack('N', time() + 3600), 1, 4);

        $this->expectException(InvalidSignatureException::class);

        $serializer->decode(Base64Url::encode($binary));
    }

    public function test_the_maximum_length_applies_when_encoding_and_decoding(): void
    {
        $encoded = (new Serializer)->encode(self::DATA);

        try {
            (new Serializer(new UrlDataConfig(maxLength: strlen($encoded) - 1)))->encode(self::DATA);
            $this->fail('Expected encoding to be rejected.');
        } catch (PayloadTooLargeException) {
            $this->assertTrue(true);
        }

        $this->expectException(PayloadTooLargeException::class);

        (new Serializer(new UrlDataConfig(maxLength: strlen($encoded) - 1)))->decode($encoded);
    }

    public function test_the_maximum_decompressed_length_guards_against_bombs(): void
    {
        $encoded = (new Serializer)->encode(['data' => str_repeat('a', 100_000)]);

        $this->assertLessThan(500, strlen($encoded));
        $this->expectException(PayloadTooLargeException::class);

        (new Serializer(new UrlDataConfig(maxDecompressedLength: 10_000)))->decode($encoded);
    }

    public function test_msgpack_objects_require_an_allow_list(): void
    {
        $config = new UrlDataConfig(serializationDriver: 'msgpack', allowedClasses: [Person::class]);
        $encoded = (new Serializer($config))->encode(['person' => new Person('Ada'), 'status' => Status::Active]);

        $decoded = (new Serializer($config))->decode($encoded)->data;

        $this->assertEquals(new Person('Ada'), $decoded['person']);
        $this->assertSame(Status::Active, $decoded['status']);

        $this->expectException(InvalidPayloadException::class);

        (new Serializer(new UrlDataConfig(serializationDriver: 'msgpack')))->decode($encoded);
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_payloads_are_rejected_with_a_package_exception(string $payload): void
    {
        $this->expectException(InvalidPayloadException::class);

        (new Serializer)->decode($payload);
    }

    public static function invalidPayloads(): iterable
    {
        yield 'empty' => [''];
        yield 'not base64' => ['!!not base64!!'];
        yield 'unknown header' => [Base64Url::encode("\x7fabc")];
        yield 'invalid json body' => [Base64Url::encode("\x00not json")];
        yield 'corrupt deflate' => [Base64Url::encode("\x01\xff\xff\xff")];
        yield 'truncated' => [substr((new Serializer)->encode(['data' => str_repeat('abc', 50)]), 0, -4)];
    }

    public function test_it_decodes_payloads_from_earlier_versions(): void
    {
        $json = json_encode(self::DATA);
        $payloads = [urlencode(base64_encode(gzencode($json, 9)))];

        if (ZstdCompressionDriver::isAvailable()) {
            $payloads[] = urlencode(base64_encode(zstd_compress($json, 9)));
        }

        foreach ($payloads as $payload) {
            $this->assertSame(self::DATA, (new Serializer)->decode($payload)->data);
        }
    }

    public function test_legacy_payloads_are_rejected_when_signing_is_required(): void
    {
        $this->expectException(InvalidSignatureException::class);

        (new Serializer(new UrlDataConfig(signingKey: 'secret')))->decode(urlencode(base64_encode(gzencode('{"a":1}'))));
    }

    public function test_the_config_validates_its_options(): void
    {
        foreach ([
            fn () => new UrlDataConfig(compressionDriver: 'brotli'),
            fn () => new UrlDataConfig(serializationDriver: 'yaml'),
            fn () => new UrlDataConfig(signingKey: ''),
            fn () => new UrlDataConfig(maxLength: 0),
            fn () => new UrlDataConfig(maxDecompressedLength: 0),
        ] as $make) {
            try {
                $make();
                $this->fail('Expected the configuration to be rejected.');
            } catch (InvalidConfigurationException) {
                $this->assertTrue(true);
            }
        }
    }
}
