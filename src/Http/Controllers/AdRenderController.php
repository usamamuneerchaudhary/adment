<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Usamamuneerchaudhary\Adment\Contracts\ManagesAds;
use Usamamuneerchaudhary\Adment\Support\AdsManager;

/**
 * Returns the HTML for a lazy placeholder: <x-adment::display location="sidebar" lazy />.
 *
 * Rendered per visitor (targeting, weighted rotation), so the response is
 * marked private/no-store and must never be shared by a CDN. It also carries
 * X-Adment-Fragment: 1, and the loader injects nothing without it, so a host
 * route on the same URI or a login page can never end up inside an ad slot.
 */
class AdRenderController
{
    /** Render an ad fragment for a location or key. */
    public function __invoke(Request $request, ManagesAds $ads): Response
    {
        $validator = Validator::make($request->query(), [
            'location' => ['nullable', 'string', 'max:120'],
            'key' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'single' => ['nullable', 'boolean'],
        ]);

        // No redirect-back on failure: this endpoint is fetched by script, not navigated to.
        if ($validator->fails()) {
            return response('', 422, ['Cache-Control' => 'private, no-store, max-age=0']);
        }

        /** @var array{location?: string|null, key?: string|null, single?: bool|string|int|null} $validated */
        $validated = $validator->validated();

        $location = $validated['location'] ?? null;
        $key = $validated['key'] ?? null;
        $single = (bool) ($validated['single'] ?? true);

        $html = $ads instanceof AdsManager
            ? $ads->fragment($location, $key, $single)
            : $this->fallbackRender($ads, $location, $key, $single);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Adment-Fragment' => '1',
        ]);
    }

    /** Render through the public contract when the manager binding has been swapped. */
    protected function fallbackRender(ManagesAds $ads, ?string $location, ?string $key, bool $single): string
    {
        if ($key !== null && $key !== '') {
            return $ads->displayAds($key) ?? '';
        }

        return $location !== null && $location !== '' ? $ads->display($location, [], $single) : '';
    }
}
