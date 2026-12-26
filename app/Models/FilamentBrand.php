<?php

namespace App\Models;

use App\Models\Concerns\NamesFilament;
use Database\Factories\FilamentBrandFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Who makes a filament. Its empty spools say what to subtract when a spool is weighed. */
#[Fillable(['name'])]
class FilamentBrand extends Model
{
    /** @use HasFactory<FilamentBrandFactory> */
    use HasFactory, NamesFilament;

    /** @return HasMany<EmptySpool, $this> */
    public function emptySpools(): HasMany
    {
        return $this->hasMany(EmptySpool::class);
    }
}
