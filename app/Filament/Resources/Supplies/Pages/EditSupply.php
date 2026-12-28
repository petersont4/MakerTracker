<?php

namespace App\Filament\Resources\Supplies\Pages;

use App\Filament\Orders\OnOrder;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Filament\Stock\StockActions;
use App\Models\Supply;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Livewire\Attributes\On;

/** @method Supply getRecord() */
class EditSupply extends EditRecord
{
    protected static string $resource = SupplyResource::class;

    public function getSubheading(): string
    {
        $supply = $this->getRecord();
        $inStock = $supply->unit->format($supply->totalStock()).' in stock';
        $onOrder = $supply->quantityOnOrder();
        $setAside = $supply->setAside();

        if ($setAside > 0) {
            $inStock .= ", {$supply->unit->format($setAside)} set aside";
        }

        if ($onOrder > 0) {
            $inStock .= ", {$supply->unit->format($onOrder)} on order";
        }

        return $supply->isLow() ? "{$inStock}. Low, the minimum is {$supply->unit->format($supply->minimum_stock)}." : $inStock;
    }

    /** Shows the new number at the top, and adds a location that stock was moved to, so that saving the form keeps it. */
    #[On(StockActions::CHANGED)]
    public function showNewStock(): void
    {
        $this->data['usual_location_id'] ??= $this->getRecord()->usual_location_id;
        $this->data['locations'] = collect($this->data['locations'] ?? [])
            ->merge($this->getRecord()->stockPerLocation->where('quantity', '!=', 0)->pluck('location_id')->filter())
            ->map(fn (int|string $id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            OnOrder::keepWhileOnOrder(DeleteAction::make())
                ->modalDescription('This also deletes its purchases and stock. You can\'t undo this.'),
        ];
    }
}
