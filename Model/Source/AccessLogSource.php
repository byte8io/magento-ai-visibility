<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Model\Source;

use Byte8\AiVisibility\Api\CrawlerRegistryInterface;
use Byte8\AiVisibility\Model\Config;
use Byte8\AiVisibility\Model\ResourceModel\Stats;
use Magento\Framework\Filesystem\Driver\File;
use Psr\Log\LoggerInterface;

/**
 * Reads the web server access log incrementally and counts AI crawler lines.
 *
 * Per file it remembers the byte offset and a fingerprint (inode); when the
 * file is rotated (smaller than the offset or a new inode) it starts from
 * zero again. Lines are aggregated in memory per run and written as upserts,
 * so a 15-minute window of a busy log is a handful of queries.
 */
class AccessLogSource
{
    private const MAX_BYTES_PER_RUN = 64 * 1024 * 1024;

    public function __construct(
        private readonly Config $config,
        private readonly CrawlerRegistryInterface $registry,
        private readonly LogLineParser $parser,
        private readonly Stats $stats,
        private readonly File $file,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Paths from config that exist and are readable.
     *
     * @return string[]
     */
    public function readablePaths(): array
    {
        $paths = [];
        foreach ($this->config->getAccessLogPaths() as $path) {
            try {
                if ($this->file->isExists($path) && $this->file->isReadable($path)) {
                    $paths[] = $path;
                }
            } catch (\Throwable) {
                // treat as unreadable
            }
        }

        return $paths;
    }

    /**
     * Process every readable log; returns the number of crawler lines counted.
     */
    public function collect(): int
    {
        $total = 0;
        foreach ($this->readablePaths() as $path) {
            try {
                $total += $this->collectFile($path);
            } catch (\Throwable $e) {
                $this->logger->warning('AI visibility: access log read failed', ['path' => $path, 'error' => $e->getMessage()]);
            }
        }

        return $total;
    }

    private function collectFile(string $path): int
    {
        $state = $this->stats->getState('file:' . $path);
        $offset = $state !== null ? (int) $state['offset'] : 0;
        $fingerprint = $state['fingerprint'] ?? null;

        $stat = $this->file->stat($path);
        $size = (int) ($stat['size'] ?? 0);
        $inode = isset($stat['ino']) ? (string) $stat['ino'] : null;
        if ($size < $offset || ($inode !== null && $fingerprint !== null && $inode !== $fingerprint)) {
            // rotated or truncated
            $offset = 0;
        }
        if ($size === $offset) {
            $this->stats->setState('file:' . $path, $offset, $inode);
            return 0;
        }

        $handle = $this->file->fileOpen($path, 'r');
        $this->file->fileSeek($handle, $offset);
        $buckets = [];
        $urls = [];
        $days = [];
        $read = 0;
        $counted = 0;
        $limit = min($size, $offset + self::MAX_BYTES_PER_RUN);
        $position = $offset;
        while ($position < $limit) {
            // Without a line ending the driver returns the whole 64 KB window as one
            // "line", and only the first request in it would be counted.
            $line = $this->file->fileReadLine($handle, 65536, "\n");
            $after = (int) $this->file->fileTell($handle);
            $consumed = $after - $position;
            if ($consumed <= 0) {
                break;
            }
            if ($consumed === strlen($line) && $after >= $size) {
                // The last line has no line break yet: the web server is still
                // writing it. Leave it for the next run.
                break;
            }
            $position = $after;
            $read += $consumed;
            $parsed = $this->parser->parse($line);
            if ($parsed === null) {
                continue;
            }
            $crawler = $this->registry->identify($parsed['user_agent']);
            if ($crawler === null) {
                continue;
            }
            $pageClass = $this->registry->classifyPath($parsed['path']);
            $statusClass = LogLineParser::statusClass($parsed['status']);
            $key = implode('|', [$parsed['day'], $crawler, $pageClass, $statusClass]);
            $buckets[$key] = ($buckets[$key] ?? 0) + 1;
            if (in_array($pageClass, ['product', 'category', 'cms', 'llms', 'feed'], true) && $parsed['status'] < 400) {
                $urlKey = implode('|', [$parsed['day'], $crawler, strtok($parsed['path'], '?') ?: '/']);
                $urls[$urlKey] = ($urls[$urlKey] ?? 0) + 1;
            }
            $days[$parsed['day']] = true;
            $counted++;
        }
        $this->file->fileClose($handle);

        foreach ($buckets as $key => $hits) {
            [$day, $crawler, $pageClass, $statusClass] = explode('|', $key);
            $this->stats->addHits($day, $crawler, $pageClass, $statusClass, Config::SOURCE_ACCESS_LOG, $hits);
        }
        foreach ($urls as $key => $hits) {
            [$day, $crawler, $urlPath] = explode('|', $key, 3);
            $this->stats->addUrlHit($day, $crawler, $urlPath, $hits);
        }
        foreach (array_keys($days) as $day) {
            $this->stats->pruneUrls($day);
        }
        $this->stats->setState('file:' . $path, $position, $inode);
        if ($read > 0) {
            $this->logger->debug('AI visibility: access log window read', ['path' => $path, 'bytes' => $read, 'crawler_lines' => $counted]);
        }

        return $counted;
    }
}
