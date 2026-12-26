<?php

namespace App\Filament;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Collection;

/**
 * A searchable dropdown of texts that were used before, such as store names.
 * The + button adds a new one. The text itself is stored, so there is no table behind the list.
 */
class ReusableTextSelect
{
    /**
     * @param  Closure(): Collection<int, string>  $used  The texts to choose from.
     * @param  string  $noun  What one is called, such as "store".
     */
    public static function make(string $name, Closure $used, string $noun, int $maxLength = 255): Select
    {
        return Select::make($name)
            // The chosen one is always in the list, also when it was just added and isn't saved yet.
            ->options(fn (?string $state) => $used()
                ->push($state)
                ->filter()
                ->unique()
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->mapWithKeys(fn (string $text) => [$text => $text]))
            ->searchable()
            ->noOptionsMessage("Use the + button to add a {$noun}.")
            ->noSearchResultsMessage("Not in the list yet. Use the + button to add a {$noun}.")
            ->createOptionForm([
                TextInput::make('text')
                    ->label('Name')
                    ->required()
                    ->trim()
                    ->maxLength($maxLength),
            ])
            // An existing text in other capitals is the same one.
            ->createOptionUsing(fn (array $data) => $used()->first(fn (string $text) => mb_strtolower($text) === mb_strtolower($data['text'])) ?? $data['text'])
            ->createOptionModalHeading("New {$noun}")
            ->createOptionAction(fn (Action $action) => $action->label("New {$noun}"));
    }
}
