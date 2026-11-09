<?php

declare(strict_types=1);

namespace CompanyEnrich\Tests;

use CompanyEnrich\Exception\CompanyEnrichException;
use CompanyEnrich\Internal\NdjsonDecoder;

final class NdjsonDecoderTest extends \PHPUnit\Framework\TestCase
{
    public function testHandlesChunksThatSplitAMultibyteCharacter(): void
    {
        $decoder = new NdjsonDecoder();
        $payload = "{\"domain\":\"café.com\"}\n{\"domain\":\"b.com\"}\r\n\n{\"domain\":\"c.com\"}";
        $split = strpos($payload, "\xC3") + 1;
        $records = [...$decoder->feed(substr($payload, 0, $split)), ...$decoder->feed(substr($payload, $split)), ...$decoder->flush()];
        self::assertSame(['café.com', 'b.com', 'c.com'], array_column($records, 'domain'));
    }

    public function testKeepsUnicodeLineSeparatorsInsideStrings(): void
    {
        $value = "one\u{2028}two\u{0085}three";
        $line = '{"description":"' . $value . "\"}\n";
        self::assertSame([['description' => $value]], (new NdjsonDecoder())->feed($line));
    }

    public function testReportsMalformedRecords(): void
    {
        $this->expectException(CompanyEnrichException::class);
        $this->expectExceptionMessage('invalid NDJSON');
        (new NdjsonDecoder())->feed("not json\n");
    }

    public function testFlushIsEmptyAfterATrailingNewline(): void
    {
        $decoder = new NdjsonDecoder();
        self::assertSame([['a' => 1]], $decoder->feed("{\"a\":1}\n"));
        self::assertSame([], $decoder->flush());
    }

    public function testAnEmptyChunkKeepsThePartialLine(): void
    {
        $decoder = new NdjsonDecoder();
        self::assertSame([], $decoder->feed('{"a"'));
        self::assertSame([], $decoder->feed(''));
        self::assertSame([['a' => 1]], $decoder->feed(":1}\n"));
    }
}
