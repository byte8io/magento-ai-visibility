<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\ViewModel;

use Byte8\AiVisibility\Api\CrawlerRegistryInterface;
use Byte8\AiVisibility\Model\Config;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class Beacon implements ArgumentInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly CrawlerRegistryInterface $registry,
        private readonly UrlInterface $url,
        private readonly Json $json
    ) {
    }

    public function isActive(): bool
    {
        return $this->config->isReferralTrackingEnabled();
    }

    public function getTrackUrl(): string
    {
        return $this->url->getUrl('byte8ai/referral/track');
    }

    /**
     * JSON array of host patterns; the script only calls home when the
     * referrer matches one, so ordinary visits cost nothing.
     */
    public function getHostsJson(): string
    {
        $hosts = [];
        foreach ($this->registry->getReferrers() as $r) {
            foreach ($r['hosts'] as $h) {
                $hosts[] = (string) $h;
            }
        }

        return $this->json->serialize($hosts);
    }
}
