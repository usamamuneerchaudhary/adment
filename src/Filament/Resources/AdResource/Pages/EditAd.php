<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Filament\Resources\AdResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Usamamuneerchaudhary\Adment\Filament\Resources\AdResource;
use Usamamuneerchaudhary\Adment\Filament\Widgets\AdStatsOverviewWidget;
use Usamamuneerchaudhary\Adment\Models\Ad;

class EditAd extends EditRecord
{
    protected static string $resource = AdResource::class;

    /** Return the delete action shown in the edit page header. */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /** Show the per-ad performance panel above the form (custom ads only; AdSense reports its own metrics). */
    protected function getHeaderWidgets(): array
    {
        $record = $this->getRecord();

        if (! config('adment.analytics.show_on_edit_page', true) || ($record instanceof Ad && $record->isAdsense())) {
            return [];
        }

        return [
            AdStatsOverviewWidget::class,
        ];
    }
}
