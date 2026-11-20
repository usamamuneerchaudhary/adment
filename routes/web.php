<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Usamamuneerchaudhary\Adment\Http\Controllers\AdClickController;
use Usamamuneerchaudhary\Adment\Http\Controllers\AdImpressionController;
use Usamamuneerchaudhary\Adment\Http\Controllers\AdRenderController;

$clickPrefix = config('adment.routes.click_prefix', 'ac');
$impressionPrefix = config('adment.routes.impression_prefix', 'ai');
$renderPrefix = config('adment.routes.render_prefix', 'ar');

Route::middleware(config('adment.routes.middleware', ['web']))->group(function () use ($clickPrefix): void {
    Route::get($clickPrefix.'-{randomHash}/{adsKey}', AdClickController::class)
        ->where('randomHash', '[a-f0-9]{40}')
        ->where('adsKey', '[A-Za-z0-9\-_]+')
        ->name('adment.click');

    Route::get('ads-click/{key}', [AdClickController::class, 'legacy'])
        ->where('key', '[A-Za-z0-9\-_]+')
        ->name('adment.click.legacy');
});

/*
 * Impression beacons and lazy-render fragments run outside the "web" group by
 * default: no session, no cookies, no CSRF. That is what lets them work on
 * pages served from a full-page cache or CDN, where the CSRF token is stale.
 * Abuse is handled by the TrafficFilter (bot filtering + per-IP rate limits).
 */
Route::middleware(config('adment.routes.public_middleware', []))->group(function () use ($impressionPrefix, $renderPrefix): void {
    Route::post($impressionPrefix.'-{randomHash}/{adsKey}', AdImpressionController::class)
        ->where('randomHash', '[a-f0-9]{40}')
        ->where('adsKey', '[A-Za-z0-9\-_]+')
        ->name('adment.impression');

    Route::get($renderPrefix, AdRenderController::class)
        ->name('adment.render');
});
