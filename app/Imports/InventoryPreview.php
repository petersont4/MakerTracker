<?php

namespace App\Imports;

use App\Enums\LocationType;
use App\Models\ImportRow;
use App\Models\Location;
use App\Models\Supply;
use Illuminate\Support\Collection;

/** What there is and where: each row adds a quantity of a supply to a location, as a purchase without a cost. */
class InventoryPreview extends Preview
{
    protected function makeLines(): Collection
    {
        // How much the rows so far added, because the same item can be in the same location twice.
        $added = [];

        return $this->rows->map(function (ImportRow $row) use (&$added) {
            $line = $this->startLine($row, canBeTool: false);
            $location = $this->locationOf($row, $line);
            $line->location = $location['name'];
            $line->locationId = $location['location']?->id;
            $line->isNewLocation = $location['new'] !== [];

            $line->problem ??= match (true) {
                $line->quantity < 0 => 'The quantity is below 0',
                $line->unit->isWhole() && $line->quantity != floor($line->quantity) => 'Pieces need a whole number',
                default => $location['problem'],
            };

            if ($line->status()->isImported()) {
                $key = Values::key($line->name).'|'.Values::key($line->location ?? '');
                $inStock = $line->item === null || $line->isNewLocation ? 0 : $line->item->stockAt($line->locationId);
                $line->before = round($inStock + ($added[$key] ?? 0), 3);
                $line->after = round($line->before + $line->quantity, 3);
                $added[$key] = ($added[$key] ?? 0) + $line->quantity;
            }

            return $line;
        });
    }

    public function save(): void
    {
        foreach ($this->importedLines() as $line) {
            /** @var Supply $supply */
            $supply = $this->itemFor($line);
            $locationId = $line->isNewLocation ? $this->locations->findOrCreate($line->location)->id : $line->locationId;

            if ($line->quantity > 0) {
                // One package with everything in it, so that it is one roll or bottle when it is measured.
                $purchase = $supply->purchases()->create($supply->purchasePackage() === null
                    ? ['packages' => $line->quantity]
                    : ['packages' => 1, 'package_size' => $line->quantity]);
                $supply->placePurchase($purchase, $locationId);
            } elseif ($locationId !== null) {
                $supply->hasSpools() ? $supply->update(['usual_location_id' => $supply->usual_location_id ?? $locationId]) : $supply->locations()->syncWithoutDetaching([$locationId]);
            }
        }
    }

    /**
     * The full names of the locations that will be made.
     *
     * @return Collection<int, string>
     */
    public function newLocations(): Collection
    {
        return $this->importedLines()
            ->filter(fn (Line $line) => $line->isNewLocation)
            ->flatMap(fn (Line $line) => $this->locations->find($line->location)['new'])
            ->unique(Values::key(...))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * The new ones that aren't inside another one, of which the type can be chosen. Also when a wrong type is why
     * they can't be imported.
     *
     * @return Collection<string, array{name: string, type: LocationType}> By Locations::typeKey().
     */
    public function newOuterLocations(): Collection
    {
        return $this->lines
            ->reject(fn (Line $line) => $line->isSkipped || $line->location === null)
            ->map(fn (Line $line) => trim(explode('>', $line->location)[0]))
            ->filter()
            ->unique(Values::key(...))
            ->filter(fn (string $name) => $this->locations->find($name)['new'] !== [])
            ->mapWithKeys(fn (string $name) => [Locations::typeKey($name) => ['name' => $name, 'type' => $this->locations->typeOf($name)]]);
    }

    /** @return array{location: ?Location, name: ?string, new: list<string>, problem: ?string} */
    private function locationOf(ImportRow $row, Line $line): array
    {
        if ($row->value('location') !== null) {
            return $this->locations->find((string) $row->value('location'));
        }

        // Without a location, it goes where the item usually is.
        $usual = Location::query()->with('parent.parent')->find($line->item?->usualLocationId());

        return ['location' => $usual, 'name' => $usual?->fullNameWithPosition(), 'new' => [], 'problem' => null];
    }
}
