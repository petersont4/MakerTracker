<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** Something that is being made, for a customer or, without one, for yourself. */
#[Fillable(['name', 'customer_id', 'project_status_id', 'notes', 'photos'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /** Photos are on this disk, which only people who are logged in get links to. */
    public const PHOTO_DISK = 'local';

    /** What cost() and suppliesWithoutCost() need. Load these along with a list of projects. */
    public const COST_RELATIONS = ['stockChanges.purchase.supply.purchases', 'stockChanges.costPurchase.supply.purchases'];

    public const PHOTO_FOLDER = 'project-photos';

    /** What to show instead of a customer when there is none. */
    public const NO_CUSTOMER = 'Myself';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'photos' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $project) => Storage::disk(self::PHOTO_DISK)->delete($project->photos ?? []));

        static::updated(function (self $project) {
            $removed = array_diff($project->getOriginal('photos') ?? [], $project->photos ?? []);
            Storage::disk(self::PHOTO_DISK)->delete($removed);
        });
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<ProjectStatus, $this> */
    public function status(): BelongsTo
    {
        return $this->belongsTo(ProjectStatus::class, 'project_status_id');
    }

    /**
     * What was used for it.
     *
     * @return HasMany<StockChange, $this>
     */
    public function stockChanges(): HasMany
    {
        return $this->hasMany(StockChange::class);
    }

    /**
     * The same with one record for each time that something was used. The rest of it is in its batchChanges.
     *
     * @return HasMany<StockChange, $this>
     */
    public function uses(): HasMany
    {
        return $this->stockChanges()->whereIn('id', StockChange::query()->selectRaw('min(id)')->whereNotNull('project_id')->groupBy('batch'));
    }

    /** @return BelongsToMany<Tool, $this> */
    public function tools(): BelongsToMany
    {
        return $this->belongsToMany(Tool::class);
    }

    /** What the supplies cost so far. Those without a known cost count as nothing. */
    public function cost(): float
    {
        return $this->stockChanges->sum(fn (StockChange $change) => $change->cost() ?? 0);
    }

    /** How many of its supplies don't have a known cost. */
    public function suppliesWithoutCost(): int
    {
        return $this->stockChanges->filter(fn (StockChange $change) => $change->cost() === null)->unique('supply_id')->count();
    }

    public function isComplete(): bool
    {
        return $this->status->is_complete;
    }
}
