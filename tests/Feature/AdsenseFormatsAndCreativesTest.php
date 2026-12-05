<?php

declare(strict_types=1);

use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

use Usamamuneerchaudhary\Adment\Contracts\ManagesAds;
use Usamamuneerchaudhary\Adment\Enums\AdsenseFormat;
use Usamamuneerchaudhary\Adment\Enums\AdsenseMode;
use Usamamuneerchaudhary\Adment\Enums\AdStatus;
use Usamamuneerchaudhary\Adment\Enums\AdType;
use Usamamuneerchaudhary\Adment\Filament\Resources\AdResource\Pages\CreateAd;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Settings\AdsSettings;
use Usamamuneerchaudhary\Adment\Tests\Fixtures\User;

beforeEach(function (): void {
    app(AdsSettings::class)->updateAdsense(AdsenseMode::Unit, unitClientId: 'ca-pub-1234567890123456');
});

function renderSidebar(): string
{
    return app(ManagesAds::class)->display('sidebar', single: false);
}

it('pushes once per adsense unit so every unit on the page fills', function (): void {
    Ad::factory()->adsense('1111111111')->atLocation('sidebar')->create();
    Ad::factory()->adsense('2222222222')->atLocation('sidebar')->create();

    $html = renderSidebar();

    expect(substr_count($html, 'class="adsbygoogle"'))->toBe(2)
        ->and(substr_count($html, '<script>(adsbygoogle = window.adsbygoogle || []).push({});</script>'))->toBe(2);
});

it('renders responsive units by default', function (): void {
    Ad::factory()->adsense()->atLocation('sidebar')->create();

    expect(renderSidebar())
        ->toContain('data-ad-format="auto"')
        ->toContain('data-full-width-responsive="true"');
});

it('renders in-article units', function (): void {
    Ad::factory()->adsense()->atLocation('sidebar')->create(['adsense_format' => AdsenseFormat::InArticle]);

    expect(renderSidebar())
        ->toContain('data-ad-layout="in-article"')
        ->toContain('data-ad-format="fluid"')
        ->not->toContain('data-ad-format="auto"');
});

it('renders in-feed units with their layout key', function (): void {
    Ad::factory()->adsense()->atLocation('sidebar')->create([
        'adsense_format' => AdsenseFormat::InFeed,
        'adsense_layout_key' => '-fb+5w+4e-db+86',
    ]);

    expect(renderSidebar())
        ->toContain('data-ad-format="fluid"')
        ->toContain('data-ad-layout-key="-fb+5w+4e-db+86"');
});

it('renders multiplex units', function (): void {
    Ad::factory()->adsense()->atLocation('sidebar')->create(['adsense_format' => AdsenseFormat::Multiplex]);

    expect(renderSidebar())->toContain('data-ad-format="autorelaxed"');
});

it('renders fixed-size units and falls back to responsive without dimensions', function (): void {
    Ad::factory()->adsense('1111111111')->atLocation('sidebar')->create([
        'adsense_format' => AdsenseFormat::Fixed, 'width' => 300, 'height' => 250,
    ]);

    expect(renderSidebar())
        ->toContain('style="display:inline-block;width:300px;height:250px"')
        ->not->toContain('data-ad-format=');

    Ad::query()->update(['width' => null]);
    app(ManagesAds::class)->flushCache();

    expect(renderSidebar())->toContain('data-ad-format="auto"');
});

it('uses alt text and dimensions on custom creatives', function (): void {
    Ad::factory()->atLocation('sidebar')->create([
        'name' => 'Internal name',
        'alt_text' => 'Spring sale, 20% off',
        'width' => 728,
        'height' => 90,
    ]);

    expect(renderSidebar())
        ->toContain('alt="Spring sale, 20% off"')
        ->toContain('width="728" height="90"')
        ->not->toContain('alt="Internal name"');
});

it('falls back to the ad name for alt text and omits partial dimensions', function (): void {
    Ad::factory()->atLocation('sidebar')->create(['name' => 'Banner', 'width' => 728]);

    expect(renderSidebar())
        ->toContain('alt="Banner"')
        ->not->toContain('width="728"');
});

it('marks every tracked link as sponsored, including same-tab links', function (): void {
    Ad::factory()->atLocation('sidebar')->create(['open_in_new_tab' => false]);

    expect(renderSidebar())
        ->toContain('rel="nofollow noopener sponsored"')
        ->not->toContain('target="_blank"');
});

it('serves mobile and tablet video variants', function (): void {
    Ad::factory()->video()->atLocation('sidebar')->create([
        'mobile_image' => 'ads/mobile.webm',
        'tablet_image' => 'ads/tablet.mp4',
    ]);

    $html = renderSidebar();

    expect($html)
        ->toContain('ads/mobile.webm" type="video/webm" media="(max-width: 767px)"')
        ->toContain('ads/tablet.mp4" type="video/mp4" media="(max-width: 1199px)"')
        ->and(strpos($html, 'mobile.webm'))->toBeLessThan(strpos($html, 'tablet.mp4'));
});

describe('Filament form', function (): void {
    beforeEach(function (): void {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::query()->create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'password' => bcrypt('secret'),
        ]));
    });

    $base = fn (array $overrides = []): array => array_merge([
        'name' => 'Unit',
        'ads_type' => AdType::GoogleAdsense->value,
        'status' => AdStatus::Published->value,
        'order' => 1,
        'google_adsense_slot_id' => '1234567890',
    ], $overrides);

    it('requires width and height for fixed-size adsense units', function () use ($base): void {
        livewire(CreateAd::class)
            ->fillForm($base(['adsense_format' => AdsenseFormat::Fixed->value]))
            ->call('create')
            ->assertHasFormErrors(['width' => 'required', 'height' => 'required']);

        livewire(CreateAd::class)
            ->fillForm($base(['adsense_format' => AdsenseFormat::Fixed->value, 'width' => 300, 'height' => 250]))
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Ad::query()->firstWhere('width', 300)?->adsense_format)->toBe(AdsenseFormat::Fixed);
    });

    it('requires a layout key for in-feed units', function () use ($base): void {
        livewire(CreateAd::class)
            ->fillForm($base(['adsense_format' => AdsenseFormat::InFeed->value]))
            ->call('create')
            ->assertHasFormErrors(['adsense_layout_key' => 'required']);

        livewire(CreateAd::class)
            ->fillForm($base(['adsense_format' => AdsenseFormat::InFeed->value, 'adsense_layout_key' => '-fb+5w+4e-db+86']))
            ->call('create')
            ->assertHasNoFormErrors();
    });

    it('saves alt text and dimensions on custom ads', function (): void {
        livewire(CreateAd::class)
            ->fillForm([
                'name' => 'Custom',
                'ads_type' => AdType::Custom->value,
                'status' => AdStatus::Published->value,
                'order' => 1,
                'expired_at' => now()->addMonth()->toDateTimeString(),
                'alt_text' => 'Accessible description',
                'width' => 970,
                'height' => 250,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $ad = Ad::query()->firstWhere('name', 'Custom');

        expect($ad->alt_text)->toBe('Accessible description')
            ->and($ad->width)->toBe(970)
            ->and($ad->height)->toBe(250);
    });
});
