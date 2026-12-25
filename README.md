# Adment - Filament Ad Manager
[![Latest Version on Packagist](https://img.shields.io/packagist/v/usamamuneerchaudhary/adment?style=flat-square&g)](https://packagist.org/packages/usamamuneerchaudhary/adment)
[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/usamamuneerchaudhary/adment/badges/quality-score.png?b=main)](https://scrutinizer-ci.com/g/usamamuneerchaudhary/adment/?branch=main)
[![CodeFactor](https://www.codefactor.io/repository/github/usamamuneerchaudhary/adment/badge)](https://www.codefactor.io/repository/github/usamamuneerchaudhary/adment)
[![Build Status](https://scrutinizer-ci.com/g/usamamuneerchaudhary/adment/badges/build.png?b=main)](https://scrutinizer-ci.com/g/usamamuneerchaudhary/adment/build-status/main)
[![Code Intelligence Status](https://scrutinizer-ci.com/g/usamamuneerchaudhary/adment/badges/code-intelligence.svg?b=main)](https://scrutinizer-ci.com/code-intelligence)
[![Total Downloads](https://img.shields.io/packagist/dt/usamamuneerchaudhary/adment?style=flat-square)](https://packagist.org/packages/usamamuneerchaudhary/adment)
[![Licence](https://img.shields.io/packagist/l/usamamuneerchaudhary/adment?style=flat-square)](https://github.com/usamamuneerchaudhary/adment/blob/HEAD/LICENSE.md)
<img src="public/images/screenshots/adment-1280%20%284%29.png" alt="adment-thumbnail.jpg" class="filament-hidden" />
A simple custom ad & Google AdSense manager for **Filament v5** on **Laravel 12/13** — placements, responsive (and GIF/video) creatives, weighted A/B rotation, scheduling windows, geo/device targeting, impression & CTR analytics, obfuscated click tracking, AdSense Auto Ads & ad units, `ads.txt` management, and an optional public JSON API.

> **Requires:** PHP 8.3+, Laravel 12 or 13, Filament 5 (Livewire 4).

---

## Features

- **Ad placements (locations):** register named slots in config or at runtime; drop ads into any Blade view.
- **Weighted A/B rotation:** when showing a single ad per location, selection is weighted by the ad's **Weight** (`order` column). Higher weight = more likely to be shown.
- **Scheduling windows:** optional `starts_at` and `expired_at` so custom ads only serve inside a time window.
- **Geo & device targeting:** restrict custom ads to ISO country codes (via CDN headers) and/or desktop / tablet / mobile.
- **Media types:** image, GIF, or video creatives for custom ads (desktop / tablet / mobile variants with fallbacks).
- **Impression tracking & CTR:** client viewport beacon (`IntersectionObserver`) records impressions; lifetime counters + daily stats power CTR dashboards.
- **Cache-friendly:** published ads are cached across requests, impression beacons need no CSRF/session, and an optional **lazy mode** fills placements per visitor so rotation and targeting keep working behind full-page caches and CDNs.
- **Trustworthy numbers:** bot / headless / scripted-client filtering and per-IP rate limits before anything is counted.
- **Click tracking:** obfuscated `/ac-{sha1}/{key}` route increments a counter (without touching `updated_at`) and 302s to the destination. The raw destination URL never appears in your markup.
- **Analytics dashboard:** Filament page with impressions/clicks/CTR stats, a daily performance chart, and a top-ads-by-CTR table — plus a per-ad performance panel on every ad's edit page.
- **Google AdSense:** Auto Ads snippet injection (with a strict, security-hardened snippet validator) or per-unit slot rendering — responsive, in-article, in-feed, multiplex, or fixed-size units.
- **`ads.txt` management** from the admin panel.
- **Filament resource:** full CRUD with conditional fields per ad type, filters, impressions, CTR, schedule highlighting.
- **Events:** `AdsLoading`, `AdClicked`, and `AdImpressionRecorded` for analytics/extension packages.
- **Optional public API:** `GET/POST /api/v1/ads` with key filtering.
- **Octane-safe:** services are container-scoped, not singletons.

## Installation

```bash
composer require usamamuneerchaudhary/adment

php artisan vendor:publish --tag=adment-migrations
php artisan migrate

# optional
php artisan vendor:publish --tag=adment-config
php artisan vendor:publish --tag=adment-views
```

Register the plugin in your panel provider:

```php
use Usamamuneerchaudhary\Adment\AdmentPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(AdmentPlugin::make());
        // ->plugin(AdmentPlugin::make()->settingsPage(false)) to hide settings
        // ->plugin(AdmentPlugin::make()->analyticsPage(false)) to hide analytics
}
```

## Registering locations

In `config/adment.php`:

```php
'locations' => [
    'not_set' => 'Not set',
    'homepage-banner' => 'Homepage banner',
    'sidebar' => 'Sidebar',
],
```

Or at runtime (e.g. in a service provider or theme boot):

```php
use Usamamuneerchaudhary\Adment\Facades\Ads;

Ads::registerLocation('footer', 'Footer')
    ->registerLocation('post-content', 'Below post content');
```

## Displaying ads

**Blade components** (recommended):

```blade
{{-- One weighted-random published, in-window, targeted ad from a location --}}
<x-adment::display location="sidebar" />

{{-- All matching ads in a location, ordered by weight --}}
<x-adment::display location="sidebar" :single="false" />

{{-- A specific ad by key, with passthrough attributes --}}
<x-adment::display ad-key="HOMEPAGEBNNR" class="my-4" />
```

**Facade / service:**

```php
Ads::display('sidebar');                 // string of HTML
Ads::displayAds('HOMEPAGEBNNR');         // ?string
Ads::locationHasAds('sidebar');          // bool — for conditional layouts
Ads::getAd('HOMEPAGEBNNR');              // ?Ad model
```

Ads are loaded **once per request** and memoized; `Ads::load(force: true)` refreshes.

### Caching

Published, unexpired ads are cached across requests (`adment.cache`, default 1 hour), so rendering a page doesn't hit the ads table. Schedule windows and targeting are still evaluated on every request. The cache is flushed automatically whenever an ad is saved or deleted through Eloquent; after raw query-builder updates call:

```php
Ads::flushCache();
```

Set `ADMENT_CACHE=false` to disable, or `ADMENT_CACHE_STORE=redis` to pick a store.

Ads are cached as plain attribute arrays and re-hydrated on read, so the cache works with any store and with Laravel 13's `cache.serializable_classes` hardening. No allow-list entry is needed.

**Multi-tenant apps:** if your custom ad model is scoped per tenant, give each tenant its own cache entry in a service provider:

```php
use Usamamuneerchaudhary\Adment\Support\AdCache;

AdCache::scopeUsing(fn () => tenant()?->getTenantKey());
```

Saving or deleting any ad flushes every tenant's entry. If tenancy is identified by middleware, add that middleware to `adment.routes.public_middleware` too, so the lazy-render and beacon endpoints resolve the right tenant.

### Lazy rendering (full-page caches & CDNs)

If your pages are served from a full-page cache (Cloudflare APO, Varnish, `spatie/laravel-responsecache`, static export…), a server-rendered ad is frozen into the cached HTML — every visitor sees the same creative and targeting is lost. Lazy mode renders an empty placeholder instead and fills it per visitor from a tiny endpoint (`GET /ar?location=…`, `Cache-Control: private, no-store`) as it scrolls near the viewport:

```blade
<x-adment::display location="sidebar" lazy class="my-4" />
```

Or make every placement lazy and opt out per tag:

```php
// .env
ADMENT_LAZY=true
```

```blade
<x-adment::display location="hero" :lazy="false" />
```

The placeholder dispatches `adment:loaded` or `adment:empty` (bubbling) so you can collapse empty slots. After client-side navigation that the loader doesn't already listen for (it handles `livewire:navigated` and Turbo), call `window.Adment.scan()`.

Impression beacons no longer need a CSRF token (since 2.1) — the endpoint runs without the `web` middleware group so it keeps working on cached pages.

## Weighted rotation & scheduling

- **Weight** — the Filament **Weight** field maps to the `order` column. Values are treated as a minimum of `1` when picking a single ad for a location.
- **Starts at** — leave empty to start immediately; future values keep the ad out of rotation until then.
- **Ends at** — required for custom ads; past values mark the ad expired.

AdSense units ignore schedule dates and never expire.

## Geo & device targeting

On each custom ad you can set:

- **Countries** — ISO-3166 alpha-2 tags (e.g. `US`, `GB`). Empty = all countries.
- **Devices** — desktop / tablet / mobile checkboxes. Empty = all devices.

Country is resolved from request headers, in order:

1. Configured `adment.targeting.country_resolver` callable (if set)
2. `CF-IPCountry`
3. `CloudFront-Viewer-Country`
4. `X-Country-Code`

When an ad has country targeting and the country cannot be resolved, the ad is **excluded** by default (`unknown_country_behavior` = `exclude_restricted`).

```php
// config/adment.php
'targeting' => [
    'country_resolver' => [\App\Support\CountryResolver::class, 'resolve'],
    'unknown_country_behavior' => 'exclude_restricted',
],
```

`resolve` is a public static method that takes the `Illuminate\Http\Request` and returns an ISO code or `null`. Don't use a closure here: `php artisan config:cache` can't serialize it.

## Media types

Custom ads support:

| Media type | Rendered as |
|------------|-------------|
| Image | Responsive `<picture>` (desktop / tablet / mobile) |
| GIF | Responsive `<picture>` (desktop / tablet / mobile) |
| Video | `<video autoplay muted loop playsinline>` (mp4 / webm) |

Upload accepted types are enforced in Filament based on the selected media type.

Optional **alt text** (defaults to the ad name) and **width / height** are rendered on the creative — set the dimensions to reserve space and avoid layout shift. Video ads use the tablet and mobile uploads as `<source media>` variants. Tracked links always carry `rel="nofollow noopener sponsored"`, as Google requires for paid links.

## Impression tracking & CTR

Custom creatives wrap in a beacon container. When ~50% of the ad is visible, a one-shot `POST` to `/ai-{sha1}/{key}` records an impression (lifetime `impressions` + today's `ad_daily_stats` row) and dispatches `AdImpressionRecorded`.

The beacon route has no session, cookies or CSRF (`adment.routes.public_middleware`, empty by default). Daily stats are written race-safely (`insertOrIgnore` + atomic increment), so concurrent first-hits of the day can't collide on the unique index.

### Traffic filtering

Before a click or impression is counted, Adment drops:

- **Bots** — crawlers, headless browsers and scripted HTTP clients matched against the User-Agent (`adment.analytics.bot_patterns`), plus requests with no User-Agent.
- **Hammering** — more than `rate_limits.clicks` (10) / `rate_limits.impressions` (60) events per visitor IP, per ad, per minute.
- **Ads that aren't live** — drafts, expired or not-yet-started ads (e.g. a beacon from a stale cached page).

Filtered visitors are never blocked: clicks still redirect and beacons still get a `204`. They just aren't counted and no event is dispatched.

```php
'analytics' => [
    'filter_bots' => true,
    'rate_limits' => ['clicks' => 10, 'impressions' => 60], // null = unlimited
],
```

Rate limits need the real visitor IP. Behind a CDN or load balancer, either configure your app's [trusted proxies](https://laravel.com/docs/requests#configuring-trusted-proxies), or point Adment at the CDN's client-IP header:

```php
// .env (only when your origin is reachable exclusively through the CDN)
ADMENT_IP_HEADER=CF-Connecting-IP
```

Otherwise every visitor shares the proxy's IP, and the limits discard genuine clicks and impressions on busy pages.

Some real browsers contain a bot pattern in their User-Agent (Cubot phones send `CUBOT`). Those fragments are listed in `analytics.not_bot_patterns` and are ignored before matching.

CTR is `clicks / impressions × 100`. Open **Ad analytics** in the Marketing nav group for:

- Period totals (impressions, clicks, CTR, active ads)
- Daily impressions & clicks chart
- Top ads by CTR **within the selected range** (respects `analytics.min_impressions_for_ctr_ranking`)

Each custom ad's **edit page** also shows a performance panel: last-30-day impressions and clicks with sparklines, CTR, and lifetime totals (disable with `analytics.show_on_edit_page`).

### Data retention

Daily stats grow by one row per ad per day. Prune old rows (lifetime counters are kept):

```bash
php artisan adment:prune-stats --days=365
php artisan adment:prune-stats --days=365 --pretend   # dry run
```

Or set `adment.analytics.retention_days` and schedule it:

```php
Schedule::command('adment:prune-stats')->daily();
```

## AdSense

Configure in **Ads settings** in the panel (mode: Disabled / Auto Ads / Ad units), then add to your public layout:

```blade
<head>
    ...
    <x-adment::adsense-head />
</head>
<body>
    ...
    <x-adment::adsense-foot />
</body>
```

- **Auto Ads:** paste the exact snippet from AdSense. It's validated hard: a single empty async `<script>` from `pagead2.googlesyndication.com` with a `ca-pub-{16 digits}` client. Inline JS, event handler attributes, a second `src` and any other host are rejected. It is checked again before it is printed.
- **Ad units:** set your `ca-pub-…` client ID, then create ads of type *Google AdSense unit* with a slot ID and a **unit format**. Each unit renders as `<ins class="adsbygoogle">` followed by its own `push()`, so any number of units per page fill correctly. Units never expire. Impressions for AdSense units are not tracked by Adment (AdSense handles its own metrics).

| Unit format | Renders as |
|-------------|------------|
| Display (responsive) | `data-ad-format="auto"` + full-width responsive |
| In-article | `data-ad-layout="in-article"`, `data-ad-format="fluid"` |
| In-feed | `data-ad-format="fluid"` + your **layout key** (required) |
| Multiplex | `data-ad-format="autorelaxed"` |
| Fixed size | `display:inline-block` at your **width × height** (required) |

`<x-adment::adsense-foot />` is no longer needed (units push themselves) but is kept as a no-op so existing layouts don't break.

## Click tracking

Custom ads with a destination URL render links through `/ac-{sha1(key.id)}/{key}`. The handler verifies the hash (`hash_equals`), refuses non-HTTP(S) destinations, increments `clicked` and today's daily click stat without model events or timestamp bumps, dispatches `AdClicked`, and redirects. A legacy `/ads-click/{key}` route is included.

## Public API (optional)

Enable in config (`'api' => ['enabled' => true]`):

```
GET /api/v1/ads
GET /api/v1/ads?keys[]=HOMEPAGEBNNR&keys[]=SIDEBAR00001
```

Returns published, in-window ads ordered by weight, with tracked `link` URLs; the raw destination is never exposed. Each ad includes `media_type`, `alt_text`, `width`, `height`, `adsense_format` and `adsense_layout_key`.

## Extending

- **Custom model:** point `adment.models.ad` at your subclass (add tenancy scopes, relations, etc.).
- **Analytics:** listen to `AdClicked`, `AdImpressionRecorded` (ad, referer, user agent), and `AdsLoading`.
- **Rendering:** publish and override the views, or swap the whole `ManagesAds` binding.
- **Country detection:** set `adment.targeting.country_resolver` to a callable that returns an ISO country code.

## Architecture

```
Blade component / Facade
        │
        ▼
AdsManager (scoped service, per-request memoized)
        │  AdCache: published + unexpired ads, cached across requests
        │  filterDisplayable(): published + schedule window
        │  filterTargeted(): country + device rules
        │  WeightedAdSelector (when single=true)
        ▼
partials/ad-display.blade.php
   ├── adsense-slot.blade.php   (<ins class="adsbygoogle">)
   └── custom-ad.blade.php      (image / gif / video + tracked click URL)
        └── viewport beacon ── POST /ai-… ── AdImpressionController

lazy placeholder ── GET /ar?… ── AdRenderController ── AdsManager::fragment()

AdClickController ── hash check ── TrafficFilter ── recordClick() ── AdClicked ── redirect()->away()
TrafficFilter ── bot UA patterns + per-IP/ad rate limits
AdAnalyticsRecorder ── ads.impressions/clicked + ad_daily_stats (insertOrIgnore + atomic increment)
AdsSettings ── key/value table + forever-cache ── ManageAdsSettings (Filament page)
AdAnalyticsDashboard ── stats / chart / top CTR widgets
```

Design decisions:

- **Contract-first:** everything binds `ManagesAds`, so a Pro/analytics package can decorate or replace the manager without touching consumers.
- **Scoped, not singleton**, for Octane and queue-worker safety.
- **No repository layer:** Eloquent scopes (`displayable()`) are the query API; the manager consumes collections so filtering logic exists exactly once in the model.
- **Viewport beacons over render-time increments** so CTR reflects ads users actually saw.
- **CDN headers for geo** by default (zero new dependencies); swap in MaxMind or similar via `country_resolver`.
- **Settings are dependency-free** (key/value table + cache); swap for `spatie/laravel-settings` if your app standardizes on it.

## Upgrading from 2.0 to 2.1

1. Update the package and republish migrations, then migrate. The new `add_adment_2_1_columns` migration only adds columns that are missing, and the 2.0 upgrade migration is now guarded too (it used to fail on fresh installs):

   ```bash
   composer update usamamuneerchaudhary/adment
   php artisan vendor:publish --tag=adment-migrations
   php artisan migrate
   ```

2. If you published the config, copy the new `cache`, `rendering`, `routes.render_prefix`, `routes.public_middleware` and `analytics.*` keys from the package config (defaults apply if you don't).
3. If you published the views, re-publish or merge: `partials/adsense-slot`, `partials/ad-display`, `partials/custom-ad`, `components/display`, `components/adsense-foot`, and the new `partials/scripts`.
4. You can drop the `<meta name="csrf-token">` requirement and `<x-adment::adsense-foot />` — both are harmless if left in.

Behaviour changes to be aware of:

- `Ads::getData()` and `Ads::getAd()` now only see **published, unexpired** ads (drafts were never displayable).
- Clicks and impressions from bots, from rate-limited clients, and on ads that aren't live are **no longer counted**, so numbers may drop a little compared with 2.0. That's the point.
- If you swapped the `ManagesAds` binding, lazy rendering falls back to your `display()` / `displayAds()`; `flushCache()` and `fragment()` live on `AdsManager`, not the contract.

## Testing

```bash
composer test        # Pest
composer analyse     # PHPStan (larastan, level 6)
composer format      # Pint
```

The suite covers the model (key generation, hash, image fallbacks, scopes, schedule/CTR, click & impression counting), the manager (filtering, weighted selection, targeting, attribute passthrough, AdSense rendering, URL non-leakage), click & impression routes (hash tampering, unsafe URLs, legacy route, daily stats), Blade components (image / GIF / video), targeting & weighted selector units, the public API, the AdSense snippet validator, and the Filament resource + settings page via Livewire.

### CI

The GitHub Actions workflow is generated by [Slipway](https://github.com/usamamuneerchaudhary/laravel-slipway) from `slipway.php`. It runs Pint, Larastan, `composer validate`, `composer audit` and a secret scan; then Pest on PHP 8.3, 8.4 and 8.5 against Laravel 13, and again against Laravel 12.

Never edit `.github/workflows/slipway.yml` by hand. Change `slipway.php`, then:

```bash
composer slipway:compile   # regenerate the workflow
composer slipway:check     # fails if the workflow is out of date (CI runs this too)
```

## Screenshots 
![Screenshot 2026-07-24 at 21.33.29.png](public/images/screenshots/Screenshot%202026-07-24%20at%2021.33.29.png)
![Screenshot 2026-07-24 at 21.33.37.png](public/images/screenshots/Screenshot%202026-07-24%20at%2021.33.37.png)
![Screenshot 2026-07-24 at 21.33.50.png](public/images/screenshots/Screenshot%202026-07-24%20at%2021.33.50.png)
![Screenshot 2026-07-25 at 02.15.51.png](public/images/screenshots/Screenshot%202026-07-25%20at%2002.15.51.png)
## License
[MIT](LICENSE.md)
