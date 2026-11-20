<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Usamamuneerchaudhary\Adment\Contracts\ManagesAds;
use Usamamuneerchaudhary\Adment\Facades\Ads;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Support\AdsManager;

/** Count queries against the ads table while running the callback. */
function adsQueriesDuring(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    return collect($log)->filter(fn (array $q): bool => str_contains($q['query'], 'from "ads"'))->count();
}

/** Simulate a new request: drop the scoped manager so the next resolve is fresh. */
function freshManager(): AdsManager
{
    app()->forgetScopedInstances();

    /** @var AdsManager */
    return app(ManagesAds::class);
}

it('serves ads from the cache on subsequent requests', function (): void {
    Ad::factory()->atLocation('sidebar')->create();

    freshManager()->display('sidebar');

    $queries = adsQueriesDuring(fn () => freshManager()->display('sidebar'));

    expect($queries)->toBe(0);
});

it('flushes the cache when an ad is saved or deleted', function (): void {
    $ad = Ad::factory()->atLocation('sidebar')->create(['image' => 'ads/one.jpg']);
    freshManager()->display('sidebar');

    $ad->update(['image' => 'ads/two.jpg']);
    expect(freshManager()->display('sidebar'))->toContain('ads/two.jpg');

    $ad->delete();
    expect(freshManager()->display('sidebar'))->toBe('');
});

it('does not invalidate the cache when counters are recorded', function (): void {
    $ad = Ad::factory()->atLocation('sidebar')->create();
    freshManager()->display('sidebar');

    $ad->recordImpression();
    $ad->recordClick();

    expect(adsQueriesDuring(fn () => freshManager()->display('sidebar')))->toBe(0);
});

it('queries every request when the cache is disabled', function (): void {
    config()->set('adment.cache.enabled', false);
    Ad::factory()->atLocation('sidebar')->create();

    freshManager()->display('sidebar');

    expect(adsQueriesDuring(fn () => freshManager()->display('sidebar')))->toBe(1);
});

it('only loads published, unexpired ads', function (): void {
    Ad::factory()->create(['name' => 'live']);
    Ad::factory()->draft()->create(['name' => 'draft']);
    Ad::factory()->expired()->create(['name' => 'expired']);
    Ad::factory()->scheduled()->create(['name' => 'scheduled']);
    Ad::factory()->adsense()->create(['name' => 'adsense']);

    $names = freshManager()->getData(load: true)->pluck('name')->sort()->values()->all();

    // Scheduled ads are loaded (they may start while cached) but filtered at display time.
    expect($names)->toBe(['adsense', 'live', 'scheduled']);
});

it('still honours schedule windows for cached ads', function (): void {
    Ad::factory()->atLocation('sidebar')->create(['starts_at' => now()->addMinutes(10)]);

    expect(freshManager()->display('sidebar'))->toBe('');

    $this->travel(11)->minutes();

    expect(freshManager()->display('sidebar'))->toContain('<picture>');
});

it('flushes the cache on demand via the facade', function (): void {
    Ad::factory()->atLocation('sidebar')->create();
    freshManager()->display('sidebar');

    DB::table('ads')->update(['status' => 'draft']); // bypasses model events

    expect(freshManager()->display('sidebar'))->not->toBe('');

    Ads::flushCache();

    expect(freshManager()->display('sidebar'))->toBe('');
});
