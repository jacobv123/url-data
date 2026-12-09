<?php

namespace Jacobv123\UrlData\Tests\Unit;

use Jacobv123\UrlData\Encoding\Base64Url;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use PHPUnit\Framework\TestCase;

class Base64UrlTest extends TestCase
{
    public function test_it_produces_unpadded_url_safe_output(): void
    {
        $binary = implode('', array_map('chr', range(0, 255)));

        $encoded = Base64Url::encode($binary);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $encoded);
        $this->assertSame($binary, Base64Url::decode($encoded));
    }

    public function test_it_decodes_legacy_percent_encoded_base64(): void
    {
        $binary = "\xfb\xff\xfe\x00data";
        $legacy = urlencode(base64_encode($binary));

        $this->assertStringContainsString('%', $legacy);
        $this->assertSame($binary, Base64Url::decode($legacy));
    }

    public function test_it_rejects_invalid_input(): void
    {
        $this->expectException(InvalidPayloadException::class);

        Base64Url::decode('not valid!');
    }
}
