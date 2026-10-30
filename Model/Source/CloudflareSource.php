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
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

/**
 * Counts crawler requests at the Cloudflare edge through the zone analytics
 * GraphQL API, which includes requests served from cache that never reach
 * the origin. Needs a token with Zone › Analytics › Read.
 *
 * One query per run covers the last two days grouped by day and user agent;
 * the user agent is matched against the registry here, so no crawler list
 * has to be maintained in the query.
 */
class CloudflareSource
{
    private const ENDPOINT = 'https://api.cloudflare.com/client/v4/graphql';
    private const QUERY = <<<'GRAPHQL'
query ($zone: String!, $since: Date!, $until: Date!) {
  viewer {
    zones(filter: { zoneTag: $zone }) {
      httpRequestsAdaptiveGroups(
        limit: 5000
        filter: { date_geq: $since, date_leq: $until }
        orderBy: [count_DESC]
      ) {
        count
        dimensions { date userAgent clientRequestPath edgeResponseStatus }
      }
    }
  }
}
GRAPHQL;

    public function __construct(
        private readonly Config $config,
        private readonly CrawlerRegistryInterface $registry,
        private readonly Stats $stats,
        private readonly Curl $curl,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->config->getCloudflareZoneId() !== '' && $this->config->getCloudflareApiToken() !== '';
    }

    /**
     * Replace today's and yesterday's Cloudflare-sourced rows with fresh
     * counts (the API is cumulative per day, so upserting would double count).
     */
    public function collect(): int
    {
        if (!$this->isConfigured()) {
            return 0;
        }
        $until = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $since = $until->modify('-1 day');
        $variables = [
            'zone' => $this->config->getCloudflareZoneId(),
            'since' => $since->format('Y-m-d'),
            'until' => $until->format('Y-m-d'),
        ];
        try {
            $this->curl->addHeader('Authorization', 'Bearer ' . $this->config->getCloudflareApiToken());
            $this->curl->addHeader('Content-Type', 'application/json');
            $this->curl->setTimeout(20);
            $this->curl->post(self::ENDPOINT, $this->json->serialize(['query' => self::QUERY, 'variables' => $variables]));
            if ($this->curl->getStatus() !== 200) {
                $this->logger->warning('AI visibility: Cloudflare analytics returned HTTP ' . $this->curl->getStatus());
                return 0;
            }
            $data = $this->json->unserialize($this->curl->getBody());
        } catch (\Throwable $e) {
            $this->logger->warning('AI visibility: Cloudflare analytics failed', ['error' => $e->getMessage()]);
            return 0;
        }
        $groups = $data['data']['viewer']['zones'][0]['httpRequestsAdaptiveGroups'] ?? [];
        if (!is_array($groups)) {
            return 0;
        }

        $buckets = [];
        $urls = [];
        $counted = 0;
        foreach ($groups as $group) {
            $dims = $group['dimensions'] ?? [];
            $crawler = $this->registry->identify((string) ($dims['userAgent'] ?? ''));
            if ($crawler === null) {
                continue;
            }
            $count = (int) ($group['count'] ?? 0);
            $day = (string) ($dims['date'] ?? $until->format('Y-m-d'));
            $path = (string) ($dims['clientRequestPath'] ?? '/');
            $status = (int) ($dims['edgeResponseStatus'] ?? 200);
            $pageClass = $this->registry->classifyPath($path);
            $key = implode('|', [$day, $crawler, $pageClass, LogLineParser::statusClass($status)]);
            $buckets[$key] = ($buckets[$key] ?? 0) + $count;
            if ($status < 400 && in_array($pageClass, ['product', 'category', 'cms', 'llms', 'feed'], true)) {
                $urlKey = implode('|', [$day, $crawler, $path]);
                $urls[$urlKey] = ($urls[$urlKey] ?? 0) + $count;
            }
            $counted += $count;
        }

        $this->stats->replaceSourceDays(Config::SOURCE_CLOUDFLARE, [$since->format('Y-m-d'), $until->format('Y-m-d')]);
        foreach ($buckets as $key => $hits) {
            [$day, $crawler, $pageClass, $statusClass] = explode('|', $key);
            $this->stats->addHits($day, $crawler, $pageClass, $statusClass, Config::SOURCE_CLOUDFLARE, $hits);
        }
        foreach ($urls as $key => $hits) {
            [$day, $crawler, $urlPath] = explode('|', $key, 3);
            $this->stats->addUrlHit($day, $crawler, $urlPath, $hits);
        }
        foreach ([$since->format('Y-m-d'), $until->format('Y-m-d')] as $day) {
            $this->stats->pruneUrls($day);
        }

        return $counted;
    }
}
