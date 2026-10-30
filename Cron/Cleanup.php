<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Cron;

use Byte8\AiVisibility\Model\Config;
use Byte8\AiVisibility\Model\ResourceModel\Stats;

class Cleanup
{
    public function __construct(
        private readonly Config $config,
        private readonly Stats $stats
    ) {
    }

    public function execute(): void
    {
        $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify(sprintf('-%d days', $this->config->getRetentionDays()));
        $this->stats->deleteOlderThan($cutoff->format('Y-m-d'), $cutoff->format('Y-m-d H:i:s'));
    }
}
