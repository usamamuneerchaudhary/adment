# Changelog

All notable changes to `adment` are documented here.

## 2.1.2 - unreleased

### Changed
- The Composer download no longer includes tests, CI config or screenshots. It is about 175 KB instead of about 1.8 MB.

## 2.1.1 - 2026-12-05

### Fixed
- `Ads::getAd()` returned ads from the warm cache after they expired (for up to the cache TTL) and before their start date. It now only returns live ads.
- The analytics dashboard totals and chart summed `ad_daily_stats` for every ad in the table. They now only count ads the configured model can see, so a tenant-scoped custom model scopes the dashboard too.
- "Top ads by CTR" failed on connections with a table prefix: the CTR sort used the subquery alias without the prefix that `joinSub()` adds.
- The lazy loader injected any successful response into the slot, so a host route on the same URI, a login redirect or a maintenance page could end up inside an ad. The render endpoint now sends `X-Adment-Fragment: 1` and the loader ignores anything without it. Failed loads now dispatch `adment:empty` (with `detail.error`) so empty slots still collapse.
- GIF creatives used `srcset` width descriptors as breakpoints, so most phones (2x and 3x screens) got the tablet GIF. GIFs now use `<picture>` with media queries, like images.
- Lazy placeholders carry `wire:ignore`, so a Livewire re-render no longer wipes an ad that has already loaded.

### Upgrading
- If you published the views, re-publish or merge `partials/scripts`, `partials/custom-ad` and `components/display`.

## 2.1 - 2026-12-05

### Added
- **Lazy rendering** for full-page caches and CDNs: `<x-adment::display location="…" lazy />` (or `ADMENT_LAZY=true`) renders a placeholder that is filled per visitor from `GET /ar` as it nears the viewport. Dispatches `adment:loaded` / `adment:empty`; re-scans on `livewire:navigated` and Turbo.
- **Cross-request ad cache** (`adment.cache`): published, unexpired ads are cached and flushed automatically on save/delete. `Ads::flushCache()` for raw updates.
- **Traffic filter**: bot / headless / scripted-client User-Agent filtering and per-IP, per-ad rate limits (`adment.analytics.filter_bots`, `bot_patterns`, `rate_limits`). Filtered visitors are still redirected / acknowledged, just not counted.
- **Per-ad performance panel** on the Edit Ad page: 30-day impressions and clicks with sparklines, CTR, lifetime totals.
- **`php artisan adment:prune-stats`** with `--days`, `--pretend` and `analytics.retention_days`.
- **AdSense unit formats**: responsive, in-article, in-feed (with layout key), multiplex and fixed size.
- **Creative alt text and width / height** (prevents layout shift); tablet and mobile **video variants** via `<source media>`.
- Public API now returns `media_type`, `alt_text`, `width`, `height`, `adsense_format`, `adsense_layout_key`.
- Migration `add_adment_2_1_columns`.

### Fixed
- The ad cache stored serialized `Ad` models, which come back as `__PHP_Incomplete_Class` on Laravel 13 apps with the default `cache.serializable_classes = false`, breaking every page that renders an ad. Ads are now cached as plain attribute arrays and re-hydrated; older cache entries are rebuilt automatically.
- The ad cache used one global key, so multi-tenant apps (custom model with a tenant scope) could serve one tenant's ads to another. Register a scope with `AdCache::scopeUsing()`; saving or deleting an ad flushes every scope.
- Rate limits keyed on `$request->ip()` lumped all visitors behind an untrusted CDN into one IP and dropped real traffic. New `analytics.ip_header` (`ADMENT_IP_HEADER`, e.g. `CF-Connecting-IP`).
- The `bot` pattern matched real phones whose model name contains "bot" (e.g. Cubot). New `analytics.not_bot_patterns`.
- Fresh installs failed on `add_adment_analytics_and_targeting_columns` (duplicate columns); it is now guarded and a no-op when the columns exist.
- Only the first AdSense unit on a page filled — `adsense-foot` pushed once; every unit now pushes itself.
- Concurrent first-hits of the day could violate the `(ad_id, date)` unique index; daily stats now use `insertOrIgnore` + atomic increment, without an extra `refresh()` query per hit.
- Clicks and impressions were counted for drafts and expired ads.
- "Top ads by CTR" ranked by lifetime CTR while showing period numbers, and ran two queries per row; it now ranks within the selected range with one aggregate query and respects the configured ad model.
- "Active ads" stat ignored the configured ad model.

### Changed
- Impression beacon and render endpoints run outside the `web` middleware group (`adment.routes.public_middleware`) — no CSRF token or session needed.
- `<x-adment::adsense-foot />` is now a no-op (kept for backwards compatibility).
- Tracked links always carry `rel="nofollow noopener sponsored"`, including same-tab links.
- Click redirects and impression beacons send `X-Robots-Tag: noindex, nofollow`, like the render endpoint.
- Tracked links no longer repeat the creative's alt text as an `aria-label`, so screen readers announce it once.
- `AdsManager::load()` only loads published, unexpired ads, so `getData()` / `getAd()` no longer return drafts.
- CI is now generated by [Slipway](https://github.com/usamamuneerchaudhary/laravel-slipway) from `slipway.php` (`.github/workflows/slipway.yml` replaces `tests.yml`). It adds `composer validate`, `composer audit`, a secret scan, a drift check and a weekly scheduled run to the existing Pint, Larastan and Laravel 12 / 13 test coverage.
