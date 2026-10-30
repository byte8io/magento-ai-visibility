<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Model;

use Byte8\AiVisibility\Model\Source\AccessLogSource;
use Byte8\AiVisibility\Model\Source\CloudflareSource;

/**
 * Picks the data source for crawler hits. `auto` = first that works:
 * access log, then Cloudflare, then the PHP request counter (which runs on
 * its own through the frontend observer whenever it is the active source).
 */
class Collector
{
    public function __construct(
        private readonly Config $config,
        private readonly AccessLogSource $accessLog,
        private readonly CloudflareSource $cloudflare
    ) {
    }

    /**
     * The source in effect right now, as a config value.
     */
    public function activeSource(): string
    {
        $configured = $this->config->getSource();
        if ($configured !== Config::SOURCE_AUTO) {
            return $configured;
        }
        if ($this->accessLog->readablePaths() !== []) {
            return Config::SOURCE_ACCESS_LOG;
        }
        if ($this->cloudflare->isConfigured()) {
            return Config::SOURCE_CLOUDFLARE;
        }

        return Config::SOURCE_PHP;
    }

    /**
     * Should the PHP request observer count this request? Only when PHP is
     * the active source, so log and PHP counts never add up twice.
     */
    public function phpCountingActive(): bool
    {
        return $this->config->isEnabled() && $this->activeSource() === Config::SOURCE_PHP;
    }

    /**
     * Run the scheduled pull for the active source; returns lines counted.
     */
    public function collect(): int
    {
        if (!$this->config->isEnabled()) {
            return 0;
        }

        return match ($this->activeSource()) {
            Config::SOURCE_ACCESS_LOG => $this->accessLog->collect(),
            Config::SOURCE_CLOUDFLARE => $this->cloudflare->collect(),
            default => 0,
        };
    }
}
