<?php

namespace App\Models;

use Database\Factories\PackageTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** What supplies can be bought in, such as "spool" or "bottle". */
#[Fillable(['name'])]
class PackageType extends Model
{
    /** @use HasFactory<PackageTypeFactory> */
    use HasFactory;

    /** @return HasMany<Supply, $this> */
    public function supplies(): HasMany
    {
        return $this->hasMany(Supply::class);
    }

    /** Stored in lowercase, because it is used in the middle of sentences: "cost per spool". */
    protected function name(): Attribute
    {
        return Attribute::set(fn (string $value) => Str::lower($value));
    }
}
