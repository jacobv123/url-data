<?php

namespace Jacobv123\UrlData\Tests\Unit;

use Jacobv123\UrlData\Enums\CompressionAlgorithm;
use Jacobv123\UrlData\Enums\SerializationFormat;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Support\Header;
use PHPUnit\Framework\TestCase;

class HeaderTest extends TestCase
{
    public function test_it_round_trips_every_combination(): void
    {
        foreach (CompressionAlgorithm::cases() as $compression) {
            foreach (SerializationFormat::cases() as $format) {
                foreach ([false, true] as $flag) {
                    $header = new Header($compression, $format, $flag, ! $flag, $flag);

                    $this->assertEquals($header, Header::fromByte($header->toByte()));
                }
            }
        }
    }

    public function test_it_never_collides_with_legacy_gzip_or_zstd_streams(): void
    {
        foreach (["\x1f", "\x28", "\x80", "\x03"] as $byte) {
            try {
                Header::fromByte($byte);
                $this->fail('Expected the header to be rejected.');
            } catch (InvalidPayloadException) {
                $this->assertTrue(true);
            }
        }
    }
}
