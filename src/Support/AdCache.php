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
 */
class AdCache
{
    public function __construct(protected CacheFactory $cache) {}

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

        /** @var Collection<int, Ad> */
        return $this->store()->remember($this->key(), $this->ttl(), $resolver);
    }

    /** Forget the cached ad set. */
    public function flush(): void
    {
        $this->store()->forget($this->key());
    }

    /** Resolve the configured cache store. */
    protected function store(): Repository
    {
        return $this->cache->store(config('adment.cache.store'));
    }

    /** Return the cache key for the ad set. */
    protected function key(): string
    {
        return (string) config('adment.cache.key', 'adment.ads');
    }

    /** Return the cache TTL in seconds. */
    protected function ttl(): int
    {
        return max(1, (int) config('adment.cache.ttl', 3600));
    }
}
