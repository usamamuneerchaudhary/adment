<?php

declare(strict_types=1);

use Usamamuneerchaudhary\Adment\Contracts\ManagesAds;
use Usamamuneerchaudhary\Adment\Enums\AdsenseMode;
use Usamamuneerchaudhary\Adment\Models\Ad;
use Usamamuneerchaudhary\Adment\Settings\AdsSettings;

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
