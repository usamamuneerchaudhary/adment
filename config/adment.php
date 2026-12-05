<?php

declare(strict_types=1);

use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Support\TrafficFilter;

return [
    /*
    |--------------------------------------------------------------------------
    | Ads table name
    |--------------------------------------------------------------------------
    */
    'table' => 'ads',

    /*
    |--------------------------------------------------------------------------
    | Settings table name (key/value store for AdSense settings)
    |--------------------------------------------------------------------------
    */
    'settings_table' => 'ads_settings',

    /*
    |--------------------------------------------------------------------------
    | Daily stats table name
    |--------------------------------------------------------------------------
    */
    'daily_stats_table' => 'ad_daily_stats',

    /*
    |--------------------------------------------------------------------------
    | Registered ad locations
    |--------------------------------------------------------------------------
    | Seed locations here; applications and themes may also register locations
    | at runtime via Ads::registerLocation('sidebar', 'Sidebar').
    */
    'locations' => [
        'not_set' => 'Not set',
        // 'homepage-banner' => 'Homepage banner',
        // 'sidebar' => 'Sidebar',
    ],

    /*
    |--------------------------------------------------------------------------
    | Media
    |--------------------------------------------------------------------------
    */
    'media' => [
        'disk' => env('ADMENT_DISK', 'public'),
        'directory' => 'ads',
    ],

    /*
    |--------------------------------------------------------------------------
    | Click-tracking routes
    |--------------------------------------------------------------------------
    | The obfuscated route renders as /{prefix}-{sha1(key.id)}/{key} so that
    | the destination URL never appears in markup and naive ad blockers do
    | not match on "ads" in the path.
    */
    'routes' => [
        'enabled' => true,
        'click_prefix' => 'ac',
        'impression_prefix' => 'ai',
        'render_prefix' => 'ar',

        // Middleware for the click redirect route.
        'middleware' => ['web'],

        // Middleware for the impression beacon and lazy-render endpoints. Empty by
        // default (no session, cookies or CSRF) so they work on fully cached pages.
        // Abuse is handled by the analytics traffic filter below.
        'public_middleware' => [],

        // Where to send visitors when an ad or its URL cannot be resolved.
        'fallback_redirect' => '/',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cross-request ad cache
    |--------------------------------------------------------------------------
    | Published, unexpired ads are cached so rendering a page doesn't query the
    | ads table. Schedule windows and targeting are still evaluated per request.
    | The cache is flushed automatically when an ad is saved or deleted through
    | Eloquent; call Ads::flushCache() after raw query-builder updates.
    |
    | Multi-tenant apps: register a scope in a service provider so each tenant
    | gets its own entry, e.g. AdCache::scopeUsing(fn () => tenant()?->id).
    */
    'cache' => [
        'enabled' => env('ADMENT_CACHE', true),
        'store' => env('ADMENT_CACHE_STORE'),
        'key' => 'adment.ads',
        'ttl' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rendering
    |--------------------------------------------------------------------------
    | lazy: render every <x-adment::display> as an empty placeholder that is
    | filled per visitor from the render endpoint. Use this when pages are
    | served from a full-page cache / CDN so rotation and targeting keep
    | working. Can be overridden per tag with lazy / :lazy="false".
    */
    'rendering' => [
        'lazy' => env('ADMENT_LAZY', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public JSON API
    |--------------------------------------------------------------------------
    */
    'api' => [
        'enabled' => false,
        'prefix' => 'api/v1',
        'middleware' => ['api'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Model overrides
    |--------------------------------------------------------------------------
    | Swap in your own model (must extend the package model) to add columns,
    | relations, or multi-tenancy scopes.
    */
    'models' => [
        'ad' => Ad::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin panel
    |--------------------------------------------------------------------------
    */
    'panel' => [
        'navigation_group' => 'Marketing',
        'navigation_sort' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */
    'validation' => [
        'order_min' => 0,
        'order_max' => 127,
    ],

    /*
    |--------------------------------------------------------------------------
    | Targeting
    |--------------------------------------------------------------------------
    | Country is resolved from CDN headers (CF-IPCountry, CloudFront-Viewer-
    | Country, X-Country-Code) or a custom country_resolver callable.
    | When the country is unknown and an ad has geo targeting, that ad is
    | excluded (exclude_restricted).
    */
    'targeting' => [
        'country_resolver' => null,
        'unknown_country_behavior' => 'exclude_restricted',
    ],

    /*
    |--------------------------------------------------------------------------
    | Analytics
    |--------------------------------------------------------------------------
    */
    'analytics' => [
        'min_impressions_for_ctr_ranking' => 100,

        // Skip clicks/impressions from crawlers, headless browsers and scripted
        // HTTP clients (matched case-insensitively against the User-Agent).
        // Requests with no User-Agent are always treated as bots when enabled.
        'filter_bots' => true,
        'bot_patterns' => TrafficFilter::DEFAULT_BOT_PATTERNS,

        // Real-browser UA fragments that contain a bot pattern (e.g. "cubot" phones).
        'not_bot_patterns' => TrafficFilter::DEFAULT_NOT_BOT_PATTERNS,

        // Header holding the real visitor IP when you sit behind a CDN or load
        // balancer that Laravel's TrustProxies isn't configured for, e.g.
        // 'CF-Connecting-IP' on Cloudflare. Without it every visitor shares the
        // proxy's IP and the rate limits below throw away real traffic. Only set
        // it when your origin can't be reached except through that proxy.
        'ip_header' => env('ADMENT_IP_HEADER'),

        // Max events counted per visitor IP, per ad, per minute. Extra events are
        // ignored (visitors are still redirected / get a 204). null = unlimited.
        'rate_limits' => [
            'clicks' => 10,
            'impressions' => 60,
        ],

        // Used by `php artisan adment:prune-stats` when --days is not passed.
        'retention_days' => null,

        // Show the per-ad performance panel on the Edit Ad page.
        'show_on_edit_page' => true,
    ],
];
