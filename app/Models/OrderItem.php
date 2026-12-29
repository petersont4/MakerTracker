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
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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
        static::deleting(fn (self $item) => $item->putBackOnOrderLists());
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

    /**
     * The projects that some of it is for. The quantity in the pivot is what still has to arrive for each.
     *
     * @return BelongsToMany<NeededSupply, $this>
     */
    public function neededSupplies(): BelongsToMany
    {
        return $this->belongsToMany(NeededSupply::class)->withPivot('quantity')->orderBy('needed_supplies.id');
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

    /**
     * Chooses which projects it is for. What they need comes off their order lists.
     *
     * @param  array<int|string>  $neededIds  The ids of their NeededSupply records.
     */
    public function orderFor(array $neededIds): void
    {
        DB::transaction(function () use ($neededIds) {
            $this->putBackOnOrderLists();
            $this->neededSupplies()->sync(NeededSupply::query()->where('supply_id', $this->supply_id)->findMany($neededIds)->modelKeys());
            $this->unsetRelations();
            $this->takeFromOrderLists();
        });
    }

    /** Takes what its projects have to order off their lists, as far as there is enough on order. The first projects go first. */
    public function takeFromOrderLists(): void
    {
        $this->load('neededSupplies');
        $left = round($this->quantityOnOrder() - $this->neededOnOrder(), 3);

        foreach ($this->neededSupplies as $needed) {
            $quantity = min($left, $needed->to_order);

            if ($quantity > 0) {
                $needed->update(['to_order' => round($needed->to_order - $quantity, 3)]);
                $this->changeNeeded($needed, $quantity);
                $left = round($left - $quantity, 3);
            }
        }
    }

    /** Sets what arrived aside for its projects. This goes before adding the purchase, because what isn't set aside is divided then. */
    public function setAside(float $quantity): void
    {
        $this->load('neededSupplies');

        foreach ($this->neededSupplies as $needed) {
            $arrived = min($quantity, (float) $needed->pivot->quantity);

            if ($arrived > 0) {
                $needed->update(['set_aside' => round($needed->set_aside + $arrived, 3)]);
                $this->changeNeeded($needed, -$arrived);
                $quantity = round($quantity - $arrived, 3);
            }
        }
    }

    /** What still has to arrive, in pieces, grams and so on. */
    public function quantityOnOrder(): float
    {
        return round($this->packagesOnOrder() * $this->package_size, 3);
    }

    /** How much of it still has to arrive for projects. */
    public function neededOnOrder(): float
    {
        return round($this->neededSupplies->sum(fn (NeededSupply $needed) => (float) $needed->pivot->quantity), 3);
    }

    /** What its projects need, but isn't coming anymore. The last projects are the first to miss it. */
    private function putBackOnOrderLists(float $stillComing = 0, bool $isStillNeeded = true): void
    {
        $this->load('neededSupplies');
        $missing = round($this->neededOnOrder() - $stillComing, 3);

        foreach ($this->neededSupplies->reverse() as $needed) {
            $quantity = min($missing, (float) $needed->pivot->quantity);

            if ($quantity > 0) {
                $this->changeNeeded($needed, -$quantity);
                $missing = round($missing - $quantity, 3);

                if ($isStillNeeded) {
                    $needed->update(['to_order' => round($needed->to_order + $quantity, 3)]);
                }
            }
        }

        // There can be some in stock by now.
        $this->neededSupplies->first()?->supply->updateSetAside();
    }

    private function changeNeeded(NeededSupply $needed, float $difference): void
    {
        $needed->pivot->quantity = round($needed->pivot->quantity + $difference, 3);
        $this->neededSupplies()->updateExistingPivot($needed->id, ['quantity' => $needed->pivot->quantity]);
    }

    /**
     * Some of it isn't coming, or arrived broken.
     *
     * @param  bool  $isStillNeeded  Whether what was for projects goes back on their order lists.
     */
    public function cancel(float $packages, ?string $note = null, bool $isStillNeeded = true): void
    {
        $this->refuseMoreThanOnOrder($packages);

        $this->canceled_packages = round($this->canceled_packages + $packages, 3);
        $this->cancel_note = $note;
        $this->save();
        $this->putBackOnOrderLists($this->quantityOnOrder(), $isStillNeeded);
    }

    public function undoCancel(): void
    {
        $this->canceled_packages = 0;
        $this->cancel_note = null;
        $this->save();
        $this->takeFromOrderLists();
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
