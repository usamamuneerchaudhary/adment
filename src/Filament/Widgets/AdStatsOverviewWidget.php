<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Usamamuneerchaudhary\Adment\Models\Ad;

/**
 * Per-ad performance panel shown on the Edit Ad page.
 */
class AdStatsOverviewWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = 4;

    public ?Model $record = null;

    /** Number of days covered by the trend stats and sparklines. */
    #[Locked]
    public int $days = 30;

    /** @return array<Stat> */
    protected function getStats(): array
    {
        if (! $this->record instanceof Ad) {
            return [];
        }

        $series = $this->dailySeries($this->record);

        $impressions = (int) array_sum($series['impressions']);
        $clicks = (int) array_sum($series['clicks']);
        $ctr = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
        $period = __('Last :days days', ['days' => $this->days]);

        return [
            Stat::make(__('Impressions'), number_format($impressions))
                ->description($period)
                ->descriptionIcon('heroicon-m-eye')
                ->chart($series['impressions'])
                ->color('primary'),

            Stat::make(__('Clicks'), number_format($clicks))
                ->description($period)
                ->descriptionIcon('heroicon-m-cursor-arrow-rays')
                ->chart($series['clicks'])
                ->color('success'),

            Stat::make(__('CTR'), $ctr.'%')
                ->description($period)
                ->descriptionIcon('heroicon-m-chart-bar')
                ->color($ctr >= 2 ? 'success' : ($ctr >= 1 ? 'warning' : 'gray')),

            Stat::make(__('Lifetime'), number_format($this->record->impressions).' / '.number_format($this->record->clicked))
                ->description(__('Impressions / clicks · :ctr% CTR', ['ctr' => $this->record->ctr()]))
                ->descriptionIcon('heroicon-m-clock')
                ->color('gray'),
        ];
    }

    /**
     * Build zero-filled daily impression and click series for the period (floats, as sparklines expect).
     *
     * @return array{impressions: list<float>, clicks: list<float>}
     */
    protected function dailySeries(Ad $ad): array
    {
        $start = Carbon::today()->subDays($this->days - 1);

        $rows = $ad->dailyStats()
            ->where('date', '>=', $start->toDateString())
            ->get(['date', 'impressions', 'clicks'])
            ->keyBy(fn ($row): string => $row->date->toDateString());

        $impressions = [];
        $clicks = [];

        for ($day = $start->copy(); $day->lte(Carbon::today()); $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $impressions[] = (float) ($row->impressions ?? 0);
            $clicks[] = (float) ($row->clicks ?? 0);
        }

        return ['impressions' => $impressions, 'clicks' => $clicks];
    }
}
