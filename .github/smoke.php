<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * CI smoke test, run against an installed Magento:
 *
 *     php smoke.php <magento root> <access log path>
 *
 * The access log path must be the one set in
 * byte8_ai_visibility/crawlers/access_log_paths and hold exactly two GPTBot
 * requests among other lines. Exits non-zero with a message on the first check that fails.
 */

declare(strict_types=1);

use Byte8\AiVisibility\Api\VisibilityReportInterface;
use Byte8\AiVisibility\Cron\Cleanup;
use Byte8\AiVisibility\Model\Collector;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;

[$root, $logPath] = [$argv[1] ?? '', $argv[2] ?? ''];
if (!is_file($root . '/app/bootstrap.php') || !is_file($logPath)) {
    fwrite(STDERR, "usage: php smoke.php <magento root> <access log path>\n");
    exit(2);
}

require $root . '/app/bootstrap.php';
$objectManager = Bootstrap::create($root, $_SERVER)->getObjectManager();

$check = static function (bool $ok, string $what): void {
    if (!$ok) {
        fwrite(STDERR, "FAILED: {$what}\n");
        exit(1);
    }
    echo "ok: {$what}\n";
};

$resource = $objectManager->get(ResourceConnection::class);
foreach (['byte8_ai_crawler_daily', 'byte8_ai_crawler_url_daily', 'byte8_ai_referral', 'byte8_ai_visibility_state'] as $table) {
    $check($resource->getConnection()->isTableExists($resource->getTableName($table)), "table {$table} exists");
}

$collector = $objectManager->get(Collector::class);
$check($collector->activeSource() === 'access_log', 'the access log is the active source');
$check($collector->collect() === 2, 'the first run counts both crawler requests');
$check($collector->collect() === 0, 'the second run counts nothing new');

$report = $objectManager->get(VisibilityReportInterface::class)->getReport(7);
$gptbot = array_values(array_filter($report['crawlers'], static fn (array $c): bool => $c['id'] === 'gptbot'));
$check(count($gptbot) === 1 && $gptbot[0]['hits'] === 2, 'the report shows two GPTBot hits');

$objectManager->get(Cleanup::class)->execute();
$check(true, 'the cleanup job runs');
