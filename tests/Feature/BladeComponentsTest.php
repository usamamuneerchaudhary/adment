<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Blade;
use Usamamuneerchaudhary\Adment\Enums\AdsenseMode;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Settings\AdsSettings;

it('renders an ad by location through the blade component', function (): void {
    Ad::factory()->atLocation('sidebar')->create(['image' => 'ads/banner.jpg']);

    $html = Blade::render('<x-adment::display location="sidebar" />');

    expect($html)
        ->toContain('<picture>')
        ->toContain('ads/banner.jpg');
});

it('renders an ad by key through the blade component', function (): void {
    $ad = Ad::factory()->create(['image' => 'ads/keyed.jpg']);

    $html = Blade::render('<x-adment::display :ad-key="$key" />', ['key' => $ad->key]);

    expect($html)->toContain('ads/keyed.jpg');
});

it('renders nothing for an empty location', function (): void {
    $html = Blade::render('<x-adment::display location="sidebar" />');

    expect(trim($html))->toBe('');
});

it('injects the auto ads snippet in head when mode is auto', function (): void {
    $snippet = '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-1234567890123456" crossorigin="anonymous"></script>';
    app(AdsSettings::class)->updateAdsense(AdsenseMode::Auto, autoSnippet: $snippet);

    $html = Blade::render('<x-adment::adsense-head />');

    expect($html)->toContain('ca-pub-1234567890123456');
});

it('injects the unit loader in head when mode is unit; the foot is now a no-op', function (): void {
    app(AdsSettings::class)->updateAdsense(AdsenseMode::Unit, unitClientId: 'ca-pub-1234567890123456');

    $head = Blade::render('<x-adment::adsense-head />');
    $foot = Blade::render('<x-adment::adsense-foot />');

    // Since 2.1 each unit pushes itself, so the foot must not push again.
    expect($head)->toContain('adsbygoogle.js?client=ca-pub-1234567890123456')
        ->and(trim($foot))->toBe('');
});

it('injects nothing when mode is none', function (): void {
    $head = Blade::render('<x-adment::adsense-head />');
    $foot = Blade::render('<x-adment::adsense-foot />');

    expect(trim($head))->toBe('')
        ->and(trim($foot))->toBe('');
});

it('renders gif creatives with per-breakpoint sources so phones get the mobile variant', function (): void {
    Ad::factory()->gif()->atLocation('sidebar')->create([
        'image' => 'ads/banner.gif',
        'tablet_image' => 'ads/banner-tablet.gif',
        'mobile_image' => 'ads/banner-mobile.gif',
    ]);

    $html = Blade::render('<x-adment::display location="sidebar" />');

    expect($html)
        ->toContain('<picture>')
        ->toContain('<img')
        ->toMatch('#<source media="\\(max-width: 767px\\)" srcset="[^"]*ads/banner-mobile\\.gif">#')
        ->toMatch('#<source media="\\(min-width: 768px\\)" srcset="[^"]*ads/banner-tablet\\.gif">#')
        ->not->toContain(' 767w');
});

it('renders video creatives as a video tag', function (): void {
    Ad::factory()->video()->atLocation('sidebar')->create(['image' => 'ads/banner.mp4']);

    $html = Blade::render('<x-adment::display location="sidebar" />');

    expect($html)
        ->toContain('<video')
        ->toContain('ads/banner.mp4')
        ->not->toContain('<picture>');
});

it('renders ads with a direct link and no beacon when the tracking routes are disabled', function (): void {
    app('router')->setRoutes(new RouteCollection);
    Ad::factory()->atLocation('sidebar')->create(['image' => 'ads/banner.jpg', 'url' => 'https://example.com/landing']);

    $html = Blade::render('<x-adment::display location="sidebar" />');

    expect($html)
        ->toContain('ads/banner.jpg')
        ->toContain('href="https://example.com/landing"')
        ->not->toContain('data-adment-impression="');
});

it('never links to an unsafe destination when the tracking routes are disabled', function (): void {
    app('router')->setRoutes(new RouteCollection);
    $ad = Ad::factory()->create(['url' => 'javascript:alert(1)']);

    expect($ad->click_url)->toBeNull();
});
