<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

function adment_stub(string $name): object
{
    return include __DIR__."/../../database/migrations/{$name}.php.stub";
}

it('runs every published stub on a fresh database without duplicate-column errors', function (): void {
    // TestCase already ran the stubs in order; running the upgrade again must stay a no-op.
    adment_stub('add_adment_analytics_and_targeting_columns')->up();

    expect(Schema::hasColumns('ads', [
        'media_type', 'starts_at', 'impressions', 'target_countries', 'target_devices',
    ]))->toBeTrue()
        ->and(Schema::hasTable('ad_daily_stats'))->toBeTrue();
});

it('upgrades a 1.x schema to 2.x', function (): void {
    Schema::dropIfExists('ad_daily_stats');
    Schema::dropIfExists('ads_settings');
    Schema::dropIfExists('ads');

    (include __DIR__.'/../Fixtures/migrations/v1_create_ads_table.php')->up();

    expect(Schema::hasColumn('ads', 'impressions'))->toBeFalse();

    adment_stub('add_adment_analytics_and_targeting_columns')->up();

    expect(Schema::hasColumns('ads', [
        'media_type', 'starts_at', 'impressions', 'target_countries', 'target_devices',
    ]))->toBeTrue()
        ->and(Schema::hasTable('ad_daily_stats'))->toBeTrue();
});
