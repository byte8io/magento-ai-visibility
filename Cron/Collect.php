<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Cron;

use Byte8\AiVisibility\Model\Collector;
use Psr\Log\LoggerInterface;

class Collect
{
    public function __construct(
        private readonly Collector $collector,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        try {
            $this->collector->collect();
        } catch (\Throwable $e) {
            $this->logger->warning('AI visibility: collection failed: ' . $e->getMessage());
        }
    }
}
