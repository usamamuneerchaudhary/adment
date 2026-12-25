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

    /**
     * User-Agent fragments that look like bot patterns but belong to real browsers
     * (e.g. Cubot phones put "CUBOT" in the UA, which contains "bot").
     *
     * @var list<string>
     */
    public const array DEFAULT_NOT_BOT_PATTERNS = [
        'cubot',
    ];

    /** @var array<string, int> */
    public const array DEFAULT_RATE_LIMITS = [
        self::CLICK => 10,
        self::IMPRESSION => 60,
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

        // Strip known human fragments first so they can't trigger a bot pattern.
        /** @var list<string> $humanPatterns */
        $humanPatterns = (array) config('adment.analytics.not_bot_patterns', self::DEFAULT_NOT_BOT_PATTERNS);

        foreach ($humanPatterns as $pattern) {
            if ($pattern !== '') {
                $userAgent = str_replace(strtolower($pattern), '', $userAgent);
            }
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

    /**
     * Allow at most N events of a type per visitor IP, per ad, per minute.
     *
     * A limit of null means unlimited. A limit missing from the config, as in one
     * published before 2.1, uses the default.
     */
    public function withinRateLimit(Request $request, Ad $ad, string $type): bool
    {
        $limits = config('adment.analytics.rate_limits', self::DEFAULT_RATE_LIMITS);

        if (! is_array($limits)) {
            return true;
        }

        $max = array_key_exists($type, $limits) ? $limits[$type] : (self::DEFAULT_RATE_LIMITS[$type] ?? null);

        if ($max === null || $max === false) {
            return true;
        }

        $key = sprintf('adment:%s:%s:%s', $type, $ad->getKey(), sha1((string) $this->visitorIp($request)));

        if ($this->limiter->tooManyAttempts($key, (int) $max)) {
            return false;
        }

        $this->limiter->increment($key, 60);

        return true;
    }

    /**
     * Resolve the visitor IP used for rate limiting.
     *
     * Behind a CDN or load balancer that Laravel doesn't trust, $request->ip() is
     * the proxy's address, shared by thousands of visitors. adment.analytics.ip_header
     * (e.g. CF-Connecting-IP) reads the real client IP instead. Only set it when
     * the origin is reachable exclusively through that proxy, since clients can
     * send the header themselves otherwise.
     */
    public function visitorIp(Request $request): ?string
    {
        $header = config('adment.analytics.ip_header');

        if (is_string($header) && $header !== '') {
            $value = trim(explode(',', (string) $request->headers->get($header, ''))[0]);

            if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
                return $value;
            }
        }

        return $request->ip();
    }
}
