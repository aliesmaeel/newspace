<?php

namespace App\Filament\Resources\Briefings\Pages;

use App\Filament\Resources\Briefings\BriefingResource;
use App\Models\Briefing;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBriefings extends ManageRecords
{
    protected static string $resource = BriefingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => Briefing::query()->doesntExist()),
        ];
    }
}
