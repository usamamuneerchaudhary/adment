<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Usamamuneerchaudhary\Adment\Enums\AdsenseMode;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Settings\AdsSettings;

it('serves the impression beacon outside the web middleware group (no CSRF or session)', function (): void {
    $middleware = Route::getRoutes()->getByName('adment.impression')->gatherMiddleware();

    expect($middleware)->not->toContain('web');
});

it('renders a lazy placeholder instead of the ad', function (): void {
    Ad::factory()->atLocation('sidebar')->create();

    $html = Blade::render('<x-adment::display location="sidebar" lazy class="my-4" />');

    expect($html)
        ->toContain('data-adment-lazy="/ar?location=sidebar&amp;single=1"')
        ->toContain('class="my-4"')
        ->toContain('wire:ignore')
        ->toContain('window.Adment')
        ->not->toContain('<picture>');
});

it('builds a key-based lazy URL', function (): void {
    $html = Blade::render('<x-adment::display ad-key="HOMEPAGEBNNR" lazy />');

    expect($html)->toContain('data-adment-lazy="/ar?key=HOMEPAGEBNNR"');
});

it('can make every display lazy via config and opt out per tag', function (): void {
    config()->set('adment.rendering.lazy', true);
    Ad::factory()->atLocation('sidebar')->create();

    expect(Blade::render('<x-adment::display location="sidebar" />'))->toContain('data-adment-lazy=')
        ->and(Blade::render('<x-adment::display location="sidebar" :lazy="false" />'))->toContain('<picture>');
});

it('renders a targeted fragment from the lazy endpoint without scripts', function (): void {
    Ad::factory()->atLocation('sidebar')->create(['image' => 'ads/us-only.jpg', 'target_countries' => ['US']]);

    $this->get('/ar?location=sidebar')->assertOk()->assertDontSee('us-only.jpg');

    $response = $this->withHeader('CF-IPCountry', 'US')->get('/ar?location=sidebar');

    $response->assertOk()
        ->assertSee('us-only.jpg')
        ->assertSee('data-adment-impression=', false)
        ->assertDontSee('<script', false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('X-Adment-Fragment', '1');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('renders a fragment by key and returns empty for unknown locations', function (): void {
    $ad = Ad::factory()->create(['image' => 'ads/by-key.jpg']);

    $this->get("/ar?key={$ad->key}")->assertOk()->assertSee('by-key.jpg');
    expect($this->get('/ar?location=nowhere')->getContent())->toBe('');
    expect($this->get('/ar')->getContent())->toBe('');
});

it('rejects malformed render requests without redirecting', function (): void {
    $this->get('/ar?key=bad%20key!')->assertStatus(422);
    $this->get('/ar?location='.str_repeat('a', 200))->assertStatus(422);
});

it('renders adsense units in fragments without the inline push (the loader pushes them)', function (): void {
    app(AdsSettings::class)->updateAdsense(AdsenseMode::Unit, unitClientId: 'ca-pub-1234567890123456');
    Ad::factory()->adsense('1111111111')->atLocation('sidebar')->create();

    $this->get('/ar?location=sidebar')
        ->assertOk()
        ->assertSee('data-ad-slot="1111111111"', false)
        ->assertDontSee('.push(', false);
});

it('marks empty fragments too, and the loader only injects marked responses', function (): void {
    $this->get('/ar?location=sidebar')
        ->assertOk()
        ->assertHeader('X-Adment-Fragment', '1');

    expect(Blade::render('<x-adment::display location="sidebar" lazy />'))
        ->toContain("response.headers.get('X-Adment-Fragment') !== '1'");
});
