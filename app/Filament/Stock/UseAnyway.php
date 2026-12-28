<?php

namespace App\Filament\Stock;

use App\Models\Project;
use App\Models\Supply;
use Closure;
use Filament\Forms\Components\Checkbox;

/** Asks before something is used that is set aside for another project. Hidden when there is enough for everyone. */
class UseAnyway
{
    /**
     * @param  Closure  $supply  Gives the supply, or null when none is chosen yet.
     * @param  Closure  $project  Gives the project that uses it, or null when none is chosen yet.
     * @param  ?Closure  $usedBefore  How much was used already, when that is being changed.
     */
    public static function make(Closure $supply, Closure $project, ?Closure $usedBefore = null): Checkbox
    {
        $missing = function (Checkbox $component) use ($supply, $project, $usedBefore): array {
            $quantity = $component->evaluate(fn (callable $get) => $get('quantity'));
            /** @var ?Supply $chosen */
            $chosen = $component->evaluate($supply);

            // More than there is gets its own message.
            if ($chosen === null || ! is_numeric($quantity)) {
                return [];
            }

            $before = $usedBefore === null ? 0.0 : $component->evaluate($usedBefore);

            if ($quantity > round($chosen->totalStock() + $before, 3)) {
                return [];
            }

            /** @var ?Project $user */
            $user = $component->evaluate($project);

            return array_map($chosen->unit->format(...), $chosen->missingForOthers((float) $quantity, $user, $before));
        };

        return Checkbox::make('use_anyway')
            ->label('Use anyway')
            ->helperText(fn (Checkbox $component) => collect($missing($component))
                ->map(fn (string $quantity, string $name) => "{$quantity} set aside for {$name}.")
                ->implode(' '))
            ->visible(fn (Checkbox $component) => $missing($component) !== [])
            ->accepted()
            ->validationMessages(['accepted' => 'Check this to use it anyway.']);
    }
}
