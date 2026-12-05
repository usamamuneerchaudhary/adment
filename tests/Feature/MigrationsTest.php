<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

function adment_stub(string $name): object
{
    return include __DIR__."/../../database/migrations/{$name}.php.stub";
}

it('runs every published stub on a fresh database without duplicate-column errors', function (): void {
    // TestCase already ran all three stubs in order; running the upgrades again must stay a no-op.
    adment_stub('add_adment_analytics_and_targeting_columns')->up();
    adment_stub('add_adment_2_1_columns')->up();

    expect(Schema::hasColumns('ads', [
        'media_type', 'starts_at', 'impressions', 'target_countries', 'target_devices',
        'adsense_format', 'adsense_layout_key', 'width', 'height', 'alt_text',
    ]))->toBeTrue()
        ->and(Schema::hasTable('ad_daily_stats'))->toBeTrue();
});

it('upgrades a 1.x schema through 2.0 and 2.1', function (): void {
    Schema::dropIfExists('ad_daily_stats');
    Schema::dropIfExists('ads_settings');
    Schema::dropIfExists('ads');

    (include __DIR__.'/../Fixtures/migrations/v1_create_ads_table.php')->up();

    expect(Schema::hasColumn('ads', 'impressions'))->toBeFalse();

    adment_stub('add_adment_analytics_and_targeting_columns')->up();
    adment_stub('add_adment_2_1_columns')->up();

    expect(Schema::hasColumns('ads', [
        'media_type', 'starts_at', 'impressions', 'target_countries', 'target_devices',
        'adsense_format', 'adsense_layout_key', 'width', 'height', 'alt_text',
    ]))->toBeTrue()
        ->and(Schema::hasTable('ad_daily_stats'))->toBeTrue();
});

it('upgrades a 2.0 schema to 2.1', function (): void {
    Schema::table('ads', function ($table): void {
        $table->dropColumn(['adsense_format', 'adsense_layout_key', 'width', 'height', 'alt_text']);
    });

    adment_stub('add_adment_2_1_columns')->up();

    expect(Schema::hasColumns('ads', ['adsense_format', 'adsense_layout_key', 'width', 'height', 'alt_text']))->toBeTrue();
});
