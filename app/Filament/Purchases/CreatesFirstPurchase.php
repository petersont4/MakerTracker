<?php

namespace App\Filament\Purchases;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/** For the pages that add a tool or supply: saves what was filled in under "First purchase". */
trait CreatesFirstPurchase
{
    protected function handleRecordCreation(array $data): Model
    {
        $record = parent::handleRecordCreation(Arr::except($data, ['has_purchase', 'purchase']));

        if ($data['has_purchase'] ?? false) {
            $record->purchases()->create($data['purchase']);
        }

        return $record;
    }
}
