<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Usamamuneerchaudhary\Adment\Events\AdClicked;
use Usamamuneerchaudhary\Adment\Events\AdImpressionRecorded;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Models\AdDailyStat;

const BROWSER_UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';

it('redirects bots but does not count their clicks', function (): void {
    Event::fake([AdClicked::class]);
    $ad = Ad::factory()->create(['url' => 'https://example.com/landing']);

    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')
        ->get("/ac-{$ad->randomHash()}/{$ad->key}")
        ->assertRedirect('https://example.com/landing');

    expect($ad->fresh()->clicked)->toBe(0);
    Event::assertNotDispatched(AdClicked::class);
});

it('acknowledges bot impressions without counting them', function (): void {
    Event::fake([AdImpressionRecorded::class]);
    $ad = Ad::factory()->create();

    $this->withHeader('User-Agent', 'HeadlessChrome/120.0')
        ->post("/ai-{$ad->randomHash()}/{$ad->key}")
        ->assertNoContent();

    expect($ad->fresh()->impressions)->toBe(0);
    Event::assertNotDispatched(AdImpressionRecorded::class);
});

it('treats an empty user agent as a bot', function (): void {
    $ad = Ad::factory()->create();

    $this->withHeader('User-Agent', '')
        ->post("/ai-{$ad->randomHash()}/{$ad->key}")
        ->assertNoContent();

    expect($ad->fresh()->impressions)->toBe(0);
});

it('counts bot traffic when bot filtering is disabled', function (): void {
    config()->set('adment.analytics.filter_bots', false);
    $ad = Ad::factory()->create();

    $this->withHeader('User-Agent', 'curl/8.4.0')
        ->post("/ai-{$ad->randomHash()}/{$ad->key}")
        ->assertNoContent();

    expect($ad->fresh()->impressions)->toBe(1);
});

it('rate-limits clicks per visitor and ad but keeps redirecting', function (): void {
    config()->set('adment.analytics.rate_limits.clicks', 3);
    $ad = Ad::factory()->create(['url' => 'https://example.com/landing']);

    foreach (range(1, 5) as $_) {
        $this->withHeader('User-Agent', BROWSER_UA)
            ->get("/ac-{$ad->randomHash()}/{$ad->key}")
            ->assertRedirect('https://example.com/landing');
    }

    expect($ad->fresh()->clicked)->toBe(3)
        ->and(AdDailyStat::query()->where('ad_id', $ad->id)->value('clicks'))->toBe(3);
});

it('rate-limits impressions independently per ad', function (): void {
    config()->set('adment.analytics.rate_limits.impressions', 2);
    $first = Ad::factory()->create();
    $second = Ad::factory()->create();

    foreach (range(1, 4) as $_) {
        $this->withHeader('User-Agent', BROWSER_UA)->post("/ai-{$first->randomHash()}/{$first->key}");
    }

    $this->withHeader('User-Agent', BROWSER_UA)->post("/ai-{$second->randomHash()}/{$second->key}");

    expect($first->fresh()->impressions)->toBe(2)
        ->and($second->fresh()->impressions)->toBe(1);
});

it('does not rate-limit when the limit is null', function (): void {
    config()->set('adment.analytics.rate_limits.impressions', null);
    $ad = Ad::factory()->create();

    foreach (range(1, 70) as $_) {
        $this->withHeader('User-Agent', BROWSER_UA)->post("/ai-{$ad->randomHash()}/{$ad->key}");
    }

    expect($ad->fresh()->impressions)->toBe(70);
});

it('does not count clicks on draft or expired ads but still redirects', function (): void {
    $draft = Ad::factory()->draft()->create(['url' => 'https://example.com/draft']);
    $expired = Ad::factory()->expired()->create(['url' => 'https://example.com/expired']);

    $this->get("/ac-{$draft->randomHash()}/{$draft->key}")->assertRedirect('https://example.com/draft');
    $this->get("/ac-{$expired->randomHash()}/{$expired->key}")->assertRedirect('https://example.com/expired');

    expect($draft->fresh()->clicked)->toBe(0)
        ->and($expired->fresh()->clicked)->toBe(0)
        ->and(AdDailyStat::query()->count())->toBe(0);
});

it('acknowledges impressions for expired ads from stale cached pages without counting them', function (): void {
    $ad = Ad::factory()->expired()->create();

    $this->post("/ai-{$ad->randomHash()}/{$ad->key}")->assertNoContent();

    expect($ad->fresh()->impressions)->toBe(0);
});

it('does not mistake phones whose model name contains "bot" for crawlers', function (): void {
    $ad = Ad::factory()->create();

    $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 12; CUBOT_X50) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36')
        ->post("/ai-{$ad->randomHash()}/{$ad->key}")
        ->assertNoContent();

    expect($ad->fresh()->impressions)->toBe(1);
});

it('rate-limits by the configured client IP header behind a proxy', function (): void {
    config()->set('adment.analytics.ip_header', 'CF-Connecting-IP');
    config()->set('adment.analytics.rate_limits.impressions', 1);
    $ad = Ad::factory()->create();

    // Same proxy address (REMOTE_ADDR), three different visitors.
    foreach (['203.0.113.10', '203.0.113.11', '203.0.113.12'] as $visitor) {
        $this->withHeaders(['User-Agent' => BROWSER_UA, 'CF-Connecting-IP' => $visitor])
            ->post("/ai-{$ad->randomHash()}/{$ad->key}");
    }

    // A repeat from the first visitor is over its limit.
    $this->withHeaders(['User-Agent' => BROWSER_UA, 'CF-Connecting-IP' => '203.0.113.10'])
        ->post("/ai-{$ad->randomHash()}/{$ad->key}");

    expect($ad->fresh()->impressions)->toBe(3);
});

it('ignores an invalid client IP header and falls back to the request IP', function (): void {
    config()->set('adment.analytics.ip_header', 'CF-Connecting-IP');
    config()->set('adment.analytics.rate_limits.impressions', 1);
    $ad = Ad::factory()->create();

    foreach (['not-an-ip', 'also-not-an-ip'] as $value) {
        $this->withHeaders(['User-Agent' => BROWSER_UA, 'CF-Connecting-IP' => $value])
            ->post("/ai-{$ad->randomHash()}/{$ad->key}");
    }

    expect($ad->fresh()->impressions)->toBe(1);
});

it('marks click redirects and impression beacons noindex', function (): void {
    $ad = Ad::factory()->create(['url' => 'https://example.com/landing']);

    $this->withHeader('User-Agent', BROWSER_UA)
        ->get("/ac-{$ad->randomHash()}/{$ad->key}")
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->withHeader('User-Agent', BROWSER_UA)
        ->post("/ai-{$ad->randomHash()}/{$ad->key}")
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('applies the default rate limits when a published config predates them', function (): void {
    config()->set('adment.analytics', ['min_impressions_for_ctr_ranking' => 100]);
    $ad = Ad::factory()->create(['url' => 'https://example.com/landing']);

    foreach (range(1, 12) as $attempt) {
        $this->withHeader('User-Agent', BROWSER_UA)->get("/ac-{$ad->randomHash()}/{$ad->key}")->assertRedirect();
    }

    expect($ad->fresh()->clicked)->toBe(10);
});

it('stays unlimited when the whole rate limit block is null', function (): void {
    config()->set('adment.analytics.rate_limits', null);
    $ad = Ad::factory()->create(['url' => 'https://example.com/landing']);

    foreach (range(1, 12) as $attempt) {
        $this->withHeader('User-Agent', BROWSER_UA)->get("/ac-{$ad->randomHash()}/{$ad->key}")->assertRedirect();
    }

    expect($ad->fresh()->clicked)->toBe(12);
});
