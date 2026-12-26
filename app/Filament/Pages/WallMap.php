<?php

namespace App\Filament\Pages;

use App\Enums\LocationType;
use App\Models\Location;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use UnitEnum;

/** Every board as it hangs on the wall. Searching highlights the places that match. */
class WallMap extends Page
{
    protected static ?string $title = 'Wall map';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?int $navigationSort = 3;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected string $view = 'filament.pages.wall-map';

    #[Url]
    public string $find = '';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $boards = Location::query()
            ->where('type', LocationType::Board)
            ->with('children')
            ->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);

        $matches = $this->matches();

        return [
            'boards' => $boards,
            'matches' => $matches,
            // A compartment isn't on the map itself, so the drawer it is in is highlighted.
            'highlighted' => $matches
                ->map(fn (Location $match) => $match->type === LocationType::Compartment ? $match->parent_id : $match->id)
                ->all(),
        ];
    }

    /** @return Collection<int, Location> */
    private function matches(): Collection
    {
        $find = trim($this->find);

        if ($find === '') {
            return new Collection;
        }

        return Location::query()
            ->whereNotNull('name')
            ->with('parent.parent')
            ->get()
            ->filter(fn (Location $location) => Str::contains($location->name, $find, ignoreCase: true))
            ->sortBy(fn (Location $location) => $location->fullName(), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }
}
