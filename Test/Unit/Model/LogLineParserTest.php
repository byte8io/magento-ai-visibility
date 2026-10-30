<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Test\Unit\Model;

use Byte8\AiVisibility\Model\Source\LogLineParser;
use PHPUnit\Framework\TestCase;

class LogLineParserTest extends TestCase
{
    public function testParsesCombinedFormat(): void
    {
        $line = '66.249.66.1 - - [30/Oct/2026:08:15:02 +0000] "GET /marlboro-gold.html?a=1 HTTP/1.1" 200 51234 "-" "Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)"';
        $parsed = (new LogLineParser())->parse($line);
        self::assertNotNull($parsed);
        self::assertSame('2026-10-30', $parsed['day']);
        self::assertSame('GET', $parsed['method']);
        self::assertSame('/marlboro-gold.html?a=1', $parsed['path']);
        self::assertSame(200, $parsed['status']);
        self::assertStringContainsString('GPTBot', $parsed['user_agent']);
        self::assertSame('2xx', LogLineParser::statusClass(200));
        self::assertSame('4xx', LogLineParser::statusClass(451));
    }

    public function testCommonFormatWithoutAgentAndGarbage(): void
    {
        $parser = new LogLineParser();
        $common = (new LogLineParser())->parse('1.1.1.1 - - [30/Oct/2026:08:15:02 +0100] "HEAD / HTTP/2.0" 304 -');
        self::assertNotNull($common);
        self::assertSame('', $common['user_agent']);
        self::assertNull($parser->parse('not a log line'));
        self::assertNull($parser->parse(''));
    }
}
