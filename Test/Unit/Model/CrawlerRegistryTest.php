<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Test\Unit\Model;

use Byte8\AiVisibility\Model\CrawlerRegistry;
use PHPUnit\Framework\TestCase;

class CrawlerRegistryTest extends TestCase
{
    public function testBundledRegistryLoadsAndIdentifiesLongestToken(): void
    {
        $registry = new CrawlerRegistry();
        self::assertGreaterThanOrEqual(15, count($registry->getCrawlers()));
        self::assertSame('claude-searchbot', $registry->identify('Mozilla/5.0 (compatible; Claude-SearchBot/1.0)'));
        self::assertSame('claudebot', $registry->identify('Mozilla/5.0 (compatible; ClaudeBot/1.0; +claudebot@anthropic.com)'));
        self::assertSame('gptbot', $registry->identify('mozilla/5.0 applewebkit/537.36 (khtml, like gecko); compatible; gptbot/1.2'));
        self::assertNull($registry->identify('Mozilla/5.0 (Macintosh) Chrome/131.0'));
    }

    public function testReferrerMatching(): void
    {
        $registry = new CrawlerRegistry();
        self::assertSame('chatgpt', $registry->identifyReferrer('https://chatgpt.com/c/abc'));
        self::assertSame('chatgpt', $registry->identifyReferrer('https://chat.openai.com/'));
        self::assertSame('perplexity', $registry->identifyReferrer('https://www.perplexity.ai/search?q=x'));
        self::assertSame('copilot', $registry->identifyReferrer('https://copilot.microsoft.com/'));
        self::assertNull($registry->identifyReferrer('https://www.google.com/'));
        self::assertNull($registry->identifyReferrer('https://notchatgpt.com/'));
        self::assertNull($registry->identifyReferrer(''));
    }

    public function testPathClassification(): void
    {
        $registry = new CrawlerRegistry();
        self::assertSame('robots', $registry->classifyPath('/robots.txt'));
        self::assertSame('llms', $registry->classifyPath('/llms.txt'));
        self::assertSame('product', $registry->classifyPath('/marlboro-gold-stange.html?x=1'));
        self::assertSame('category', $registry->classifyPath('/zigaretten/marlboro.html'));
        self::assertSame('category', $registry->classifyPath('/catalog/category/view/id/5'));
        self::assertSame('media', $registry->classifyPath('/media/catalog/product/a.jpg'));
        self::assertSame('feed', $registry->classifyPath('/media/byte8/feeds/x/google.xml'));
        self::assertSame('cms', $registry->classifyPath('/'));
        self::assertSame('cms', $registry->classifyPath('/about-us'));
        self::assertSame('other', $registry->classifyPath('/checkout/cart/add'));
    }

    public function testCustomDataWithoutFile(): void
    {
        $registry = new CrawlerRegistry([
            'crawlers' => [['id' => 'x', 'name' => 'X', 'owner' => 'o', 'token' => 'XBot', 'category' => 'search', 'docs' => '']],
            'referrers' => [],
        ]);
        self::assertSame('x', $registry->identify('XBot/1.0'));
        self::assertSame([], $registry->getReferrers());
    }
}
