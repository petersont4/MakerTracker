<?php

namespace App\Models\Concerns;

use App\Enums\Unit;
use App\Models\Purchase;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Shared by tools and supplies: both keep every purchase separately, at its own price. */
trait HasPurchases
{
    /** @return HasMany<Purchase, $this> */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /** What its purchases are counted in. */
    abstract public function purchaseUnit(): Unit;

    /** What it is bought in, such as "spool". Null when it is bought by the piece, foot and so on. */
    public function purchasePackage(): ?string
    {
        return null;
    }
}
