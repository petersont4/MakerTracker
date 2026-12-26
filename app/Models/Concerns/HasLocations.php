<?php

namespace App\Models\Concerns;

use App\Models\Location;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/** Shared by tools and supplies: both can be stored in several locations, or in none yet. */
trait HasLocations
{
    /** @return BelongsToMany<Location, $this> */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class);
    }

    /**
     * The full name of each location, such as "Drawer wall > M2 (Row 15, Column 1)".
     *
     * @return Collection<int, string>
     */
    public function locationNames(): Collection
    {
        return $this->locations->toBase()
            ->map(fn (Location $location) => $location->fullNameWithPosition())
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }
}
