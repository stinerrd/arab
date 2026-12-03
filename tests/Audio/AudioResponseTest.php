<?php

declare(strict_types=1);

namespace Arab\Tests\Audio;

use Arab\Audio\AudioResponse;
use PHPUnit\Framework\TestCase;

final class AudioResponseTest extends TestCase
{
    public function testWithoutRangeWholeFile(): void
    {
        $plan = AudioResponse::plan(1000, 'abc', null);

        self::assertSame(200, $plan['status']);
        self::assertSame([0, 1000], [$plan['offset'], $plan['length']]);
        self::assertSame('1000', $plan['headers']['Content-Length']);
        self::assertSame('bytes', $plan['headers']['Accept-Ranges']);
        self::assertSame('"abc"', $plan['headers']['ETag']);
        self::assertSame('audio/mpeg', $plan['headers']['Content-Type']);
        self::assertSame('private, max-age=31536000, immutable', $plan['headers']['Cache-Control']);
        self::assertArrayNotHasKey('Content-Range', $plan['headers']);
    }

    public function testFromStartToEnd(): void
    {
        $plan = AudioResponse::plan(1000, 'abc', 'bytes=0-');

        self::assertSame(206, $plan['status']);
        self::assertSame([0, 1000], [$plan['offset'], $plan['length']]);
        self::assertSame('bytes 0-999/1000', $plan['headers']['Content-Range']);
        self::assertSame('1000', $plan['headers']['Content-Length']);
    }

    public function testClosedRange(): void
    {
        $plan = AudioResponse::plan(1000, 'abc', 'bytes=100-199');

        self::assertSame(206, $plan['status']);
        self::assertSame([100, 100], [$plan['offset'], $plan['length']]);
        self::assertSame('bytes 100-199/1000', $plan['headers']['Content-Range']);
        self::assertSame('100', $plan['headers']['Content-Length']);
    }

    public function testEndPastFileIsClamped(): void
    {
        self::assertSame([900, 999], AudioResponse::parse('bytes=900-5000', 1000));
        self::assertSame([0, 0], AudioResponse::parse('bytes=0-0', 1000));
    }

    public function testSuffixRange(): void
    {
        self::assertSame([900, 999], AudioResponse::parse('bytes=-100', 1000));
        self::assertSame([0, 999], AudioResponse::parse('bytes=-5000', 1000));
        self::assertSame('bytes 900-999/1000', AudioResponse::plan(1000, 'abc', 'bytes=-100')['headers']['Content-Range']);
    }

    public function testOutOfRangeIs416(): void
    {
        foreach (['bytes=1000-', 'bytes=1000-1100', 'bytes=-0'] as $range) {
            $plan = AudioResponse::plan(1000, 'abc', $range);

            self::assertSame(416, $plan['status'], $range);
            self::assertSame(0, $plan['length']);
            self::assertSame('bytes */1000', $plan['headers']['Content-Range']);
        }
    }

    public function testUnknownOrMultipleRangesGiveWholeFile(): void
    {
        foreach (['items=0-10', 'bytes=0-10,20-30', 'bytes=10-5', 'bytes=-', 'bytes=abc'] as $range) {
            self::assertNull(AudioResponse::parse($range, 1000), $range);
            self::assertSame(200, AudioResponse::plan(1000, 'abc', $range)['status'], $range);
        }
    }

    public function testNotModified(): void
    {
        self::assertSame(304, AudioResponse::plan(1000, 'abc', null, null, '"abc"')['status']);
        self::assertSame(304, AudioResponse::plan(1000, 'abc', 'bytes=0-1', null, 'W/"x", W/"abc"')['status']);
        self::assertSame(0, AudioResponse::plan(1000, 'abc', null, null, '*')['length']);
        self::assertSame(200, AudioResponse::plan(1000, 'abc', null, null, '"other"')['status']);
    }

    public function testIfRangeWithOtherEtagGivesWholeFile(): void
    {
        self::assertSame(200, AudioResponse::plan(1000, 'abc', 'bytes=0-1', '"old"')['status']);
        self::assertSame(206, AudioResponse::plan(1000, 'abc', 'bytes=0-1', '"abc"')['status']);
    }
}
