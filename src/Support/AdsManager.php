<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Support;

use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Usamamuneerchaudhary\Adment\Contracts\ManagesAds;
use Usamamuneerchaudhary\Adment\Enums\AdType;
use Usamamuneerchaudhary\Adment\Events\AdsLoading;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Settings\AdsSettings;

class AdsManager implements ManagesAds
{
    /** @var Collection<int, Ad> */
    protected Collection $data;

    protected bool $loaded = false;

    /** @var array<string, string> */
    protected array $locations;

    protected AdCache $cache;

    /** Create a new ads manager with view rendering and settings access. */
    public function __construct(
        protected ViewFactory $view,
        protected AdsSettings $settings,
        protected AdTargeting $targeting = new AdTargeting,
        protected WeightedAdSelector $weightedSelector = new WeightedAdSelector,
        ?AdCache $cache = null,
    ) {
        $this->cache = $cache ?? app(AdCache::class);
        $this->data = new Collection;
        /** @var array<string, string> $locations */
        $locations = (array) config('adment.locations', ['not_set' => 'Not set']);
        $this->locations = $locations;
    }

    /** Register a named placement location for ads. */
    public function registerLocation(string $key, string $name): static
    {
        $this->locations[$key] = $name;

        return $this;
    }

    /**
     * Return all registered location keys mapped to display names.
     *
     * @return array<string, string>
     */
    public function getLocations(): array
    {
        return $this->locations + ['not_set' => __('Not set')];
    }

    /**
     * Load candidate ads into the in-memory collection.
     *
     * Only published ads that have not expired are loaded (drafts and expired
     * ads can never be displayed). The set is cached across requests via
     * AdCache; schedule windows and targeting are still evaluated per request.
     */
    public function load(bool $force = false): static
    {
        if ($this->loaded && ! $force) {
            return $this;
        }

        $this->data = $this->cache->remember(fn (): Collection => $this->queryCandidates());
        $this->loaded = true;

        AdsLoading::dispatch($this->data);

        return $this;
    }

    /** Forget the cross-request ad cache and the in-memory set. */
    public function flushCache(): static
    {
        $this->cache->flush();
        $this->data = new Collection;
        $this->loaded = false;

        return $this;
    }

    /**
     * Query published ads that are AdSense units or have not yet expired.
     *
     * @return Collection<int, Ad>
     */
    protected function queryCandidates(): Collection
    {
        /** @var class-string<Ad> $model */
        $model = config('adment.models.ad', Ad::class);

        return $model::query()
            ->published()
            ->where(function (Builder $query): void {
                $query->where('ads_type', AdType::GoogleAdsense)
                    ->orWhere('expired_at', '>=', now());
            })
            ->get();
    }

    /**
     * Keep only ads that are currently displayable.
     *
     * @param  Collection<int, Ad>  $ads
     * @return Collection<int, Ad>
     */
    public function filterDisplayable(Collection $ads): Collection
    {
        return $ads->filter(fn (Ad $ad): bool => $ad->isDisplayable());
    }

    /**
     * Keep only ads that match the current request's targeting rules.
     *
     * @param  Collection<int, Ad>  $ads
     * @return Collection<int, Ad>
     */
    public function filterTargeted(Collection $ads, ?Request $request = null): Collection
    {
        $request ??= request();

        return $ads->filter(fn (Ad $ad): bool => $this->targeting->matches($ad, $request));
    }

    /**
     * Render displayable ads for a location (one weighted-random ad when $single is true).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function display(string $location, array $attributes = [], bool $single = true): string
    {
        $ads = $this->resolveForLocation($location, $single);

        return $ads->isEmpty() ? '' : $this->render($ads, $attributes);
    }

    /**
     * Render the HTML fragment returned by the lazy-render endpoint.
     *
     * The fragment carries no wrapper attributes (those live on the placeholder)
     * and no inline scripts, because scripts inserted via innerHTML never run;
     * the lazy loader wires up beacons and AdSense pushes instead.
     */
    public function fragment(?string $location = null, ?string $key = null, bool $single = true): string
    {
        $ads = match (true) {
            $key !== null && $key !== '' => $this->resolveByKey($key),
            $location !== null && $location !== '' => $this->resolveForLocation($location, $single),
            default => new Collection,
        };

        return $ads->isEmpty() ? '' : $this->render($ads, [], withScripts: false);
    }

    /**
     * Pick the ads to show for a location after schedule, targeting and weighting.
     *
     * @return Collection<int, Ad>
     */
    protected function resolveForLocation(string $location, bool $single): Collection
    {
        $this->load();

        $ads = $this->filterTargeted(
            $this->filterDisplayable($this->data)
                ->where('location', $location)
                ->sortBy('order')
                ->values(),
        )->values();

        if ($ads->isEmpty() || ! $single) {
            return $ads;
        }

        $selected = $this->weightedSelector->select($ads);

        return $selected instanceof Ad ? new Collection([$selected]) : new Collection;
    }

    /**
     * Find a displayable, targeted ad by key.
     *
     * @return Collection<int, Ad>
     */
    protected function resolveByKey(string $key): Collection
    {
        $this->load();

        $ad = $this->filterTargeted($this->filterDisplayable($this->data))->firstWhere('key', $key);

        return $ad instanceof Ad ? new Collection([$ad]) : new Collection;
    }

    /**
     * Render a single ad by its public key.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function displayAds(?string $key, array $attributes = []): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        $ads = $this->resolveByKey($key);

        if ($ads->isEmpty()) {
            return null;
        }

        $attributes['style'] ??= 'text-align: center;';

        return $this->render($ads, $attributes);
    }

    /** Check whether a location has at least one displayable ad. */
    public function locationHasAds(string $location): bool
    {
        $this->load();

        return $this->filterTargeted(
            $this->filterDisplayable($this->data)->where('location', $location),
        )->isNotEmpty();
    }

    /**
     * Find a live custom ad with a creative by its public key.
     *
     * The loaded set can come from the cross-request cache, so the schedule is
     * checked here: an ad that expired or hasn't started yet returns null.
     */
    public function getAd(string $key): ?Ad
    {
        $this->load();

        $ad = $this->data->firstWhere('key', $key);

        return $ad instanceof Ad && $ad->hasCreative() && ! $ad->isAdsense() && $ad->isDisplayable() ? $ad : null;
    }

    /**
     * Return the loaded ads collection, optionally filtered to displayable ones.
     *
     * @return Collection<int, Ad>
     */
    public function getData(bool $load = false, bool $displayableOnly = false): Collection
    {
        if ($load) {
            $this->load();
        }

        return $displayableOnly ? $this->filterDisplayable($this->data)->values() : $this->data;
    }

    /**
     * Render the given ads through the shared Blade partial.
     *
     * @param  Collection<int, Ad>  $ads
     * @param  array<string, mixed>  $attributes
     */
    protected function render(Collection $ads, array $attributes = [], bool $withScripts = true): string
    {
        // Package views aren't registered when Larastan analyses the package on its
        // own, so it can't resolve the namespaced name to a view-string itself.
        /** @var view-string $view */
        $view = 'adment::partials.ad-display';

        return $this->view
            ->make($view, [
                'ads' => $ads,
                'attributes' => $attributes,
                'adsenseClientId' => $this->settings->unitClientId(),
                'withScripts' => $withScripts,
            ])
            ->render();
    }
}
