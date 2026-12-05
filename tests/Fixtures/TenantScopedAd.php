<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Usamamuneerchaudhary\Adment\Models\Ad;

/**
 * A custom ad model scoped the way a multi-tenant app would scope it.
 * The "tenant" here is simply the location, to keep the schema unchanged.
 */
class TenantScopedAd extends Ad
{
    /** Register the tenant scope on top of the package's creating hook. */
    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('tenant', fn (Builder $query) => $query->where('location', 'tenant-a'));
    }
}
