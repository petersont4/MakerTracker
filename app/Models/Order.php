<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Something ordered at a store. What is received from it becomes purchases, which follow the
 * store, order number, date and costs of the order when those change.
 */
#[Fillable(['store', 'order_number', 'ordered_on', 'expected_on', 'tracking', 'shipping', 'tax', 'notes'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ordered_on' => 'date',
            'expected_on' => 'date',
            'shipping' => 'float',
            'tax' => 'float',
        ];
    }

    protected static function booted(): void
    {
        // The database deletes its items, without telling them.
        static::deleting(fn (self $order) => $order->items->each(fn (OrderItem $item) => $item->orderFor([])));
        static::updated(fn (self $order) => $order->updatePurchases());
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** What to call it, such as "Sample Electronics, 1234". */
    public function name(): string
    {
        return $this->store.', '.($this->order_number ?? $this->ordered_on->isoFormat('ll'));
    }

    public function status(): OrderStatus
    {
        return OrderStatus::of($this->items->sum->packagesOnOrder(), $this->items->sum->receivedPackages());
    }

    /** Whether something still has to arrive. */
    public function isOpen(): bool
    {
        return $this->items->contains(fn (OrderItem $item) => $item->packagesOnOrder() > 0);
    }

    public function isLate(): bool
    {
        return $this->expected_on !== null && $this->expected_on->isBefore(today()) && $this->isOpen();
    }

    /** @param  Builder<static>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereHas('items', fn (Builder $query) => $query->open());
    }

    /** @param  Builder<static>  $query */
    public function scopeLate(Builder $query): void
    {
        $query->open()->whereDate('expected_on', '<', today());
    }

    /** The tracking, when that is a link. */
    public function trackingLink(): ?string
    {
        return Str::isUrl($this->tracking ?? '', ['http', 'https']) ? $this->tracking : null;
    }

    /** What the items cost, without the ones of which the cost isn't known. */
    public function subtotal(): float
    {
        return round($this->items->sum(fn (OrderItem $item) => $item->packages * $item->package_cost), 2);
    }

    /** With shipping and tax. */
    public function total(): float
    {
        return round($this->subtotal() + $this->shipping + $this->tax, 2);
    }

    /**
     * What one package of an item cost with its share of the shipping and tax. That is spread by price over
     * everything that was ordered, so canceling an item doesn't make the others more expensive.
     */
    public function costWithExtras(OrderItem $item): ?float
    {
        if ($item->package_cost === null) {
            return null;
        }

        $extras = $this->shipping + $this->tax;

        if ($this->subtotal() > 0) {
            return round($item->package_cost * (1 + $extras / $this->subtotal()), 4);
        }

        // Everything was free, so all packages get the same share.
        return round($extras / $this->items->whereNotNull('package_cost')->sum('packages'), 4);
    }

    /**
     * Turns items into purchases, and puts supplies in stock. An item can be in several rows, one for each location.
     *
     * @param  iterable<array{order_item_id: int, packages: float, location_id: ?int}>  $rows
     * @return Collection<int, Purchase>
     */
    public function receive(iterable $rows): Collection
    {
        $received = new Collection;

        $this->changeItems(function () use ($rows, $received) {
            foreach ($rows as $row) {
                $item = $this->items->findOrFail($row['order_item_id']);
                $item->refuseMoreThanOnOrder($row['packages']);

                if ($item->item() instanceof Supply) {
                    $item->setAside($row['packages'] * $item->package_size);
                }

                // Each location gets a purchase of its own, so it can be taken back without touching the others.
                $purchase = $item->item()->purchases()->create([
                    'order_item_id' => $item->id,
                    'packages' => $row['packages'],
                    'package_size' => $item->package_size,
                    ...$this->purchaseDetails($item),
                ]);
                $item->purchases->push($purchase);
                $received->push($purchase);

                if ($item->item() instanceof Supply) {
                    $item->item()->placePurchase($purchase, $row['location_id']);
                } elseif ($row['location_id'] !== null) {
                    $item->item()->locations()->syncWithoutDetaching([$row['location_id']]);
                }
            }
        });

        return $received;
    }

    /** Cancels everything that didn't arrive yet. */
    public function cancel(?string $note = null, bool $isStillNeeded = true): void
    {
        $this->changeItems(function () use ($note, $isStillNeeded) {
            foreach ($this->items as $item) {
                if ($item->packagesOnOrder() > 0) {
                    $item->cancel($item->packagesOnOrder(), $note, $isStillNeeded);
                }
            }
        });
    }

    /** Gives everything that was received the details that the order has now. */
    public function updatePurchases(): void
    {
        $this->load('items.purchases');

        foreach ($this->items as $item) {
            foreach ($item->purchases as $purchase) {
                $purchase->update($this->purchaseDetails($item));
            }
        }
    }

    /** @return array<string, mixed> */
    private function purchaseDetails(OrderItem $item): array
    {
        return [
            'package_cost' => $this->costWithExtras($item),
            'store' => $this->store,
            'order_number' => $this->order_number,
            'purchased_on' => $this->ordered_on,
        ];
    }

    /** @param  callable(): void  $change */
    private function changeItems(callable $change): void
    {
        DB::transaction(function () use ($change) {
            // A second click waits here, and then sees what the first one did.
            static::query()->whereKey($this->id)->lockForUpdate()->first();
            $this->load(['items.purchases', 'items.supply', 'items.tool']);

            $change();
        });

        $this->unsetRelation('items');
    }
}
