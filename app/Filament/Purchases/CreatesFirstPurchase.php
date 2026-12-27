<?php

namespace App\Filament\Purchases;

use App\Models\Supply;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/** For the pages that add a tool or supply: saves what was filled in under "First purchase". */
trait CreatesFirstPurchase
{
    protected function handleRecordCreation(array $data): Model
    {
        $record = parent::handleRecordCreation(Arr::except($data, ['has_purchase', 'purchase']));

        if ($data['has_purchase'] ?? false) {
            $purchase = $record->purchases()->create(Arr::except($data['purchase'], 'location_id'));

            // Rolls and bottles went to the location of the supply already.
            if ($record instanceof Supply && ! $record->hasSpools()) {
                // The chosen locations are saved after this, so they come from the form.
                $chosen = array_values($this->data['locations'] ?? []);
                $record->placePurchase($purchase, count($chosen) === 1 ? (int) $chosen[0] : $data['purchase']['location_id'] ?? null);
            }
        }

        return $record;
    }
}
