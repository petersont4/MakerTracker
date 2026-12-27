<?php

namespace App\Filament\Resources\Spools\Pages;

use App\Filament\Resources\Spools\SpoolResource;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Filament\Spools\SpoolActions;
use App\Filament\Stock\StockActions;
use App\Models\Spool;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;

/**
 * One spool, roll or bottle: how much is left, where it is and everything it was used for.
 *
 * @method Spool getRecord()
 */
class ViewSpool extends ViewRecord
{
    protected static string $resource = SpoolResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->fullName();
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        $spool = $this->getRecord();

        $parents = $spool->supply->isFilament()
            ? [SpoolResource::getUrl() => 'Filament']
            : [SupplyResource::getUrl() => 'Supplies', SupplyResource::getUrl('edit', ['record' => $spool->supply]) => $spool->supply->name];

        return [...$parents, $spool->number()];
    }

    /** Shows the new numbers after a change was taken back in the history. */
    #[On(StockActions::CHANGED)]
    public function showNewStock(): void
    {
        $this->getRecord()->refresh();
    }

    #[On(SpoolActions::CORRECT_INSTEAD)]
    public function correctInstead(): void
    {
        $this->replaceMountedAction(SpoolActions::correctionFor($this->getRecord()));
    }

    protected function getHeaderActions(): array
    {
        return [
            SpoolActions::logPrint(),
            SpoolActions::use(),
            SpoolActions::shrink(),
            SpoolActions::weigh(),
            SpoolActions::count(),
            SpoolActions::move(),
            SpoolActions::finish(),
            // The brand, color, minimum stock and purchases are shared by all spools of the same supply.
            Action::make('editFilament')
                ->label(fn () => $this->getRecord()->supply->isFilament() ? 'Edit filament' : 'Edit supply')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('gray')
                ->url(fn () => SupplyResource::getUrl('edit', ['record' => $this->getRecord()->supply_id])),
        ];
    }
}
