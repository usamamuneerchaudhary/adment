<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Support;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Collection;
use Usamamuneerchaudhary\Adment\Models\Ad;

/**
 * Cross-request cache for the set of candidate (published, unexpired) ads.
 *
 * Schedule windows and targeting are still evaluated per request in memory,
 * so a cached set never shows an ad outside its window. The cache is flushed
 * whenever an ad is saved or deleted through Eloquent.
 *
 * Ads are cached as plain attribute arrays and re-hydrated on read, never as
 * serialized model objects. That keeps the cache working when the application
 * restricts object unserialization (Laravel 13's cache.serializable_classes,
 * which new applications set to false).
 *
 * Multi-tenant applications register a scope with AdCache::scopeUsing() so each
 * tenant gets its own cache entry. Flushing bumps a generation counter, which
 * invalidates every scope at once.
 */
class AdCache
{
    /** @var (Closure(): (string|int|null))|null */
    protected static ?Closure $scopeResolver = null;

    public function __construct(protected CacheFactory $cache) {}

    /**
     * Scope the cache per tenant (or any other partition of your ads).
     *
     * The callback returns a string or int identifying the current scope, or
     * null for the shared, unscoped entry. Pass null to remove the resolver.
     *
     *     AdCache::scopeUsing(fn () => tenant()?->getTenantKey());
     *
     * @param  (Closure(): (string|int|null))|null  $resolver
     */
    public static function scopeUsing(?Closure $resolver): void
    {
        static::$scopeResolver = $resolver;
    }

    /** Determine whether cross-request caching is enabled. */
    public function enabled(): bool
    {
        return (bool) config('adment.cache.enabled', true);
    }

    /**
     * Return the cached ads, resolving them with the callback on a miss.
     *
     * @param  Closure(): Collection<int, Ad>  $resolver
     * @return Collection<int, Ad>
     */
    public function remember(Closure $resolver): Collection
    {
        if (! $this->enabled()) {
            return $resolver();
        }

        $store = $this->store();
        $key = $this->key();

        $rows = $store->get($key);

        // A miss, or an entry written by an older version (a serialized object,
        // possibly unreadable under cache.serializable_classes): rebuild it.
        if (! $this->isRowList($rows)) {
            $rows = $this->dehydrate($resolver());
            $store->put($key, $rows, $this->ttl());
        }

        return $this->hydrate($rows);
    }

    /** Forget the cached ad set for every scope. */
    public function flush(): void
    {
        $store = $this->store();
        $generationKey = $this->generationKey();

        // Bumping the generation changes every scope's key, so tenants other
        // than the current one are invalidated too. add() first because some
        // stores (database) cannot increment a key that does not exist yet.
        $store->add($generationKey, 0);
        $store->increment($generationKey);
    }

    /** Return the scope for the current request, or null when unscoped. */
    public function scope(): ?string
    {
        if (static::$scopeResolver === null) {
            return null;
        }

        $scope = (static::$scopeResolver)();

        return $scope === null || $scope === '' ? null : (string) $scope;
    }

    /**
     * Convert models to plain attribute arrays that survive any cache serializer.
     *
     * @param  Collection<int, Ad>  $ads
     * @return list<array<string, mixed>>
     */
    protected function dehydrate(Collection $ads): array
    {
        return $ads
            ->map(fn (Ad $ad): array => $ad->getAttributes())
            ->values()
            ->all();
    }

    /**
     * Rebuild models from cached attribute arrays without querying the database.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, Ad>
     */
    protected function hydrate(array $rows): Collection
    {
        /** @var class-string<Ad> $model */
        $model = config('adment.models.ad', Ad::class);

        /** @var Collection<int, Ad> */
        return $model::hydrate($rows);
    }

    /** Determine whether a cached value is a list of attribute arrays. */
    protected function isRowList(mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        foreach ($value as $row) {
            if (! is_array($row)) {
                return false;
            }
        }

        return true;
    }

    /** Resolve the configured cache store. */
    protected function store(): Repository
    {
        return $this->cache->store(config('adment.cache.store'));
    }

    /** Return the cache key for the ad set: base, generation, and scope. */
    public function key(): string
    {
        $key = $this->baseKey().':v'.(int) $this->store()->get($this->generationKey(), 0);

        $scope = $this->scope();

        return $scope === null ? $key : $key.':'.$scope;
    }

    /** Return the configured base cache key. */
    protected function baseKey(): string
    {
        return (string) config('adment.cache.key', 'adment.ads');
    }

    /** Return the key holding the cache generation counter. */
    protected function generationKey(): string
    {
        return $this->baseKey().':generation';
    }

    /** Return the cache TTL in seconds. */
    protected function ttl(): int
    {
        return max(1, (int) config('adment.cache.ttl', 3600));
    }
}
