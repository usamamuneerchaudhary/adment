<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Console;

use Illuminate\Console\Command;
use Usamamuneerchaudhary\Adment\Models\AdDailyStat;

class PruneStatsCommand extends Command
{
    protected $signature = 'adment:prune-stats
        {--days= : Delete daily stats older than this many days (defaults to adment.analytics.retention_days)}
        {--pretend : Show how many rows would be deleted without deleting them}';

    protected $description = 'Delete Adment daily ad stats older than the retention window. Lifetime counters are kept.';

    public function handle(): int
    {
        $days = $this->option('days') ?? config('adment.analytics.retention_days');

        if ($days === null || $days === '' || ! is_numeric($days) || (int) $days < 1) {
            $this->components->error('Pass --days=N (N ≥ 1) or set adment.analytics.retention_days.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays((int) $days)->toDateString();
        $query = AdDailyStat::query()->where('date', '<', $cutoff);
        $count = $query->count();

        if ($this->option('pretend')) {
            $this->components->info("{$count} daily stat rows older than {$cutoff} would be deleted.");

            return self::SUCCESS;
        }

        $deleted = 0;

        // Chunked deletes keep locks short on large tables.
        do {
            $ids = AdDailyStat::query()->where('date', '<', $cutoff)->limit(1000)->pluck('id');
            $deleted += $ids->isEmpty() ? 0 : AdDailyStat::query()->whereKey($ids)->delete();
        } while ($ids->isNotEmpty());

        $this->components->info("Deleted {$deleted} daily stat rows older than {$cutoff}.");

        return self::SUCCESS;
    }
}
