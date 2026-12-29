<?php

namespace App\Imports;

use App\Enums\LocationType;
use App\Models\Location;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Finds locations by their full name, such as "Drawer wall > M2 > M2 Nut", and makes the ones that don't exist yet.
 *
 * What a new one is follows from what it is inside of: in a wall board it is a drawer, and in a drawer it is a compartment.
 */
class Locations
{
    /** @var array<int|string, Collection<int, Location>> What is inside each location, by its id. The key is empty for what isn't inside another one. */
    private array $inside;

    /** @param  array<string, string>  $types  The LocationType of new ones that aren't inside another one, by typeKey(). */
    public function __construct(private array $types)
    {
        $this->inside = Location::query()->with('parent.parent')->get()->toBase()->groupBy(fn (Location $location) => $location->parent_id ?? '')->all();
    }

    /**
     * Looks up a full name, without making anything.
     *
     * @return array{location: ?Location, name: string, new: list<string>, problem: ?string} The location when all of it exists. "new" has the full name of each one that doesn't, from the outside in.
     */
    public function find(string $path): array
    {
        $names = $this->split($path);
        $location = null;
        $type = null;
        $full = $new = [];

        foreach ($names as $index => $name) {
            if ($name === '' || mb_strlen($name) > 255) {
                return $this->problem($path, $name === '' ? 'Part of the location is empty' : 'The location is too long');
            }

            if ($new === []) {
                $matches = $this->matches($location, $name);

                if ($matches->count() > 1) {
                    return $this->problem($path, "There are {$matches->count()} locations called {$name}. Add the position, such as {$matches->first()->fullNameWithPosition()}");
                }

                if ($matches->isNotEmpty()) {
                    $location = $matches->first();
                    $type = $location->type;
                    $full[] = $location->label();

                    continue;
                }
            }

            $type = $index === 0 ? $this->typeOf($name) : $this->typeInside($type, $new === [] ? $location : null);

            if ($type === null) {
                return $this->problem($path, "There can't be a location inside {$full[$index - 1]}");
            }

            $full[] = $name;
            $new[] = implode(' > ', $full);
        }

        return ['location' => $new === [] ? $location : null, 'name' => implode(' > ', $full), 'new' => $new, 'problem' => null];
    }

    /** Finds a location, or makes it with everything it is inside of. It has to be one that find() has no problem with. */
    public function findOrCreate(string $path): Location
    {
        $location = null;

        foreach ($this->split($path) as $name) {
            $location = $this->matches($location, $name)->first() ?? $this->create($location, $name);
        }

        return $location;
    }

    /** What a new location is that isn't inside another one. Without a choice, it is guessed from its name. */
    public function typeOf(string $name): LocationType
    {
        return LocationType::tryFrom($this->types[self::typeKey($name)] ?? '') ?? match (true) {
            Str::contains($name, ['shelving', 'shelf', 'shelves'], ignoreCase: true) => LocationType::Shelving,
            Str::contains($name, 'filament', ignoreCase: true) => LocationType::FilamentRow,
            default => LocationType::Board,
        };
    }

    /** A key for a name that can be the name of a field too. */
    public static function typeKey(string $name): string
    {
        return 'type_'.md5(Values::key($name));
    }

    /** @return list<string> */
    private function split(string $path): array
    {
        return array_map(Str::squish(...), explode('>', $path));
    }

    /** @return Collection<int, Location> */
    private function matches(?Location $parent, string $name): Collection
    {
        $key = Values::key($name);
        $inside = $this->inside[$parent->id ?? ''] ?? collect();
        $withPosition = fn (Location $location) => $location->position() === null ? $location->label() : "{$location->label()} ({$location->position()})";

        $matches = $inside->filter(fn (Location $location) => Values::key($location->label()) === $key)->values();

        return $matches->isNotEmpty() ? $matches : $inside->filter(fn (Location $location) => Values::key($withPosition($location)) === $key)->values();
    }

    private function typeInside(LocationType $type, ?Location $parent): ?LocationType
    {
        $possible = LocationType::inside($type);
        $inside = $this->inside[$parent->id ?? 0] ?? collect();

        // On a board that only has hooks, the next one is a hook too.
        return $type === LocationType::Board && $inside->isNotEmpty() && $inside->every(fn (Location $location) => $location->type === LocationType::Hook)
            ? LocationType::Hook
            : $possible[0] ?? null;
    }

    private function create(?Location $parent, string $name): Location
    {
        $type = $parent === null ? $this->typeOf($name) : $this->typeInside($parent->type, $parent);

        // Nobody knows its position yet, so that stays empty.
        $location = Location::query()->create([
            'parent_id' => $parent?->id,
            'type' => $type,
            'name' => $name,
            ...($type->isOnGrid() ? ['width' => 1, 'height' => 1] : []),
        ]);
        $this->inside[$parent->id ?? ''] = ($this->inside[$parent->id ?? ''] ?? collect())->push($location);

        return $location;
    }

    /** @return array{location: null, name: string, new: list<string>, problem: string} */
    private function problem(string $path, string $problem): array
    {
        return ['location' => null, 'name' => $path, 'new' => [], 'problem' => $problem];
    }
}
