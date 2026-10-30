<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Model;

use Byte8\AiVisibility\Api\CrawlerRegistryInterface;

/**
 * Loads etc/crawlers.json. Kept framework-free (plain file read) so the
 * matching logic is unit-testable and reusable from CLI tools.
 */
class CrawlerRegistry implements CrawlerRegistryInterface
{
    /** @var array<int, array<string, mixed>> */
    private array $crawlers = [];

    /** @var array<int, array<string, mixed>> */
    private array $referrers = [];

    private bool $loaded = false;

    /**
     * @param array<string, mixed>|null $data Registry data; null = load etc/crawlers.json.
     */
    public function __construct(private readonly ?array $data = null)
    {
    }

    public function getCrawlers(): array
    {
        $this->load();

        return $this->crawlers;
    }

    public function identify(string $userAgent): ?string
    {
        $this->load();
        $haystack = strtolower($userAgent);
        $best = null;
        $bestLen = 0;
        foreach ($this->crawlers as $crawler) {
            $token = strtolower((string) $crawler['token']);
            if ($token !== '' && str_contains($haystack, $token) && strlen($token) > $bestLen) {
                $best = (string) $crawler['id'];
                $bestLen = strlen($token);
            }
        }

        return $best;
    }

    public function getReferrers(): array
    {
        $this->load();

        return $this->referrers;
    }

    public function identifyReferrer(string $referrerUrl): ?string
    {
        $this->load();
        $url = strtolower(trim($referrerUrl));
        if ($url === '') {
            return null;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $hostAndPath = $host . (string) parse_url($url, PHP_URL_PATH) . '?' . (string) parse_url($url, PHP_URL_QUERY);
        foreach ($this->referrers as $referrer) {
            foreach ($referrer['hosts'] as $pattern) {
                $pattern = strtolower((string) $pattern);
                if (str_contains($pattern, '/')) {
                    if (str_starts_with($hostAndPath, $pattern)) {
                        return (string) $referrer['id'];
                    }
                } elseif ($host === $pattern || str_ends_with($host, '.' . $pattern)) {
                    return (string) $referrer['id'];
                }
            }
        }

        return null;
    }

    public function classifyPath(string $path): string
    {
        $path = strtolower(strtok($path, '?') ?: '/');
        if ($path === '/robots.txt') {
            return 'robots';
        }
        if ($path === '/llms.txt' || $path === '/llms-full.txt' || str_starts_with($path, '/llms/')) {
            return 'llms';
        }
        if (str_contains($path, '/feeds/') || str_ends_with($path, '.xml') || str_ends_with($path, '.csv')) {
            return 'feed';
        }
        if (str_starts_with($path, '/media/') || str_starts_with($path, '/static/')
            || str_starts_with($path, '/pub/media/') || str_starts_with($path, '/pub/static/')
        ) {
            return 'media';
        }
        if (str_starts_with($path, '/catalog/product/') || preg_match('~^/[^/]+(?:/[^/]+)*\.html$~', $path) === 1) {
            // Product URLs are "<key>.html" at the root; category URLs may be
            // nested. Without the URL rewrite table we lean on depth: a single
            // segment ending in .html is far more often a product.
            return substr_count($path, '/') === 1 ? 'product' : 'category';
        }
        if (str_starts_with($path, '/catalog/category/')) {
            return 'category';
        }
        if ($path === '/' || preg_match('~^/[a-z0-9_-]+/?$~', $path) === 1) {
            return 'cms';
        }

        return 'other';
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;
        $data = $this->data;
        if ($data === null) {
            $file = __DIR__ . '/../etc/crawlers.json';
            // phpcs:ignore Magento2.Functions.DiscouragedFunction -- module-local data file, no user path
            $json = is_readable($file) ? file_get_contents($file) : false;
            $data = is_string($json) ? json_decode($json, true) : null;
        }
        if (!is_array($data)) {
            return;
        }
        $this->crawlers = array_values(array_filter(
            (array) ($data['crawlers'] ?? []),
            static fn ($c) => is_array($c) && isset($c['id'], $c['token'])
        ));
        $this->referrers = array_values(array_filter(
            (array) ($data['referrers'] ?? []),
            static fn ($r) => is_array($r) && isset($r['id'], $r['hosts']) && is_array($r['hosts'])
        ));
    }
}
