<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Api;

/**
 * The list of AI crawlers and AI assistant referrers this module recognises.
 * Backed by etc/crawlers.json; other modules may read it to label traffic.
 */
interface CrawlerRegistryInterface
{
    /**
     * @return array<int, array{id: string, name: string, owner: string, token: string, category: string, docs: string}>
     */
    public function getCrawlers(): array;

    /**
     * Crawler id for a User-Agent header, or null for browsers and unknown bots.
     * Longer tokens win, so Claude-SearchBot is not reported as ClaudeBot.
     */
    public function identify(string $userAgent): ?string;

    /**
     * @return array<int, array{id: string, name: string, hosts: array<int, string>}>
     */
    public function getReferrers(): array;

    /**
     * Referrer id for a Referer URL from an AI assistant, or null.
     */
    public function identifyReferrer(string $referrerUrl): ?string;

    /**
     * Coarse page class for a request path: product, category, cms, feed,
     * robots, llms, media or other.
     */
    public function classifyPath(string $path): string;
}
