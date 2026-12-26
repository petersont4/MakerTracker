<?php

namespace App\Providers;

use App\Support\Environment;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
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
    }
}
