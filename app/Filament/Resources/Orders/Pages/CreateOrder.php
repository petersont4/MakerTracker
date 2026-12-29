<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Orders\OrderItemFields;
use App\Filament\Resources\Orders\OrderResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $order = parent::handleRecordCreation(Arr::except($data, 'items'));

        foreach ($data['items'] as $item) {
            $order->items()->create(OrderItemFields::toRecord($item))->orderFor($item['needed'] ?? []);
        }

        return $order;
    }
}
