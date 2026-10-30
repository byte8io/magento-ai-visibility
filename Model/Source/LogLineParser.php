<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Model\Source;

/**
 * Parses one access-log line in the combined format nginx and Apache emit by
 * default:
 *
 *   1.2.3.4 - - [30/Oct/2026:08:15:02 +0000] "GET /p.html HTTP/1.1" 200 5120 "-" "Mozilla/5.0 (compatible; GPTBot/1.2)"
 *
 * Returns null for anything else. Framework-free and unit-tested.
 */
class LogLineParser
{
    private const PATTERN = '~^(?P<ip>\S+) \S+ \S+ \[(?P<time>[^\]]+)\] "(?P<method>[A-Z]+) (?P<path>\S+)(?: HTTP/[\d.]+)?" (?P<status>\d{3}) (?:\d+|-)(?: "(?P<referer>[^"]*)" "(?P<ua>[^"]*)")?~';

    /**
     * @return array{day: string, method: string, path: string, status: int, user_agent: string, referer: string}|null
     */
    public function parse(string $line): ?array
    {
        if (preg_match(self::PATTERN, $line, $m) !== 1) {
            return null;
        }
        // 30/Oct/2026:08:15:02 +0000 → 2026-10-30 (log timezone; days roll over
        // with the server clock, which is what the merchant expects to see)
        $day = \DateTimeImmutable::createFromFormat('d/M/Y:H:i:s O', $m['time']);
        if ($day === false) {
            return null;
        }

        return [
            'day' => $day->format('Y-m-d'),
            'method' => $m['method'],
            'path' => $m['path'],
            'status' => (int) $m['status'],
            'user_agent' => $m['ua'] ?? '',
            'referer' => $m['referer'] ?? '',
        ];
    }

    public static function statusClass(int $status): string
    {
        return intdiv($status, 100) . 'xx';
    }
}
