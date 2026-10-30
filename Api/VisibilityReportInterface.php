<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Api;

/**
 * Read model for the admin report and for other modules (Byte8 Horizon and
 * Pulsar read this to show the same numbers in their dashboards).
 */
interface VisibilityReportInterface
{
    /**
     * Report for the last N days.
     *
     * @return array{
     *   days: int,
     *   source: string,
     *   source_note: string,
     *   crawlers: array<int, array{id: string, name: string, owner: string, category: string, hits: int, days_seen: int, last_seen: ?string, first_seen: ?string}>,
     *   daily: array<int, array{day: string, crawler: string, hits: int}>,
     *   page_classes: array<int, array{page_class: string, hits: int}>,
     *   top_urls: array<int, array{crawler: string, url_path: string, hits: int}>,
     *   referrals: array<int, array{source: string, name: string, sessions: int, orders: int, revenue: float}>,
     *   generated_at: string
     * }
     */
    public function getReport(int $days = 30): array;
}
