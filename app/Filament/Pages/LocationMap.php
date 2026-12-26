<?php

namespace App\Filament\Pages;

use App\Enums\LocationType;
use App\Filament\Resources\Locations\LocationResource;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Filament\Resources\Tools\ToolResource;
use App\Models\Location;
use App\Models\Supply;
use App\Models\Tool;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use UnitEnum;

/** Every board as it hangs on the wall. Searching highlights where the places, tools and supplies that match are. */
class LocationMap extends Page
{
    protected static ?string $title = 'Location map';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?int $navigationSort = 4;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected string $view = 'filament.pages.location-map';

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
            'highlighted' => $matches->pluck('spots')->flatten()->unique()->values()->all(),
        ];
    }

    /**
     * The places, tools and supplies with the searched text in their name.
     *
     * @return Collection<int, array{name: string, url: string, details: ?string, spots: list<int>}>
     */
    private function matches(): Collection
    {
        $find = trim($this->find);

        if ($find === '') {
            return collect();
        }

        $isMatch = fn (Location|Tool|Supply $record) => Str::contains($record->name ?? '', $find, ignoreCase: true);

        $items = Tool::with('locations.parent.parent')->get()
            ->concat(Supply::with('locations.parent.parent')->get())
            ->filter($isMatch)
            ->map(fn (Tool|Supply $item) => [
                'name' => $item->name,
                'url' => ($item instanceof Tool ? ToolResource::class : SupplyResource::class)::getUrl('edit', ['record' => $item]),
                'details' => $item->locationNames()->implode(', ') ?: 'None',
                'spots' => $item->locations->map($this->spotOnWall(...))->all(),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);

        $places = Location::with('parent.parent')->get()
            ->filter($isMatch)
            ->map(fn (Location $location) => [
                'name' => $location->fullName(),
                'url' => LocationResource::getUrl('view', ['record' => $location]),
                'details' => $location->position(),
                'spots' => [$this->spotOnWall($location)],
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);

        return $items->toBase()->concat($places)->values();
    }

    /** A compartment isn't on the map itself, so that is the drawer it is in. */
    private function spotOnWall(Location $location): int
    {
        return $location->type === LocationType::Compartment ? $location->parent_id : $location->id;
    }
}
