<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn (Customer $record) => $record->projects()->exists())
                ->tooltip(fn (Customer $record) => $record->projects()->exists()
                    ? 'This customer has projects. Delete those first, or choose another customer on them.'
                    : null),
        ];
    }
}
