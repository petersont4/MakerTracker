<?php

namespace App\Filament\Resources\Tools\Pages;

use App\Filament\Orders\OnOrder;
use App\Filament\Resources\Tools\ToolResource;
use App\Models\Tool;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/** @method Tool getRecord() */
class EditTool extends EditRecord
{
    protected static string $resource = ToolResource::class;

    public function getSubheading(): ?string
    {
        $onOrder = $this->getRecord()->quantityOnOrder();

        return $onOrder > 0 ? "{$this->getRecord()->purchaseUnit()->format($onOrder)} on order" : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            OnOrder::keepWhileOnOrder(DeleteAction::make())
                ->modalDescription('This also deletes its purchases and takes it off its projects. You can\'t undo this.'),
        ];
    }
}
