<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Usamamuneerchaudhary\Adment\Contracts\ManagesAds;
use Usamamuneerchaudhary\Adment\Facades\Ads;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Support\AdCache;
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

it('caches plain attribute arrays, not serialized models', function (): void {
    Ad::factory()->atLocation('sidebar')->create();

    freshManager()->display('sidebar');

    $cached = Cache::get(app(AdCache::class)->key());

    expect($cached)->toBeArray()->toHaveCount(1)
        ->and($cached[0])->toBeArray()->toHaveKey('key');
});

it('works when the application restricts cache unserialization', function (): void {
    // Laravel 13 ships cache.serializable_classes = false: serializing stores turn
    // any cached object into __PHP_Incomplete_Class on read.
    config()->set('cache.stores.array.serialize', true);
    config()->set('cache.serializable_classes', false);
    Cache::purge('array');

    Ad::factory()->atLocation('sidebar')->create(['image' => 'ads/one.jpg']);
    freshManager()->display('sidebar');

    $html = '';
    $queries = adsQueriesDuring(function () use (&$html): void {
        $html = freshManager()->display('sidebar');
    });

    expect($queries)->toBe(0)
        ->and($html)->toContain('ads/one.jpg');
});

it('rebuilds a cache entry that is not a list of attribute arrays', function (): void {
    Ad::factory()->atLocation('sidebar')->create(['image' => 'ads/one.jpg']);

    // e.g. a serialized Collection written by an earlier build.
    Cache::put(app(AdCache::class)->key(), new stdClass, 3600);

    expect(freshManager()->display('sidebar'))->toContain('ads/one.jpg')
        ->and(Cache::get(app(AdCache::class)->key()))->toBeArray();
});

it('keeps a separate cache entry per scope', function (): void {
    $tenant = 'a';
    AdCache::scopeUsing(function () use (&$tenant): string {
        return $tenant;
    });
    Ad::factory()->atLocation('sidebar')->create();

    freshManager()->display('sidebar');

    $tenant = 'b';
    expect(adsQueriesDuring(fn () => freshManager()->display('sidebar')))->toBe(1);

    $tenant = 'a';
    expect(adsQueriesDuring(fn () => freshManager()->display('sidebar')))->toBe(0);
});

it('flushes every scope when an ad is saved', function (): void {
    $tenant = 'a';
    AdCache::scopeUsing(function () use (&$tenant): string {
        return $tenant;
    });
    $ad = Ad::factory()->atLocation('sidebar')->create(['image' => 'ads/one.jpg']);

    freshManager()->display('sidebar');
    $tenant = 'b';
    freshManager()->display('sidebar');

    // Saved while scope "b" is active; scope "a" must not keep serving the old creative.
    $ad->update(['image' => 'ads/two.jpg']);

    $tenant = 'a';
    expect(freshManager()->display('sidebar'))->toContain('ads/two.jpg');
});

it('stops returning an ad by key once it expires while the cache is warm', function (): void {
    $ad = Ad::factory()->create(['expired_at' => now()->addMinutes(10)]);

    expect(freshManager()->getAd($ad->key)?->id)->toBe($ad->id);

    $this->travel(11)->minutes();

    expect(freshManager()->getAd($ad->key))->toBeNull();
});

it('does not return a scheduled ad by key before it starts', function (): void {
    $ad = Ad::factory()->scheduled()->create();

    expect(freshManager()->getAd($ad->key))->toBeNull();
});

it('flushes only after the surrounding transaction commits', function (): void {
    $ad = Ad::factory()->create();
    $keyBefore = app(AdCache::class)->key();

    $keyDuring = DB::transaction(function () use ($ad): string {
        $ad->update(['name' => 'Renamed']);

        return app(AdCache::class)->key();
    });

    expect($keyDuring)->toBe($keyBefore)
        ->and(app(AdCache::class)->key())->not->toBe($keyBefore);
});
