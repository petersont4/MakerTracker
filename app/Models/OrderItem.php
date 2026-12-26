<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Exceptions\MoreThanOrdered;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A tool or supply on an order, in packages like a purchase. What wasn't received or canceled is still on order.
 * Its cost is without shipping and tax, and null when it isn't known.
 */
#[Fillable(['tool_id', 'supply_id', 'packages', 'package_size', 'package_cost'])]
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'package_size' => 1,
        'canceled_packages' => 0,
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
            'canceled_packages' => 'float',
        ];
    }

    protected static function booted(): void
    {
        // Its price also changes how shipping and tax are spread.
        static::saved(fn (self $item) => $item->wasRecentlyCreated || $item->wasChanged(['packages', 'package_cost'])
            ? $item->order()->sole()->updatePurchases()
            : null);
        static::deleted(fn (self $item) => $item->order()->sole()->updatePurchases());
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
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

    /**
     * What was received of it.
     *
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /** What was ordered. Null when that was deleted after it arrived. */
    public function item(): Tool|Supply|null
    {
        return $this->supply ?? $this->tool;
    }

    public function name(): string
    {
        return $this->item()?->name ?? 'Deleted item';
    }

    public function receivedPackages(): float
    {
        // Something can't be deleted while it is on order, so by then the rest had arrived. Its purchases are gone.
        return round($this->item() === null ? $this->packages - $this->canceled_packages : $this->purchases->sum('packages'), 3);
    }

    public function packagesOnOrder(): float
    {
        return max(0.0, round($this->packages - $this->canceled_packages - $this->receivedPackages(), 3));
    }

    /** @param  Builder<static>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query
            ->where(fn (Builder $query) => $query->whereNotNull('order_items.tool_id')->orWhereNotNull('order_items.supply_id'))
            // SQLite calculates with fractions that are slightly off, so a difference under 0.001 is none.
            ->whereRaw('order_items.packages - order_items.canceled_packages - 0.0005 > (select coalesce(sum(purchases.packages), 0) from purchases where purchases.order_item_id = order_items.id)');
    }

    public function status(): OrderStatus
    {
        return OrderStatus::of($this->packagesOnOrder(), $this->receivedPackages());
    }

    /** Whether some of it was received or canceled, after which it can't become another item. */
    public function isHandled(): bool
    {
        return $this->canceled_packages > 0 || $this->receivedPackages() > 0;
    }

    /** Some of it isn't coming, or arrived broken. */
    public function cancel(float $packages, ?string $note = null): void
    {
        $this->refuseMoreThanOnOrder($packages);

        $this->canceled_packages = round($this->canceled_packages + $packages, 3);
        $this->cancel_note = $note;
        $this->save();
    }

    public function undoCancel(): void
    {
        $this->canceled_packages = 0;
        $this->cancel_note = null;
        $this->save();
    }

    public function refuseMoreThanOnOrder(float $packages): void
    {
        if ($packages > $this->packagesOnOrder()) {
            throw new MoreThanOrdered($this->packagesOnOrder() > 0
                ? "Only {$this->describe($this->packagesOnOrder())} of {$this->name()} is still on order. If the order is wrong, change its quantity first."
                : "{$this->name()} isn't on order anymore.");
        }
    }

    /** That many packages in words, such as "2 spools of 1,000 g". */
    public function describe(float $packages): string
    {
        return $this->item()?->describeQuantity($packages, $this->package_size) ?? (string) $packages;
    }
}
