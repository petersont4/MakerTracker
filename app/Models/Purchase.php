<?php

namespace App\Models;

use App\Enums\StockChangeType;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One time that a tool or a supply was bought: how many packages, how much is in each
 * one and what each one cost. Something bought loose, such as a tool, has a package size of 1.
 * The cost, store, order number and date are null when they aren't known.
 *
 * The database fills in quantity (everything in all packages) and total_cost.
 *
 * One that was received from an order gets its details from that order, so they are changed there.
 *
 * A purchase of a supply goes into stock by itself, and changing or deleting it changes the stock.
 */
#[Fillable(['order_item_id', 'packages', 'package_size', 'package_cost', 'store', 'order_number', 'purchased_on'])]
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'package_size' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'packages' => 'float',
            'package_size' => 'float',
            'package_cost' => 'float',
            'quantity' => 'float',
            'total_cost' => 'decimal:2',
            'purchased_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::created(fn (self $purchase) => $purchase->supply?->addPurchaseToStock($purchase));

        // Before saving, because these refuse to take away what was used already.
        static::updating(fn (self $purchase) => $purchase->isDirty(['packages', 'package_size'])
            ? $purchase->supply?->correctPurchase($purchase, $purchase->totalQuantity())
            : null);
        // It is on order again, and so is what it was for.
        static::deleted(fn (self $purchase) => $purchase->orderItem?->unsetRelations()->takeFromOrderLists());
        static::deleting(fn (self $purchase) => $purchase->supply?->correctPurchase($purchase, 0));
    }

    /** The same as the quantity from the database, which isn't there yet while saving. */
    public function totalQuantity(): float
    {
        return round($this->packages * $this->package_size, 3);
    }

    /**
     * The stock change that put it in stock. Others can take some of it out.
     *
     * @return HasOne<StockChange, $this>
     */
    public function stockEntry(): HasOne
    {
        return $this->hasOne(StockChange::class)->where('type', StockChangeType::Purchase);
    }

    /** @return HasMany<Spool, $this> */
    public function spools(): HasMany
    {
        return $this->hasMany(Spool::class);
    }

    /** How many spools, rolls or bottles it is. Something bought loose, such as 12.5 ft of wire, is one roll. */
    public function containerCount(): int
    {
        return $this->isLoose() ? 1 : (int) $this->packages;
    }

    /** How much was in each of those. */
    public function containerSize(): float
    {
        return $this->isLoose() ? $this->totalQuantity() : $this->package_size;
    }

    private function isLoose(): bool
    {
        return $this->package_size == 1 || $this->packages != (int) $this->packages;
    }

    /** @return BelongsTo<Tool, $this> */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    /** @return BelongsTo<Supply, $this> */
    public function supply(): BelongsTo
    {
        return $this->belongsTo(Supply::class);
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** What one piece, foot, gram and so on cost, not rounded. Null when the cost isn't known. */
    public function unitCost(): ?float
    {
        return $this->package_cost === null ? null : $this->package_cost / $this->package_size;
    }

    /**
     * What one costs when it goes out of stock. When that isn't known, it is the highest cost the supply
     * was ever bought at. Null when none of its purchases have a cost.
     */
    public function unitCostWhenUsed(): ?float
    {
        return $this->unitCost() ?? $this->supply->purchases->map->unitCost()->max();
    }
}
