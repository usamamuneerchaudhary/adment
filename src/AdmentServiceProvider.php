<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Blade;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Usamamuneerchaudhary\Adment\Console\PruneStatsCommand;
use Usamamuneerchaudhary\Adment\Contracts\ManagesAds;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Settings\AdsSettings;
use Usamamuneerchaudhary\Adment\Support\AdCache;
use Usamamuneerchaudhary\Adment\Support\AdsManager;
use Usamamuneerchaudhary\Adment\Support\AdTargeting;
use Usamamuneerchaudhary\Adment\Support\WeightedAdSelector;

class AdmentServiceProvider extends PackageServiceProvider
{
    /** Configure the package name, config, views, and migration. */
    public function configurePackage(Package $package): void
    {
        $package
            ->name('adment')
            ->hasConfigFile()
            ->hasViews('adment')
            ->hasMigration('create_ads_table')
            ->hasMigration('add_adment_analytics_and_targeting_columns')
            ->hasMigration('add_adment_2_1_columns')
            ->hasCommand(PruneStatsCommand::class);
    }

    /** Bind scoped ads settings and manager services into the container. */
    public function packageRegistered(): void
    {
        $this->app->scoped(AdsSettings::class, function (Application $app): AdsSettings {
            return new AdsSettings(
                $app['db']->connection(),
                $app['cache']->store(),
            );
        });

        $this->app->scoped(ManagesAds::class, function (Application $app): AdsManager {
            return new AdsManager(
                $app['view'],
                $app->make(AdsSettings::class),
                $app->make(AdTargeting::class),
                $app->make(WeightedAdSelector::class),
                $app->make(AdCache::class),
            );
        });

        $this->app->alias(ManagesAds::class, 'adment');
    }

    /** Register Blade components and load optional web/API routes. */
    public function packageBooted(): void
    {
        Blade::componentNamespace('Usamamuneerchaudhary\\Adment\\View\\Components', 'adment');

        $this->registerCacheInvalidation();

        if (config('adment.routes.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        if (config('adment.api.enabled', false)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }
    }

    /**
     * Flush the cross-request ad cache whenever an ad is saved or deleted.
     *
     * Inside a transaction the flush waits for the commit. Flushing earlier would
     * let another request cache the old row again before the change is visible.
     */
    protected function registerCacheInvalidation(): void
    {
        /** @var class-string<Ad> $model */
        $model = config('adment.models.ad', Ad::class);

        $flush = static function (Ad $ad): void {
            $ad->getConnection()->afterCommit(static fn () => app(AdCache::class)->flush());
        };

        $model::saved($flush);
        $model::deleted($flush);

        if ($model !== Ad::class) {
            Ad::saved($flush);
            Ad::deleted($flush);
        }
    }
}
