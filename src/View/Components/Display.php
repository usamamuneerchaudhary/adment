<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;
use Usamamuneerchaudhary\Adment\Contracts\ManagesAds;

/**
 * <x-adment::display location="sidebar" />
 * <x-adment::display location="sidebar" :single="false" />
 * <x-adment::display ad-key="HOMEPAGEBNNR" />
 * <x-adment::display location="sidebar" lazy />   (cache-friendly: filled per visitor by JS)
 */
class Display extends Component
{
    /** Create a display component for a location or a specific ad key. */
    public function __construct(
        protected ManagesAds $ads,
        public ?string $location = null,
        public ?string $adKey = null,
        public bool $single = true,
        public ?bool $lazy = null,
    ) {}

    /** Render the resolved ad HTML (or a lazy placeholder) into the display Blade view. */
    public function render(): Closure
    {
        return function (array $data): View {
            /** @var ComponentAttributeBag $attributes */
            $attributes = $data['attributes'] ?? new ComponentAttributeBag([]);

            $extra = collect($attributes->getAttributes())
                ->except(['location', 'ad-key', 'adKey', 'single', 'lazy'])
                ->map(fn ($value): string => (string) $value)
                ->all();

            if ($this->isLazy()) {
                return $this->view('adment::components.display', [
                    'html' => null,
                    'lazyUrl' => $this->lazyUrl(),
                    'placeholderAttributes' => $extra,
                ]);
            }

            $html = $this->adKey !== null
                ? ($this->ads->displayAds($this->adKey, $extra) ?? '')
                : ($this->location !== null ? $this->ads->display($this->location, $extra, $this->single) : '');

            return $this->view('adment::components.display', [
                'html' => new HtmlString($html),
                'lazyUrl' => null,
                'placeholderAttributes' => [],
            ]);
        };
    }

    /** Lazy when requested on the tag, or globally via adment.rendering.lazy. */
    protected function isLazy(): bool
    {
        if ($this->location === null && $this->adKey === null) {
            return false;
        }

        if (! config('adment.routes.enabled', true)) {
            return false;
        }

        return $this->lazy ?? (bool) config('adment.rendering.lazy', false);
    }

    /** Build the relative render-endpoint URL for this placeholder. */
    protected function lazyUrl(): string
    {
        $query = $this->adKey !== null
            ? ['key' => $this->adKey]
            : ['location' => $this->location, 'single' => $this->single ? 1 : 0];

        return route('adment.render', $query, absolute: false);
    }
}
