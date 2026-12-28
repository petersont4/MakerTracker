<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * How much of a supply a project still needs, without what it used already. Each part of it is in one of three places:
 * set aside in stock, on order, or on the order list. HasSetAside and OrderItem move it between those.
 *
 * It doesn't count while its project is complete.
 */
#[Fillable(['project_id', 'supply_id', 'to_order', 'set_aside'])]
class NeededSupply extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = [
        'to_order' => 0,
        'set_aside' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'to_order' => 'float',
            'set_aside' => 'float',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Supply, $this> */
    public function supply(): BelongsTo
    {
        return $this->belongsTo(Supply::class);
    }

    /**
     * What it was ordered with. The quantity in the pivot is what still has to arrive for this project.
     *
     * @return BelongsToMany<OrderItem, $this>
     */
    public function orderItems(): BelongsToMany
    {
        return $this->belongsToMany(OrderItem::class)->withPivot('quantity');
    }

    public function onOrder(): float
    {
        return round($this->orderItems->sum(fn (OrderItem $item) => (float) $item->pivot->quantity), 3);
    }

    public function needed(): float
    {
        return round($this->to_order + $this->set_aside + $this->onOrder(), 3);
    }

    /** @param  Builder<static>  $query */
    public function scopeOfOpenProjects(Builder $query): void
    {
        $query->whereHas('project', fn (Builder $query) => $query->open());
    }

    /**
     * Without the ones of which everything was used.
     *
     * @param  Builder<static>  $query
     */
    public function scopeStillNeeded(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('to_order', '>', 0)
            ->orWhere('set_aside', '>', 0)
            ->orWhereHas('orderItems', fn (Builder $query) => $query->where('needed_supply_order_item.quantity', '>', 0)));
    }
}
