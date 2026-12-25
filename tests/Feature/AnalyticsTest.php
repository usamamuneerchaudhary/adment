<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

use Usamamuneerchaudhary\Adment\Filament\Pages\AdAnalyticsDashboard;
use Usamamuneerchaudhary\Adment\Filament\Resources\AdResource\Pages\EditAd;
use Usamamuneerchaudhary\Adment\Filament\Widgets\AdPerformanceChartWidget;
use Usamamuneerchaudhary\Adment\Filament\Widgets\AdPerformanceStatsWidget;
use Usamamuneerchaudhary\Adment\Filament\Widgets\AdStatsOverviewWidget;
use Usamamuneerchaudhary\Adment\Filament\Widgets\TopAdsByCtrWidget;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Models\AdDailyStat;
use Usamamuneerchaudhary\Adment\Tests\Fixtures\TenantScopedAd;
use Usamamuneerchaudhary\Adment\Tests\Fixtures\User;

function seedStat(Ad $ad, string $date, int $impressions, int $clicks): void
{
    AdDailyStat::query()->toBase()->insert([
        'ad_id' => $ad->id,
        'date' => $date,
        'impressions' => $impressions,
        'clicks' => $clicks,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->actingAs(User::query()->create([
        'name' => 'Admin',
        'email' => 'admin@example.com',
        'password' => bcrypt('secret'),
    ]));
});

it('ranks top ads by CTR within the selected range, not lifetime', function (): void {
    config()->set('adment.analytics.min_impressions_for_ctr_ranking', 100);

    // Great lifetime CTR, but nothing in range.
    $old = Ad::factory()->create(['name' => 'Old star', 'impressions' => 1000, 'clicked' => 500]);
    seedStat($old, now()->subDays(90)->toDateString(), 1000, 500);

    $low = Ad::factory()->create(['name' => 'Low']);
    seedStat($low, now()->subDays(2)->toDateString(), 200, 2);

    $high = Ad::factory()->create(['name' => 'High']);
    seedStat($high, now()->subDays(1)->toDateString(), 100, 5);
    seedStat($high, now()->toDateString(), 100, 5);

    $tooFew = Ad::factory()->create(['name' => 'Too few']);
    seedStat($tooFew, now()->toDateString(), 10, 9);

    $widget = new TopAdsByCtrWidget;
    $widget->startDate = now()->subDays(29)->toDateString();
    $widget->endDate = now()->toDateString();

    $rows = $widget->rankedQuery()->get();

    expect($rows->pluck('name')->all())->toBe(['High', 'Low'])
        ->and((int) $rows->first()->period_impressions)->toBe(200)
        ->and((int) $rows->first()->period_clicks)->toBe(10);
});

it('scopes dashboard totals and the chart to ads the configured model can see', function (): void {
    config()->set('adment.models.ad', TenantScopedAd::class);

    $mine = Ad::factory()->atLocation('tenant-a')->create();
    $theirs = Ad::factory()->atLocation('sidebar')->create();
    seedStat($mine, now()->toDateString(), 111, 7);
    seedStat($theirs, now()->toDateString(), 9000, 900);

    livewire(AdPerformanceStatsWidget::class)
        ->assertOk()
        ->assertSee('111')
        ->assertDontSee('9,111');

    $chart = new AdPerformanceChartWidget;
    $data = (new ReflectionMethod($chart, 'getData'))->invoke($chart);

    expect(array_sum($data['datasets'][0]['data']))->toBe(111)
        ->and(array_sum($data['datasets'][1]['data']))->toBe(7);
});

it('orders top ads by the prefixed subquery alias on connections with a table prefix', function (): void {
    DB::connection()->setTablePrefix('pre_');

    try {
        $sql = (new TopAdsByCtrWidget)->rankedQuery()->toSql();
    } finally {
        DB::connection()->setTablePrefix('');
    }

    expect($sql)
        ->toContain('as "pre_adment_period"')
        ->toContain('order by "pre_adment_period"."period_clicks" * 1.0 / "pre_adment_period"."period_impressions" desc');
});

it('renders the top ads widget', function (): void {
    $ad = Ad::factory()->create(['name' => 'Widget ad']);
    seedStat($ad, now()->toDateString(), 150, 3);

    livewire(TopAdsByCtrWidget::class, [
        'startDate' => now()->subDays(29)->toDateString(),
        'endDate' => now()->toDateString(),
    ])
        ->assertOk()
        ->assertSee('Widget ad')
        ->assertSee('2%');
});

it('shows a per-ad performance panel on the edit page', function (): void {
    $ad = Ad::factory()->create(['impressions' => 1234, 'clicked' => 56]);
    seedStat($ad, now()->subDays(3)->toDateString(), 400, 8);
    seedStat($ad, now()->toDateString(), 600, 12);
    seedStat($ad, now()->subDays(60)->toDateString(), 9999, 999); // outside the 30-day window

    livewire(AdStatsOverviewWidget::class, ['record' => $ad])
        ->assertOk()
        ->assertSee('1,000')   // 30-day impressions
        ->assertSee('20')      // 30-day clicks
        ->assertSee('2%')      // 30-day CTR
        ->assertSee('1,234 / 56');

    livewire(EditAd::class, ['record' => $ad->getRouteKey()])->assertOk();
});

it('hides the per-ad panel for adsense units and when disabled', function (): void {
    $adsense = Ad::factory()->adsense()->create();
    $custom = Ad::factory()->create();

    $page = new EditAd;

    $widgetsFor = function (Ad $record) use ($page): array {
        $page->record = $record;

        return (fn (): array => $this->getHeaderWidgets())->call($page);
    };

    expect($widgetsFor($adsense))->toBe([])
        ->and($widgetsFor($custom))->toBe([AdStatsOverviewWidget::class]);

    config()->set('adment.analytics.show_on_edit_page', false);

    expect($widgetsFor($custom))->toBe([]);
});

it('prunes daily stats older than the retention window', function (): void {
    $ad = Ad::factory()->create(['impressions' => 50]);
    seedStat($ad, now()->subDays(400)->toDateString(), 10, 1);
    seedStat($ad, now()->subDays(366)->toDateString(), 10, 1);
    seedStat($ad, now()->subDays(10)->toDateString(), 10, 1);

    $this->artisan('adment:prune-stats', ['--days' => 365, '--pretend' => true])
        ->expectsOutputToContain('2 daily stat rows')
        ->assertSuccessful();

    expect(AdDailyStat::query()->count())->toBe(3);

    $this->artisan('adment:prune-stats', ['--days' => 365])->assertSuccessful();

    expect(AdDailyStat::query()->count())->toBe(1)
        ->and($ad->fresh()->impressions)->toBe(50); // lifetime counters untouched
});

it('uses the configured retention and refuses to run without one', function (): void {
    $this->artisan('adment:prune-stats')->assertFailed();

    config()->set('adment.analytics.retention_days', 30);
    $ad = Ad::factory()->create();
    seedStat($ad, now()->subDays(31)->toDateString(), 1, 0);

    $this->artisan('adment:prune-stats')->assertSuccessful();

    expect(AdDailyStat::query()->count())->toBe(0);
});

it('passes the dashboard date range to every widget as reactive props', function (): void {
    $html = html_entity_decode(livewire(AdAnalyticsDashboard::class)->html());

    expect(substr_count($html, '"props":["startDate","endDate"]'))->toBe(3);
});
