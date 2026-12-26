<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Orders\OrderActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Number;
use Livewire\Attributes\On;

/** @method Order getRecord() */
class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    public function getSubheading(): string
    {
        $order = $this->getRecord();
        $status = $order->status()->getLabel().($order->isLate() ? ', late' : '');

        return "{$status}. Total ".Number::currency($order->total()).'.';
    }

    /** Shows the new status and total after something was received or changed in the list of items. */
    #[On(OrderActions::CHANGED)]
    public function showChanges(): void
    {
        $this->getRecord()->unsetRelation('items');
    }

    protected function getHeaderActions(): array
    {
        return [
            OrderActions::receive(),
            OrderActions::cancelOrder(),
            DeleteAction::make()
                ->modalDescription('What was received from it stays in stock. You can\'t undo this.'),
        ];
    }
}
