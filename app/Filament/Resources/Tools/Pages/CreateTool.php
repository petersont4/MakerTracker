<?php

namespace App\Filament\Resources\Tools\Pages;

use App\Filament\Purchases\CreatesFirstPurchase;
use App\Filament\Resources\Tools\ToolResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTool extends CreateRecord
{
    use CreatesFirstPurchase;

    protected static string $resource = ToolResource::class;
}
