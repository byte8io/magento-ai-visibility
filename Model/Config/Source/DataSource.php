<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Model\Config\Source;

use Byte8\AiVisibility\Model\Config;
use Magento\Framework\Data\OptionSourceInterface;

class DataSource implements OptionSourceInterface
{
    /**
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::SOURCE_AUTO, 'label' => __('Auto (access log, then Cloudflare, then PHP)')],
            ['value' => Config::SOURCE_ACCESS_LOG, 'label' => __('Web server access log')],
            ['value' => Config::SOURCE_CLOUDFLARE, 'label' => __('Cloudflare analytics')],
            ['value' => Config::SOURCE_PHP, 'label' => __('PHP request counter (cache misses only)')],
        ];
    }
}
