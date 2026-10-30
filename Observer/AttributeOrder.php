<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Observer;

use Byte8\AiVisibility\Model\Config;
use Byte8\AiVisibility\Model\ResourceModel\Stats;
use Byte8\AiVisibility\Model\SessionHash;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * When an order is placed in a session that arrived from an AI assistant,
 * attach the order to that referral row.
 */
class AttributeOrder implements ObserverInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Stats $stats,
        private readonly SessionHash $sessionHash,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        if (!$this->config->isReferralTrackingEnabled()) {
            return;
        }
        try {
            $order = $observer->getEvent()->getData('order');
            if (!$order instanceof Order) {
                return;
            }
            $hash = $this->sessionHash->current();
            if ($hash === null) {
                return;
            }
            $this->stats->attributeOrder($hash, (string) $order->getIncrementId(), (float) $order->getGrandTotal());
        } catch (\Throwable $e) {
            $this->logger->debug('AI visibility: order attribution skipped: ' . $e->getMessage());
        }
    }
}
