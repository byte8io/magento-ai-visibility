<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Observer;

use Byte8\AiVisibility\Api\CrawlerRegistryInterface;
use Byte8\AiVisibility\Model\Collector;
use Byte8\AiVisibility\Model\Config;
use Byte8\AiVisibility\Model\ResourceModel\Stats;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

/**
 * PHP fallback source: counts crawler requests that reach the application.
 * Pages served by Varnish or the built-in full-page cache never get here,
 * which is why this is the last choice. One cheap string match per request;
 * one upsert per crawler request.
 */
class CountCrawlerRequest implements ObserverInterface
{
    public function __construct(
        private readonly Collector $collector,
        private readonly CrawlerRegistryInterface $registry,
        private readonly Stats $stats,
        private readonly RequestInterface $request,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        if (!$this->request instanceof HttpRequest) {
            return;
        }
        try {
            $userAgent = (string) $this->request->getHeader('User-Agent');
            if ($userAgent === '' || !$this->collector->phpCountingActive()) {
                return;
            }
            $crawler = $this->registry->identify($userAgent);
            if ($crawler === null) {
                return;
            }
            $path = (string) $this->request->getRequestUri();
            $day = gmdate('Y-m-d');
            $pageClass = $this->registry->classifyPath($path);
            // The response status is unknown at predispatch; 2xx is the
            // overwhelming case for a routed request.
            $this->stats->addHits($day, $crawler, $pageClass, '2xx', Config::SOURCE_PHP);
            if (in_array($pageClass, ['product', 'category', 'cms', 'llms', 'feed'], true)) {
                $this->stats->addUrlHit($day, $crawler, strtok($path, '?') ?: '/');
            }
        } catch (\Throwable $e) {
            $this->logger->debug('AI visibility: request count skipped: ' . $e->getMessage());
        }
    }
}
