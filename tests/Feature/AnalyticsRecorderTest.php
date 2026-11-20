<?php

declare(strict_types=1);

use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Models\AdDailyStat;

it('accumulates multiple events on a single daily row', function (): void {
    $ad = Ad::factory()->create(['url' => 'https://example.com']);

    $this->post("/ai-{$ad->randomHash()}/{$ad->key}");
    $this->post("/ai-{$ad->randomHash()}/{$ad->key}");
    $this->get("/ac-{$ad->randomHash()}/{$ad->key}");

    $rows = AdDailyStat::query()->where('ad_id', $ad->id)->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->impressions)->toBe(2)
        ->and($rows->first()->clicks)->toBe(1);
});

it('keeps the in-memory model in sync after recording without an extra refresh', function (): void {
    $ad = Ad::factory()->create();

    $ad->recordImpression();
    $ad->recordImpression();
    $ad->recordClick();

    expect($ad->impressions)->toBe(2)
        ->and($ad->clicked)->toBe(1)
        ->and($ad->isDirty())->toBeFalse()
        ->and($ad->fresh()->impressions)->toBe(2);
});

it('increments an existing daily row instead of failing on the unique index', function (): void {
    $ad = Ad::factory()->create();

    // Simulate a concurrent request having inserted today's row first.
    AdDailyStat::query()->toBase()->insert([
        'ad_id' => $ad->id, 'date' => now()->toDateString(), 'impressions' => 5, 'clicks' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $ad->recordImpression();

    expect(AdDailyStat::query()->where('ad_id', $ad->id)->count())->toBe(1)
        ->and(AdDailyStat::query()->where('ad_id', $ad->id)->value('impressions'))->toBe(6);
});
