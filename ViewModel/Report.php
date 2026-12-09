<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\ViewModel;

use Byte8\AiVisibility\Api\VisibilityReportInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class Report implements ArgumentInterface
{
    /** @var array<string, mixed>|null */
    private ?array $report = null;

    public function __construct(
        private readonly VisibilityReportInterface $visibilityReport,
        private readonly RequestInterface $request
    ) {
    }

    public function getDays(): int
    {
        $days = (int) $this->request->getParam('days', 30);

        return in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    /**
     * @return array<string, mixed>
     */
    public function getReport(): array
    {
        if ($this->report === null) {
            $this->report = $this->visibilityReport->getReport($this->getDays());
        }

        return $this->report;
    }

    public function getTotalHits(): int
    {
        return array_sum(array_column($this->getReport()['crawlers'], 'hits'));
    }

    public function getTotalReferralSessions(): int
    {
        return array_sum(array_column($this->getReport()['referrals'], 'sessions'));
    }

    public function getTotalReferralOrders(): int
    {
        return array_sum(array_column($this->getReport()['referrals'], 'orders'));
    }
}
