# Changelog

All notable changes to `adment` are documented here.

## 2.1 — unreleased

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
- `AdsManager::load()` only loads published, unexpired ads, so `getData()` / `getAd()` no longer return drafts.
