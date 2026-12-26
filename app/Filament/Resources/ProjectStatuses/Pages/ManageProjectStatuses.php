<?php

namespace App\Filament\Resources\ProjectStatuses\Pages;

use App\Filament\Resources\ProjectStatuses\ProjectStatusResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageProjectStatuses extends ManageRecords
{
    protected static string $resource = ProjectStatusResource::class;

    protected static ?string $title = 'Project statuses';

    protected ?string $subheading = 'The statuses to choose from on a project. New projects start with the first one, and "Complete" always stays.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
