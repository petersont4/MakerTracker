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
 * One spool: how much is left, where it is and everything that was printed with it.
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

    public function getBreadcrumb(): string
    {
        return $this->getRecord()->number();
    }

    /** Shows the new numbers after a change was taken back in the history. */
    #[On(StockActions::CHANGED)]
    public function showNewStock(): void
    {
        $this->getRecord()->refresh();
    }

    #[On(SpoolActions::WEIGH_INSTEAD)]
    public function weighInstead(): void
    {
        $this->replaceMountedAction('weigh');
    }

    protected function getHeaderActions(): array
    {
        return [
            SpoolActions::logPrint(),
            SpoolActions::shrink(),
            SpoolActions::weigh(),
            SpoolActions::move(),
            SpoolActions::finish(),
            // The brand, color, minimum stock and purchases are shared by all spools of the filament.
            Action::make('editFilament')
                ->label('Edit filament')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('gray')
                ->url(fn () => SupplyResource::getUrl('edit', ['record' => $this->getRecord()->supply_id])),
        ];
    }
}
