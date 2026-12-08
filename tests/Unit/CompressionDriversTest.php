<?php

namespace Jacobv123\UrlData\Tests\Unit;

use Jacobv123\UrlData\Compression\GzipCompressionDriver;
use Jacobv123\UrlData\Compression\ZstdCompressionDriver;
use Jacobv123\UrlData\Exceptions\InvalidPayloadException;
use Jacobv123\UrlData\Exceptions\PayloadTooLargeException;
use PHPUnit\Framework\TestCase;

class CompressionDriversTest extends TestCase
{
    private const PAYLOAD = '{"status":"active","filters":{"tags":["a","b"]},"sort":"created_at"}';

    private const DICTIONARY = 'status active filters tags sort created_at';

    public function test_gzip_round_trips_with_and_without_a_dictionary(): void
    {
        $driver = new GzipCompressionDriver;

        $this->assertSame(self::PAYLOAD, $driver->decompress($driver->compress(self::PAYLOAD), 1000));

        $withDictionary = $driver->compress(self::PAYLOAD, 9, self::DICTIONARY);

        $this->assertLessThan(strlen($driver->compress(self::PAYLOAD)), strlen($withDictionary));
        $this->assertSame(self::PAYLOAD, $driver->decompress($withDictionary, 1000, self::DICTIONARY));
    }

    public function test_gzip_omits_the_gzip_header_but_reads_legacy_gzip_streams(): void
    {
        $driver = new GzipCompressionDriver;

        $this->assertLessThan(strlen(gzencode(self::PAYLOAD, 9)), strlen($driver->compress(self::PAYLOAD)));
        $this->assertSame(self::PAYLOAD, $driver->decompress(gzencode(self::PAYLOAD, 9), 1000));
    }

    public function test_gzip_rejects_decompression_bombs_and_corrupt_data(): void
    {
        $driver = new GzipCompressionDriver;
        $bomb = $driver->compress(str_repeat('a', 1_000_000));

        try {
            $driver->decompress($bomb, 1000);
            $this->fail('Expected the decompression limit to be enforced.');
        } catch (PayloadTooLargeException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidPayloadException::class);

        $driver->decompress(substr($driver->compress(self::PAYLOAD), 0, 10), 1000);
    }

    public function test_zstd_round_trips_with_and_without_a_dictionary(): void
    {
        $this->requireZstd();
        $driver = new ZstdCompressionDriver;

        $compressed = $driver->compress(self::PAYLOAD);

        $this->assertFalse(str_starts_with($compressed, ZstdCompressionDriver::MAGIC));
        $this->assertSame(self::PAYLOAD, $driver->decompress($compressed, 1000));
        $this->assertSame(
            self::PAYLOAD,
            $driver->decompress($driver->compress(self::PAYLOAD, 9, self::DICTIONARY), 1000, self::DICTIONARY),
        );
    }

    public function test_zstd_rejects_oversized_and_corrupt_data(): void
    {
        $this->requireZstd();
        $driver = new ZstdCompressionDriver;

        try {
            $driver->decompress($driver->compress(str_repeat('a', 5000)), 1000);
            $this->fail('Expected the decompression limit to be enforced.');
        } catch (PayloadTooLargeException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidPayloadException::class);

        $driver->decompress("\x20\x05garbage", 1000);
    }

    public function test_zstd_reads_the_declared_frame_size(): void
    {
        $this->requireZstd();

        foreach ([10, 300, 70_000] as $size) {
            $frame = zstd_compress(str_repeat('a', $size));

            $this->assertSame($size, ZstdCompressionDriver::frameContentSize(substr($frame, 4)));
        }
    }

    public function test_zstd_treats_an_overflowing_frame_size_as_too_large(): void
    {
        $this->requireZstd();

        // Descriptor 0xC0: 8 byte content size, no single segment, followed by a window byte.
        $frame = "\xc0\x00".str_repeat("\xff", 8);

        $this->assertSame(PHP_INT_MAX, ZstdCompressionDriver::frameContentSize($frame));

        $this->expectException(PayloadTooLargeException::class);

        (new ZstdCompressionDriver)->decompress($frame, 1000);
    }

    private function requireZstd(): void
    {
        if (! ZstdCompressionDriver::isAvailable()) {
            $this->markTestSkipped('ext-zstd is not installed.');
        }
    }
}
