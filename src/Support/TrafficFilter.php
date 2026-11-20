<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Usamamuneerchaudhary\Adment\Models\Ad;

/**
 * Decides whether a click or impression should be counted.
 *
 * Visitors are never blocked: a filtered click still redirects and a filtered
 * beacon still gets a 204. The event simply isn't recorded, so crawlers and
 * hammering clients can't inflate impressions or CTR.
 */
class TrafficFilter
{
    public const string CLICK = 'clicks';

    public const string IMPRESSION = 'impressions';

    /** @var list<string> */
    public const array DEFAULT_BOT_PATTERNS = [
        'bot', 'crawl', 'spider', 'slurp', 'mediapartners', 'adsbot', 'lighthouse',
        'headlesschrome', 'phantomjs', 'puppeteer', 'playwright', 'selenium',
        'facebookexternalhit', 'embedly', 'preview', 'curl/', 'wget/',
        'python-requests', 'python-urllib', 'go-http-client', 'okhttp', 'java/',
        'libwww', 'httpclient', 'scrapy', 'axios/', 'node-fetch',
    ];

    public function __construct(protected RateLimiter $limiter) {}

    /** Determine whether this event should be recorded for the ad. */
    public function shouldRecord(Request $request, Ad $ad, string $type): bool
    {
        if ($this->isBot($request)) {
            return false;
        }

        return $this->withinRateLimit($request, $ad, $type);
    }

    /** Detect crawlers, headless browsers and scripted HTTP clients from the User-Agent. */
    public function isBot(Request $request): bool
    {
        if (! config('adment.analytics.filter_bots', true)) {
            return false;
        }

        $userAgent = strtolower((string) $request->userAgent());

        if ($userAgent === '') {
            return true;
        }

        /** @var list<string> $patterns */
        $patterns = (array) config('adment.analytics.bot_patterns', self::DEFAULT_BOT_PATTERNS);

        foreach ($patterns as $pattern) {
            if ($pattern !== '' && str_contains($userAgent, strtolower($pattern))) {
                return true;
            }
        }

        return false;
    }

    /** Allow at most N events of a type per visitor IP, per ad, per minute. */
    public function withinRateLimit(Request $request, Ad $ad, string $type): bool
    {
        $max = config("adment.analytics.rate_limits.{$type}");

        if ($max === null || $max === false) {
            return true;
        }

        $key = sprintf('adment:%s:%s:%s', $type, $ad->getKey(), sha1((string) $request->ip()));

        if ($this->limiter->tooManyAttempts($key, (int) $max)) {
            return false;
        }

        $this->limiter->hit($key, 60);

        return true;
    }
}
