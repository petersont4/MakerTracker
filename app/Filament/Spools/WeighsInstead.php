<?php

namespace App\Filament\Spools;

use Livewire\Attributes\On;

/** For a list of spools: swaps the open window for the one that weighs the same spool. */
trait WeighsInstead
{
    #[On(SpoolActions::WEIGH_INSTEAD)]
    public function weighInstead(int $spool): void
    {
        $this->replaceMountedAction('weigh', context: ['table' => true, 'recordKey' => (string) $spool]);
    }
}
