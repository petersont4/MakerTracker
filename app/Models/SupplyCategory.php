<?php

namespace App\Models;

use Database\Factories\SupplyCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kind of supply, such as "Resistors", to find things by. */
#[Fillable(['name'])]
class SupplyCategory extends Model
{
    /** @use HasFactory<SupplyCategoryFactory> */
    use HasFactory;

    /** @return HasMany<Supply, $this> */
    public function supplies(): HasMany
    {
        return $this->hasMany(Supply::class);
    }
}
