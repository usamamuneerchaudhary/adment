<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Usamamuneerchaudhary\Adment\Events\AdImpressionRecorded;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Support\TrafficFilter;

class AdImpressionController
{
    public function __construct(protected TrafficFilter $filter) {}

    /** Handle the obfuscated impression beacon and return an empty success response. */
    public function __invoke(Request $request, string $randomHash, string $adsKey): Response
    {
        $ad = $this->findAd($adsKey);

        if (! $ad instanceof Ad || ! hash_equals($ad->randomHash(), $randomHash)) {
            return $this->respond(404);
        }

        if ($ad->isAdsense() || ! $ad->hasCreative()) {
            return $this->respond(404);
        }

        // A stale cached page may still beacon for an ad that has since expired or
        // been unpublished; acknowledge it but don't count it.
        if ($ad->isDisplayable() && $this->filter->shouldRecord($request, $ad, TrafficFilter::IMPRESSION)) {
            $ad->recordImpression();

            AdImpressionRecorded::dispatch($ad, $request->headers->get('referer'), $request->userAgent());
        }

        return $this->respond();
    }

    /** Empty beacon response, kept out of search indexes. */
    protected function respond(int $status = 204): Response
    {
        return response()->noContent($status)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** Look up an ad by its public key. */
    protected function findAd(string $key): ?Ad
    {
        /** @var class-string<Ad> $model */
        $model = config('adment.models.ad', Ad::class);

        return $model::query()->where('key', $key)->first();
    }
}
