<?php

namespace App\Models\Concerns;

use App\Enums\Unit;
use App\Models\OrderItem;
use App\Models\Purchase;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/** Shared by tools and supplies: both keep every purchase separately, at its own price. */
trait HasPurchases
{
    /** @return HasMany<Purchase, $this> */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class)->chaperone();
    }

    /**
     * The ones that still have to arrive. For a list, load it with "order" and "purchases".
     *
     * @return HasMany<OrderItem, $this>
     */
    public function openOrderItems(): HasMany
    {
        return $this->orderItems()->open();
    }

    /** How much still has to arrive. It isn't in stock yet. */
    public function quantityOnOrder(): float
    {
        return round($this->openOrderItems->sum(fn (OrderItem $item) => $item->packagesOnOrder() * $item->package_size), 3);
    }

    /** What its purchases are counted in. */
    abstract public function purchaseUnit(): Unit;

    /** What it is bought in, such as "spool". Null when it is bought by the piece, foot and so on. */
    public function purchasePackage(): ?string
    {
        return null;
    }

    /** Such as "2 spools of 1,000 g", or "12.5 ft" for something bought loose. */
    public function describeQuantity(float $packages, float $packageSize): string
    {
        $size = $this->purchaseUnit()->format($packageSize);

        return match (true) {
            $this->purchasePackage() !== null => Number::format($packages, maxPrecision: 3).' '.Str::plural($this->purchasePackage(), $packages).' of '.$size,
            $packageSize != 1 => Number::format($packages, maxPrecision: 3).' x '.$size,
            default => $this->purchaseUnit()->format($packages),
        };
    }

    /** What the cost of one package is called, such as "per spool", "each" or "per foot". */
    public function costLabel(): string
    {
        return match (true) {
            $this->purchasePackage() !== null => 'per '.$this->purchasePackage(),
            $this->purchaseUnit()->isWhole() => 'each',
            default => 'per '.$this->purchaseUnit()->singular(),
        };
    }
}
