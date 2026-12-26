<?php

namespace App\Providers;

use App\Support\Environment;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // On the real site, Laravel refuses commands that empty the database, such as migrate:fresh.
        DB::prohibitDestructiveCommands(! Environment::isForTesting());

        // The main color can be red too, so a delete button also looks different: an outline and a trash can.
        // Edit buttons are gray, so they do not look like a warning.
        DeleteAction::configureUsing(fn (DeleteAction $action) => $action->outlined()->icon(Heroicon::OutlinedTrash));
        EditAction::configureUsing(fn (EditAction $action) => $action->color('gray'));

        // Dropdowns look like the rest of the app, and the browser doesn't cover fields with its own suggestions.
        // A field that wants those, such as the username, turns them on itself.
        Select::configureUsing(fn (Select $select) => $select->native(false));
        SelectFilter::configureUsing(fn (SelectFilter $filter) => $filter->native(false));
        TextInput::configureUsing(fn (TextInput $input) => $input->autocomplete(false));
    }
}
