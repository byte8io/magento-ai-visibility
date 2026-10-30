<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Controller\Referral;

use Byte8\AiVisibility\Api\CrawlerRegistryInterface;
use Byte8\AiVisibility\Model\Config;
use Byte8\AiVisibility\Model\ResourceModel\Stats;
use Byte8\AiVisibility\Model\SessionHash;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Beacon target: the storefront script posts the referrer once per session.
 * The referrer is re-checked here against the registry, so a forged request
 * can only ever record a known assistant as the source.
 */
class Track implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly Config $config,
        private readonly CrawlerRegistryInterface $registry,
        private readonly Stats $stats,
        private readonly SessionHash $sessionHash,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store', true);
        if (!$this->config->isReferralTrackingEnabled()) {
            return $result->setData(['recorded' => false]);
        }
        $referrer = (string) $this->request->getParam('r', '');
        $source = $this->registry->identifyReferrer($referrer);
        $hash = $this->sessionHash->current();
        if ($source === null || $hash === null) {
            return $result->setData(['recorded' => false]);
        }
        $landing = (string) $this->request->getParam('p', '');
        $landing = $landing !== '' ? (string) (parse_url($landing, PHP_URL_PATH) ?: '/') : null;
        $this->stats->recordReferral(
            $hash,
            $source,
            $referrer,
            $landing,
            (int) $this->storeManager->getStore()->getId()
        );

        return $result->setData(['recorded' => true]);
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        // Same-origin beacon with no side effect beyond a counter; the
        // referrer is validated server-side.
        return true;
    }
}
