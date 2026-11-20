<?php

declare(strict_types=1);

use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

use Usamamuneerchaudhary\Adment\Filament\Widgets\TopAdsByCtrWidget;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Models\AdDailyStat;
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
