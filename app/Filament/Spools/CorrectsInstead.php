<?php

namespace App\Filament\Spools;

use App\Models\Spool;
use Livewire\Attributes\On;

/** For a list of spools: swaps the open window for the one that weighs the same spool, or counts what is left. */
trait CorrectsInstead
{
    #[On(SpoolActions::CORRECT_INSTEAD)]
    public function correctInstead(int $spool): void
    {
        $this->replaceMountedAction(SpoolActions::correctionFor(Spool::query()->findOrFail($spool)), context: ['table' => true, 'recordKey' => (string) $spool]);
    }
}
