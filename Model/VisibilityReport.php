<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Model;

use Byte8\AiVisibility\Api\CrawlerRegistryInterface;
use Byte8\AiVisibility\Api\VisibilityReportInterface;
use Byte8\AiVisibility\Model\ResourceModel\Stats;

class VisibilityReport implements VisibilityReportInterface
{
    public function __construct(
        private readonly Stats $stats,
        private readonly CrawlerRegistryInterface $registry,
        private readonly Collector $collector
    ) {
    }

    public function getReport(int $days = 30): array
    {
        $days = max(1, min(365, $days));
        $from = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify(sprintf('-%d days', $days - 1));
        $fromDay = $from->format('Y-m-d');
        $fromTs = $from->format('Y-m-d 00:00:00');

        $meta = [];
        foreach ($this->registry->getCrawlers() as $c) {
            $meta[$c['id']] = $c;
        }
        $crawlers = [];
        foreach ($this->stats->getCrawlerTotals($fromDay) as $row) {
            $id = (string) $row['crawler'];
            $crawlers[] = [
                'id' => $id,
                'name' => (string) ($meta[$id]['name'] ?? $id),
                'owner' => (string) ($meta[$id]['owner'] ?? ''),
                'category' => (string) ($meta[$id]['category'] ?? 'unknown'),
                'hits' => (int) $row['hits'],
                'days_seen' => (int) $row['days_seen'],
                'first_seen' => $row['first_seen'] !== null ? (string) $row['first_seen'] : null,
                'last_seen' => $row['last_seen'] !== null ? (string) $row['last_seen'] : null,
            ];
        }

        $referrerNames = [];
        foreach ($this->registry->getReferrers() as $r) {
            $referrerNames[$r['id']] = $r['name'];
        }
        $referrals = [];
        foreach ($this->stats->getReferralTotals($fromTs) as $row) {
            $referrals[] = [
                'source' => (string) $row['source'],
                'name' => (string) ($referrerNames[$row['source']] ?? $row['source']),
                'sessions' => (int) $row['sessions'],
                'orders' => (int) $row['orders'],
                'revenue' => (float) $row['revenue'],
            ];
        }

        $sources = $this->stats->getSourcesUsed($fromDay);
        $active = $this->collector->activeSource();

        return [
            'days' => $days,
            'source' => $active,
            'source_note' => $this->sourceNote($active, $sources),
            'crawlers' => $crawlers,
            'daily' => array_map(static fn ($r) => [
                'day' => (string) $r['day'],
                'crawler' => (string) $r['crawler'],
                'hits' => (int) $r['hits'],
            ], $this->stats->getDaily($fromDay)),
            'page_classes' => array_map(static fn ($r) => [
                'page_class' => (string) $r['page_class'],
                'hits' => (int) $r['hits'],
            ], $this->stats->getPageClasses($fromDay)),
            'top_urls' => array_map(static fn ($r) => [
                'crawler' => (string) $r['crawler'],
                'url_path' => (string) $r['url_path'],
                'hits' => (int) $r['hits'],
            ], $this->stats->getTopUrls($fromDay)),
            'referrals' => $referrals,
            'generated_at' => gmdate('c'),
        ];
    }

    /**
     * @param string[] $sourcesUsed
     */
    private function sourceNote(string $active, array $sourcesUsed): string
    {
        $note = match ($active) {
            Config::SOURCE_ACCESS_LOG => 'Counted from the web server access log: every request, cached or not.',
            Config::SOURCE_CLOUDFLARE => 'Counted at the Cloudflare edge: every request, including cache hits.',
            default => 'Counted in PHP: only requests that missed the full-page cache. Real numbers are higher; point the module at the access log for complete counts.',
        };
        if (count($sourcesUsed) > 1) {
            $note .= ' The window mixes sources (' . implode(', ', $sourcesUsed) . ') because the setting changed.';
        }

        return $note;
    }
}
