# AI Visibility for Magento 2 / Mage-OS

See which AI crawlers read your store and which shoppers arrive from AI assistants.

Answer engines (ChatGPT, Perplexity, Google AI Overviews, Copilot, Claude) find shops by crawling them. There is no "AI impressions" report anywhere, so the two things a merchant can actually measure are:

1. **Crawler visits** — which AI crawlers came (GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, Googlebot, Bingbot, …), how often, and which pages they read.
2. **AI referrals** — sessions that arrived from an assistant (ChatGPT, Perplexity, Copilot, Claude, Gemini, …) and the orders placed in those sessions.

This module records both, keeps everything in your own database, and shows it under **Marketing › SEO & Search › AI Visibility**. It is free, MIT-licensed, has no dependency on any Byte8 service and never calls home.

## Where the crawler numbers come from

Full-page cache is the trap: with Varnish or Magento's built-in FPC most crawler requests never reach PHP. The module uses the best source available and says so on the report:

| Source | Accuracy | Set-up |
|---|---|---|
| **Web server access log** | complete | Combined log format (nginx and Apache defaults). Set the path(s) under the module config; the PHP user must be able to read them. Rotations are detected. |
| **Cloudflare analytics** | complete, includes edge cache hits | Zone ID + a read-only API token with *Zone › Analytics › Read*. |
| **PHP request counter** | cache misses only | Automatic fallback. The report labels it so nobody mistakes low numbers for low interest. |

`Auto` (the default) picks the first that works, in that order.

## AI referrals

A small script on every page checks `document.referrer` against the known assistant hosts and, only when it matches, sends one beacon per session to the store. Orders placed later in that session are attributed to the assistant. No cookies beyond Magento's own session; the session id is stored as a one-way hash.

Turn it off under **Stores › Configuration › Byte8 › AI Visibility › AI referrals** if you prefer not to track it.

## Install

```bash
composer require byte8/module-ai-visibility
bin/magento module:enable Byte8_AiVisibility
bin/magento setup:upgrade
```

Then configure the data source under **Stores › Configuration › Byte8 › AI Visibility**. Crawler hits are collected every 15 minutes by cron; data is kept for 90 days by default.

## For other modules

`Byte8\AiVisibility\Api\VisibilityReportInterface::getReport(int $days)` returns the same numbers the admin page shows (crawlers, daily series, page classes, top URLs, referrals). `Byte8\AiVisibility\Api\CrawlerRegistryInterface` exposes the crawler and referrer lists and the user-agent matcher. [Byte8 Horizon](https://byte8.io/products/horizon) and [Byte8 Pulsar](https://byte8.io/products/pulsar) read these to show the data in their dashboards; anything else can too.

The crawler list lives in `etc/crawlers.json`. Pull requests adding or correcting entries are welcome.

## Compatibility

Magento Open Source / Adobe Commerce 2.4.x and Mage-OS 1.x–3.x, PHP 8.2 to 8.5. No external PHP dependencies.

## About

Built and maintained by [Byte8](https://byte8.io), makers of monitoring,
deployment and integration tools for Magento, Adobe Commerce and Mage-OS.

## License

MIT — see `LICENSE.txt`.
