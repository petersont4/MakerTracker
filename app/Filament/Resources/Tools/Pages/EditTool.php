<?php

namespace App\Filament\Resources\Tools\Pages;

use App\Filament\Orders\OnOrder;
use App\Filament\Resources\Tools\ToolResource;
use App\Models\TimeEntry;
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

        $minutes = (int) $this->getRecord()->printerHours()->sum('minutes');

        return collect([
            $onOrder > 0 ? "{$this->getRecord()->purchaseUnit()->format($onOrder)} on order" : null,
            $minutes > 0 ? 'Printer hours: '.TimeEntry::format($minutes) : null,
        ])->filter()->implode(' · ') ?: null;
    }

    protected function getHeaderActions(): array
    {
        return [
            OnOrder::keepWhileOnOrder(DeleteAction::make())
                ->disabled(fn (Tool $record) => $record->printerHours()->exists())
                ->tooltip(fn (Tool $record) => $record->printerHours()->exists()
                    ? 'This printer has hours on projects. Remove those first.'
                    : null)
                ->modalDescription('This also deletes its purchases and takes it off its projects. You can\'t undo this.'),
        ];
    }
}
