<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * All reads and writes for the module's tables. Writes are upserts so the
 * sources can stream aggregates without keeping state in memory.
 */
class Stats
{
    public const TABLE_DAILY = 'byte8_ai_crawler_daily';
    public const TABLE_URL_DAILY = 'byte8_ai_crawler_url_daily';
    public const TABLE_REFERRAL = 'byte8_ai_referral';
    public const TABLE_STATE = 'byte8_ai_visibility_state';

    private const TOP_URLS_PER_CRAWLER_DAY = 50;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Add hits to a (day, crawler, page class, status class, source) bucket.
     */
    public function addHits(
        string $day,
        string $crawler,
        string $pageClass,
        string $statusClass,
        string $source,
        int $hits = 1
    ): void {
        $conn = $this->connection();
        $conn->insertOnDuplicate(
            $this->table(self::TABLE_DAILY),
            [
                'day' => $day,
                'crawler' => $crawler,
                'page_class' => $pageClass,
                'status_class' => $statusClass,
                'source' => $source,
                'hits' => $hits,
            ],
            ['hits' => new \Zend_Db_Expr('hits + VALUES(hits)')]
        );
    }

    public function addUrlHit(string $day, string $crawler, string $urlPath, int $hits = 1): void
    {
        $conn = $this->connection();
        $conn->insertOnDuplicate(
            $this->table(self::TABLE_URL_DAILY),
            [
                'day' => $day,
                'crawler' => $crawler,
                'url_path' => mb_substr($urlPath, 0, 512),
                'hits' => $hits,
            ],
            ['hits' => new \Zend_Db_Expr('hits + VALUES(hits)')]
        );
    }

    /**
     * Keep only the busiest URLs per crawler and day so the table stays small
     * on catalogues with hundreds of thousands of pages.
     */
    public function pruneUrls(string $day): void
    {
        $conn = $this->connection();
        $table = $this->table(self::TABLE_URL_DAILY);
        $crawlers = $conn->fetchCol(
            $conn->select()->from($table, 'crawler')->where('day = ?', $day)->distinct()
        );
        foreach ($crawlers as $crawler) {
            $keep = $conn->fetchCol(
                $conn->select()
                    ->from($table, 'url_path')
                    ->where('day = ?', $day)
                    ->where('crawler = ?', $crawler)
                    ->order('hits DESC')
                    ->limit(self::TOP_URLS_PER_CRAWLER_DAY)
            );
            if ($keep === []) {
                continue;
            }
            $conn->delete($table, [
                'day = ?' => $day,
                'crawler = ?' => $crawler,
                'url_path NOT IN (?)' => $keep,
            ]);
        }
    }

    /**
     * Drop a source's rows for the given days before re-importing cumulative
     * per-day counts (Cloudflare).
     *
     * @param string[] $days
     */
    public function replaceSourceDays(string $source, array $days): void
    {
        if ($days === []) {
            return;
        }
        $this->connection()->delete(
            $this->table(self::TABLE_DAILY),
            ['source = ?' => $source, 'day IN (?)' => $days]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getState(string $key): ?array
    {
        $conn = $this->connection();
        $row = $conn->fetchRow(
            $conn->select()->from($this->table(self::TABLE_STATE))->where('state_key = ?', $key)
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    public function setState(string $key, int $offset, ?string $fingerprint): void
    {
        $this->connection()->insertOnDuplicate(
            $this->table(self::TABLE_STATE),
            ['state_key' => $key, 'offset' => $offset, 'fingerprint' => $fingerprint],
            ['offset', 'fingerprint']
        );
    }

    /**
     * Record a session that arrived from an AI assistant; returns the row id.
     * A session is recorded once.
     */
    public function recordReferral(
        string $sessionHash,
        string $source,
        ?string $referrer,
        ?string $landingPath,
        int $storeId
    ): int {
        $conn = $this->connection();
        $table = $this->table(self::TABLE_REFERRAL);
        $existing = $conn->fetchOne(
            $conn->select()->from($table, 'entity_id')->where('session_hash = ?', $sessionHash)->limit(1)
        );
        if ($existing) {
            return (int) $existing;
        }
        $conn->insert($table, [
            'session_hash' => $sessionHash,
            'source' => $source,
            'referrer' => $referrer !== null ? mb_substr($referrer, 0, 512) : null,
            'landing_path' => $landingPath !== null ? mb_substr($landingPath, 0, 512) : null,
            'store_id' => $storeId,
        ]);

        return (int) $conn->fetchOne('SELECT LAST_INSERT_ID()');
    }

    public function attributeOrder(string $sessionHash, string $incrementId, float $grandTotal): void
    {
        $this->connection()->update(
            $this->table(self::TABLE_REFERRAL),
            ['order_increment_id' => $incrementId, 'order_grand_total' => $grandTotal],
            ['session_hash = ?' => $sessionHash, 'order_increment_id IS NULL']
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getCrawlerTotals(string $fromDay): array
    {
        $conn = $this->connection();
        $select = $conn->select()
            ->from($this->table(self::TABLE_DAILY), [
                'crawler',
                'hits' => new \Zend_Db_Expr('SUM(hits)'),
                'days_seen' => new \Zend_Db_Expr('COUNT(DISTINCT day)'),
                'first_seen' => new \Zend_Db_Expr('MIN(day)'),
                'last_seen' => new \Zend_Db_Expr('MAX(day)'),
            ])
            ->where('day >= ?', $fromDay)
            ->group('crawler')
            ->order('hits DESC');

        return $conn->fetchAll($select);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getDaily(string $fromDay): array
    {
        $conn = $this->connection();
        $select = $conn->select()
            ->from($this->table(self::TABLE_DAILY), ['day', 'crawler', 'hits' => new \Zend_Db_Expr('SUM(hits)')])
            ->where('day >= ?', $fromDay)
            ->group(['day', 'crawler'])
            ->order('day ASC');

        return $conn->fetchAll($select);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPageClasses(string $fromDay): array
    {
        $conn = $this->connection();
        $select = $conn->select()
            ->from($this->table(self::TABLE_DAILY), ['page_class', 'hits' => new \Zend_Db_Expr('SUM(hits)')])
            ->where('day >= ?', $fromDay)
            ->group('page_class')
            ->order('hits DESC');

        return $conn->fetchAll($select);
    }

    /**
     * @return string[]
     */
    public function getSourcesUsed(string $fromDay): array
    {
        $conn = $this->connection();

        return $conn->fetchCol(
            $conn->select()->from($this->table(self::TABLE_DAILY), 'source')->where('day >= ?', $fromDay)->distinct()
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTopUrls(string $fromDay, int $limit = 50): array
    {
        $conn = $this->connection();
        $select = $conn->select()
            ->from($this->table(self::TABLE_URL_DAILY), ['crawler', 'url_path', 'hits' => new \Zend_Db_Expr('SUM(hits)')])
            ->where('day >= ?', $fromDay)
            ->group(['crawler', 'url_path'])
            ->order('hits DESC')
            ->limit($limit);

        return $conn->fetchAll($select);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getReferralTotals(string $from): array
    {
        $conn = $this->connection();
        $select = $conn->select()
            ->from($this->table(self::TABLE_REFERRAL), [
                'source',
                'sessions' => new \Zend_Db_Expr('COUNT(*)'),
                'orders' => new \Zend_Db_Expr('SUM(order_increment_id IS NOT NULL)'),
                'revenue' => new \Zend_Db_Expr('COALESCE(SUM(order_grand_total), 0)'),
            ])
            ->where('created_at >= ?', $from)
            ->group('source')
            ->order('sessions DESC');

        return $conn->fetchAll($select);
    }

    public function deleteOlderThan(string $day, string $timestamp): void
    {
        $conn = $this->connection();
        $conn->delete($this->table(self::TABLE_DAILY), ['day < ?' => $day]);
        $conn->delete($this->table(self::TABLE_URL_DAILY), ['day < ?' => $day]);
        $conn->delete($this->table(self::TABLE_REFERRAL), ['created_at < ?' => $timestamp]);
    }

    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
