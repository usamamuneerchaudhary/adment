<?php

declare(strict_types=1);

use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Models\AdDailyStat;

it('does not count clicks on draft or expired ads but still redirects', function (): void {
    $draft = Ad::factory()->draft()->create(['url' => 'https://example.com/draft']);
    $expired = Ad::factory()->expired()->create(['url' => 'https://example.com/expired']);

    $this->get("/ac-{$draft->randomHash()}/{$draft->key}")->assertRedirect('https://example.com/draft');
    $this->get("/ac-{$expired->randomHash()}/{$expired->key}")->assertRedirect('https://example.com/expired');

    expect($draft->fresh()->clicked)->toBe(0)
        ->and($expired->fresh()->clicked)->toBe(0)
        ->and(AdDailyStat::query()->count())->toBe(0);
});

it('acknowledges impressions for expired ads from stale cached pages without counting them', function (): void {
    $ad = Ad::factory()->expired()->create();

    $this->post("/ai-{$ad->randomHash()}/{$ad->key}")->assertNoContent();

    expect($ad->fresh()->impressions)->toBe(0);
});
