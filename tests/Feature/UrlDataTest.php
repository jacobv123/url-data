<?php

namespace Jacobv123\UrlData\Tests\Feature;

use DateTimeImmutable;
use Jacobv123\UrlData\Config\UrlDataConfig;
use Jacobv123\UrlData\Exceptions\ExpiredPayloadException;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\UrlData;
use PHPUnit\Framework\TestCase;

class UrlDataTest extends TestCase
{
    public function test_it_round_trips_data(): void
    {
        $payload = (new UrlData(['name' => 'Example']))->toString();

        $this->assertSame('Example', UrlData::from($payload)->data('name'));
        $this->assertSame(['name' => 'Example'], UrlData::from($payload)->toArray());
    }

    public function test_it_is_stringable_and_uses_the_config(): void
    {
        $config = new UrlDataConfig(compressionDriver: 'gzip', serializationDriver: 'msgpack', signingKey: 'secret');
        $payload = (string) UrlData::make(['name' => 'Test formation'], $config);

        $this->assertSame('Test formation', UrlData::from($payload, $config)->data('name'));
    }

    public function test_it_behaves_like_an_array(): void
    {
        $data = new UrlData(['a' => 1]);
        $data['b'] = 2;
        $data[] = 3;
        unset($data['a']);

        $this->assertSame(['b' => 2, 0 => 3], $data->toArray());
        $this->assertCount(2, $data);
        $this->assertTrue(isset($data['b']));
        $this->assertTrue($data->has('b'));
        $this->assertNull($data['missing']);
        $this->assertSame('fallback', $data->data('missing', 'fallback'));
        $this->assertSame(['b' => 2, 0 => 3], iterator_to_array($data));
    }

    public function test_try_from_returns_null_for_invalid_payloads(): void
    {
        $this->assertNull(UrlData::tryFrom('garbage!!'));
        $this->assertNull(UrlData::tryFrom((string) new UrlData(['a' => 1]), new UrlDataConfig(signingKey: 'secret')));
        $this->assertInstanceOf(UrlData::class, UrlData::tryFrom((string) new UrlData(['a' => 1])));
    }

    public function test_expiry_is_kept_when_decoding(): void
    {
        $at = new DateTimeImmutable('+1 hour');
        $payload = UrlData::make(['a' => 1])->expireAt($at)->toString();

        $this->assertSame($at->getTimestamp(), UrlData::from($payload)->expiresAt);

        $this->expectException(ExpiredPayloadException::class);

        UrlData::from(UrlData::make(['a' => 1])->expireAt(time() - 5)->toString());
    }

    public function test_expire_in_sets_a_relative_expiry(): void
    {
        $data = UrlData::make(['a' => 1])->expireIn(60);

        $this->assertEqualsWithDelta(time() + 60, $data->expiresAt, 2);
    }

    public function test_it_builds_and_reads_urls(): void
    {
        $data = UrlData::make(['a' => 1]);
        $payload = $data->toString();

        $this->assertSame("https://example.com/p?data={$payload}", $data->toUrl('https://example.com/p'));
        $this->assertSame("https://example.com/p?x=1&data={$payload}#top", $data->toUrl('https://example.com/p?x=1#top'));
        $this->assertSame("https://example.com/p?x=1&token={$payload}", $data->toUrl('https://example.com/p?x=1&', 'token'));

        $this->assertSame(['a' => 1], UrlData::fromUrl($data->toUrl('https://example.com/p?x=1#top'))->toArray());
        $this->assertSame(['a' => 1], UrlData::fromUrl($data->toUrl('/p', 'token'), 'token')->toArray());
    }

    public function test_from_url_requires_the_parameter(): void
    {
        $this->expectException(InvalidPayloadException::class);

        UrlData::fromUrl('https://example.com/p?other=1');
    }
}
