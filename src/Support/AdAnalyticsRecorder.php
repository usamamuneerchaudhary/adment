<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Models\AdDailyStat;

class AdAnalyticsRecorder
{
    /** Increment lifetime impressions and today's daily stat row. */
    public function recordImpression(Ad $ad): void
    {
        $this->incrementLifetime($ad, 'impressions');
        $this->bumpDailyStat($ad, 'impressions');
    }

    /** Increment lifetime clicks and today's daily stat row. */
    public function recordClick(Ad $ad): void
    {
        $this->incrementLifetime($ad, 'clicked');
        $this->bumpDailyStat($ad, 'clicks');
    }

    /**
     * Atomically increment a lifetime counter without model events or timestamp bumps,
     * and mirror the change on the in-memory model so callers don't need a refresh().
     */
    protected function incrementLifetime(Ad $ad, string $column): void
    {
        $ad->newQuery()->whereKey($ad->getKey())->toBase()->increment($column);

        $ad->setAttribute($column, ((int) $ad->getAttribute($column)) + 1);
        $ad->syncOriginalAttribute($column);
    }

    /**
     * Increment today's daily counter in a race-safe way.
     *
     * insertOrIgnore() relies on the (ad_id, date) unique index, so two concurrent
     * first-hits of the day can no longer collide and throw; the increment that
     * follows is a single atomic UPDATE.
     */
    protected function bumpDailyStat(Ad $ad, string $column): void
    {
        $date = now()->toDateString();
        $table = (new AdDailyStat)->getTable();
        $db = $this->connection();

        $db->table($table)->insertOrIgnore([
            'ad_id' => $ad->getKey(),
            'date' => $date,
            'impressions' => 0,
            'clicks' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $db->table($table)
            ->where('ad_id', $ad->getKey())
            ->where('date', $date)
            ->increment($column, 1, ['updated_at' => now()]);
    }

    /** Resolve the connection the daily stats model uses. */
    protected function connection(): ConnectionInterface
    {
        return DB::connection((new AdDailyStat)->getConnectionName());
    }
}
