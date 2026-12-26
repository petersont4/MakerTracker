<?php

namespace App\Filament\Resources\Supplies\Pages;

use App\Filament\Purchases\CreatesFirstPurchase;
use App\Filament\Resources\Supplies\SupplyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSupply extends CreateRecord
{
    use CreatesFirstPurchase;

    protected static string $resource = SupplyResource::class;
}
