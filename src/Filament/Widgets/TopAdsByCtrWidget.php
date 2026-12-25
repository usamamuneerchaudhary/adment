<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Filament\Widgets;

use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Reactive;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Models\AdDailyStat;

class TopAdsByCtrWidget extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    #[Reactive]
    public ?string $startDate = null;

    #[Reactive]
    public ?string $endDate = null;

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Top ads by CTR'))
            ->description(__('Ranked by click-through rate within the selected date range.'))
            ->query(fn (): Builder => $this->rankedQuery())
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Ad'))
                    ->searchable(),

                Tables\Columns\TextColumn::make('location')
                    ->label(__('Location'))
                    ->toggleable(),

                Tables\Columns\TextColumn::make('period_impressions')
                    ->label(__('Impressions'))
                    ->numeric(),

                Tables\Columns\TextColumn::make('period_clicks')
                    ->label(__('Clicks'))
                    ->numeric(),

                Tables\Columns\TextColumn::make('period_ctr')
                    ->label(__('CTR'))
                    ->state(fn (Ad $record): string => self::ctr(
                        (int) $record->getAttribute('period_clicks'),
                        (int) $record->getAttribute('period_impressions'),
                    ).'%'),
            ])
            ->defaultPaginationPageOption(10)
            ->paginated([10]);
    }

    /**
     * Ads joined with their summed stats for the selected range, ranked by period CTR.
     *
     * The CTR sort is wrapped by the query grammar because joinSub() adds the
     * connection's table prefix to the subquery alias.
     *
     * @return Builder<Ad>
     */
    public function rankedQuery(): Builder
    {
        $minImpressions = (int) config('adment.analytics.min_impressions_for_ctr_ranking', 100);
        [$start, $end] = $this->dateBounds();

        /** @var class-string<Ad> $model */
        $model = config('adment.models.ad', Ad::class);
        $adsTable = (new $model)->getTable();

        $totals = AdDailyStat::query()
            ->toBase()
            ->select('ad_id')
            ->selectRaw('SUM(impressions) as period_impressions')
            ->selectRaw('SUM(clicks) as period_clicks')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('ad_id')
            ->havingRaw('SUM(impressions) >= ?', [max(1, $minImpressions)]);

        $query = $model::query();
        $grammar = $query->getQuery()->getGrammar();
        $ctr = $grammar->wrap('adment_period.period_clicks').' * 1.0 / '.$grammar->wrap('adment_period.period_impressions');

        return $query
            ->joinSub($totals, 'adment_period', 'adment_period.ad_id', '=', "{$adsTable}.id")
            ->select("{$adsTable}.*", 'adment_period.period_impressions', 'adment_period.period_clicks')
            ->orderByRaw($ctr.' desc')
            ->orderByDesc('adment_period.period_impressions');
    }

    /** Calculate click-through rate as a rounded percentage. */
    protected static function ctr(int $clicks, int $impressions): float
    {
        return $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function dateBounds(): array
    {
        $end = $this->endDate ? Carbon::parse($this->endDate)->endOfDay() : now()->endOfDay();
        $start = $this->startDate ? Carbon::parse($this->startDate)->startOfDay() : now()->subDays(29)->startOfDay();

        return [$start, $end];
    }
}
