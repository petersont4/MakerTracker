<?php

namespace App\Models\Concerns;

use App\Models\Supply;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Shared by brands and materials: their name is part of the name of each filament. */
trait NamesFilament
{
    protected static function bootNamesFilament(): void
    {
        static::updated(function (self $part) {
            if ($part->wasChanged('name')) {
                $part->supplies()->get()->each->save();
            }
        });
    }

    /** @return HasMany<Supply, $this> */
    public function supplies(): HasMany
    {
        return $this->hasMany(Supply::class);
    }
}
