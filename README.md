# HA Metals | Precious Metals Intelligence Center

[![Source checks](https://github.com/AhmedFarouk/ha-metals/actions/workflows/source-checks.yml/badge.svg)](https://github.com/AhmedFarouk/ha-metals/actions/workflows/source-checks.yml)

**PHP 8 · MySQL · Arabic RTL / English LTR · PWA · REST API**

HA Metals is a self-hosted precious-metals market monitoring application for businesses and developers. It collects, normalizes and presents gold, silver and official exchange-rate observations across Egypt, the United Arab Emirates, Saudi Arabia and the United States. The public homepage defaults to the current-price display.

[العربية](README.ar.md) · [Installation](#installation) · [API](#price-export-api) · [Architecture](#architecture) · [Security](SECURITY.md) · [Changelog](CHANGELOG.md)

## Features

- Current-price display for desktop, shop displays and mobile; adjustable server-rendered page refresh and configurable metrics, purity and asset visibility.
- Bilingual, responsive light/dark interface; Arabic light mode by default.
- Source adapters, weighted market aggregation, freshness/provenance states, source health and scheduled collection.
- Historical time-series, charts, comparison and price calculator.
- Configurable external price API profiles and embeddable widget.
- Administration for markets, data sources, jobs, display settings, branding, ads and SEO metadata.
- SEO/AEO/GEO: canonical URLs, hreflang, sitemap, structured data, visible explanations, and conservative daily optimization informed by consented aggregate analytics and optional Google Search Console metrics.
- Installable PWA, independent privacy preferences and optional analytics.

Prices are informational, not guaranteed live, not executable quotes and not investment advice. Missing or stale data is identified by the application. Third-party sources may change availability or impose usage restrictions. Operators must review provider terms and data-redistribution rights.

## Supported markets

| Market | Currency |
|---|---|
| Egypt (EG) | EGP |
| United Arab Emirates (AE) | AED |
| Saudi Arabia (SA) | SAR |
| United States (US) | USD |

## Installation

### Requirements

- PHP 8.1+ (PHP CLI for maintenance; PDO MySQL, cURL, JSON, mbstring and GD recommended/required by corresponding functionality).
- MySQL 8 or a compatible MariaDB installation with privileges to create and migrate project tables.
- Apache 2.4 with mod_rewrite and the included .htaccess enabled, or equivalent private routing and access restrictions in another web server.
- HTTPS, writable storage directories and configured file permissions; outbound access to enabled providers.

### Setup

1. Obtain the code in a private working directory. Prepare a dedicated database and a least-privilege database account.
2. Copy .env.example to .env; set APP_URL and APP_BASE_PATH to your own deployment, DB_DATABASE, DB_USERNAME, DB_PASSWORD, ADMIN_EMAIL, ADMIN_USERNAME and a strong unique ADMIN_PASSWORD (at least 16 characters). Optional API and OAuth credentials remain blank until configured.
3. Generate independent values for APP_KEY and CRON_TOKEN. Execute the following twice, locally, and store each generated value only in your deployment environment:

       php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'

   Never commit .env. Keep APP_KEY stable after configuration. Set restricted permissions on .env and keep the real values out of logs, public URLs, issues and screenshots.
4. Create writable storage/cache, storage/logs, storage/sessions and public/uploads if missing. Do not make the source tree writable by the web process.
5. Run from the project root:

       php migrate.php

6. Configure the web server and validate the homepage, administrator login and enabled data sources on a staging instance. Never expose app/, database/, storage/, tools/, .git/, .github/, .env or deployment backups. For Git checkouts deployed directly to the web root, verify that accessing these paths returns 403/404.
7. Configure periodic collection via the hosting scheduler. Example (replace paths for your server):

       * * * * * /usr/bin/php /path/to/metals/cron.php
       7 * * * * /usr/bin/php /path/to/metals/seo-cron.php

   Enable GSC synchronization only if authorized OAuth configuration is available. Local SEO optimization also runs through the regular cron. Prefer CLI to token-bearing web maintenance calls.

## Public routes

Paths are relative to APP_BASE_PATH. English equivalents use /en instead of /ar.

- / redirects to /ar/markets/current-price
- /ar/markets — overview
- /ar/markets/current-price — current prices for the configured country
- /ar/markets/current-price/uae — example country display
- /ar/markets/price-api — API reference
- /ar/markets/calculator — calculator
- /sitemap.xml, /robots.txt, /llms.txt — search discovery resources
- /admin — authenticated administration

## Price export API

Example against your own installation (replace the reserved example host):

    GET https://example.com/metals/api/v5/export/prices?country=EG&assets=gold,silver&lang=ar&gold_purity=21&silver_purity=999&metrics=average_buy,average_sell,highest_sell&fx=1

Parameters include country, lang, assets, gold_purity, silver_purity, metrics, gold_metrics, silver_metrics, fx and fx_fields. See the [API documentation](README_API_MANAGER_R10_AR.md) and [current-price integration guide](README_CURRENT_PRICE_API_R8_AR.md). Current-price display settings do not change the export API contract. Treat freshness and basis indicators explicitly; no hard-coded prices are seeded as live observations.

## Architecture

    Browser / PWA / integration client
       -> PHP front controller, public routes and API
       -> market snapshot and comparison services
       -> MySQL current observations, history and configuration
       <- collector / source adapters <- permitted external data providers
       <- scheduled SEO optimizer <- aggregate analytics / optional GSC

| Path | Responsibility |
|---|---|
| app/Core | Routing, configuration, database, schema, security and shared rendering |
| app/Market | Sources, collectors, price quality, series and market services |
| app/Integration | Public export API, profiles and current-price settings |
| app/Admin | Authenticated settings, API manager, SEO and search intelligence |
| app/Analytics | Consented session signals |
| app/Ads, app/Views | Ads and bilingual rendered interface |
| public/assets | CSS, JavaScript, icons and price widgets |
| database | Schema and migration scripts (not a production backup) |
| tools | Source audits, tests and integration example |

## Quality and verification

Run `bash tools/qa.sh` against a configured development/staging installation with PHP, Node and Python. Some tests expect provider/environment configuration; never supply production credentials to CI. The public CI workflow runs syntax and source checks only. A successful static check is not proof of production readiness. PHP/MySQL integration and browser tests must be run separately.

## Documentation

- [SEO / AEO / GEO R12](README_SEO_AEO_GEO_R12_AR.md)
- [Current-price and themes R11](README_CURRENT_PRICE_THEME_R11_AR.md)
- [API Manager R10](README_API_MANAGER_R10_AR.md)
- [Live API R9](README_LIVE_API_R9_AR.md)
- [Upgrade to 5.8.0](README_UPGRADE_5.8_AR.md)
- [Security and privacy](SECURITY.md)
- [Contribution process](CONTRIBUTING.md)

## Status and rights

Public source snapshot: 5.8.0 R12, with publication-specific configuration sanitization. No production database, credentials or operational files are included. The repository is public for inspection; no open-source license has been granted. Any redistribution or licensing permission beyond GitHub's applicable terms must be obtained from the rights holder. Provider names and trademarks belong to their respective owners.

## Related HA projects

- [HA Metals Accounts](https://github.com/AhmedFarouk/ha-metals-accounts) — a self-hosted customer balance ledger for precious metals and cash.
- [HA WhatsApp Price Publisher](https://github.com/AhmedFarouk/ha-whatsapp-price-publisher) — configurable price update publishing based on a JSON price feed.
- [HA HR](https://github.com/AhmedFarouk/hr) — early HR management development prototype.
