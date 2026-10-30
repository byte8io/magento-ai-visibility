<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

class Config
{
    public const SOURCE_AUTO = 'auto';
    public const SOURCE_ACCESS_LOG = 'access_log';
    public const SOURCE_CLOUDFLARE = 'cloudflare';
    public const SOURCE_PHP = 'php';

    private const XML_ENABLED = 'byte8_ai_visibility/general/enabled';
    private const XML_RETENTION_DAYS = 'byte8_ai_visibility/general/retention_days';
    private const XML_SOURCE = 'byte8_ai_visibility/crawlers/source';
    private const XML_ACCESS_LOG_PATHS = 'byte8_ai_visibility/crawlers/access_log_paths';
    private const XML_CF_ZONE = 'byte8_ai_visibility/crawlers/cloudflare_zone_id';
    private const XML_CF_TOKEN = 'byte8_ai_visibility/crawlers/cloudflare_api_token';
    private const XML_REFERRALS_ENABLED = 'byte8_ai_visibility/referrals/enabled';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED);
    }

    public function getRetentionDays(): int
    {
        return max(7, (int) $this->scopeConfig->getValue(self::XML_RETENTION_DAYS));
    }

    public function getSource(): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_SOURCE);

        return in_array($value, [self::SOURCE_ACCESS_LOG, self::SOURCE_CLOUDFLARE, self::SOURCE_PHP], true)
            ? $value
            : self::SOURCE_AUTO;
    }

    /**
     * @return string[]
     */
    public function getAccessLogPaths(): array
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_ACCESS_LOG_PATHS);
        $paths = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && !str_starts_with($line, '#')) {
                $paths[] = $line;
            }
        }

        return $paths;
    }

    public function getCloudflareZoneId(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_CF_ZONE));
    }

    public function getCloudflareApiToken(): string
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_CF_TOKEN);

        return $raw === '' ? '' : $this->encryptor->decrypt($raw);
    }

    public function isReferralTrackingEnabled(): bool
    {
        return $this->isEnabled() && $this->scopeConfig->isSetFlag(self::XML_REFERRALS_ENABLED);
    }
}
