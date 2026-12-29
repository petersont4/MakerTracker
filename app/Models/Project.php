<?php

namespace App\Models;

use App\Support\PriceLine;
use App\Support\ProjectPrice;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/** Something that is being made, for a customer or, without one, for yourself. */
#[Fillable(['name', 'customer_id', 'project_status_id', 'notes', 'photos', 'labor_rate', 'markup'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /** Photos are on this disk, which only people who are logged in get links to. */
    public const PHOTO_DISK = 'local';

    /** What cost() needs. Load these along with a list of projects. */
    public const COST_RELATIONS = ['stockChanges.purchase.supply.purchases', 'stockChanges.costPurchase.supply.purchases', 'timeEntries.printer'];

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
            'labor_rate' => 'float',
            'markup' => 'float',
        ];
    }

    protected static function booted(): void
    {
        // Kept on the project, so that a new rate in the settings is only for new projects.
        static::creating(function (self $project) {
            $project->labor_rate ??= SiteSetting::current()->labor_rate;
            $project->markup ??= SiteSetting::current()->markup;
        });

        static::deleted(fn (self $project) => Storage::disk(self::PHOTO_DISK)->delete($project->photos ?? []));

        // The database deletes what it needed along with it, so what was set aside is free then.
        static::deleting(fn (self $project) => $project->neededSupplies->loadMissing('supply'));
        static::deleted(fn (self $project) => $project->updateSetAside());

        static::updated(function (self $project) {
            if ($project->wasChanged('project_status_id')) {
                $project->updateSetAside();
            }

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

    /** @return HasMany<NeededSupply, $this> */
    public function neededSupplies(): HasMany
    {
        return $this->hasMany(NeededSupply::class);
    }

    /** Nothing is set aside for a complete project, so this changes when its status does. */
    public function updateSetAside(): void
    {
        $this->neededSupplies->each(fn (NeededSupply $needed) => $needed->supply->updateSetAside());
    }

    /** @param  Builder<static>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereHas('status', fn (Builder $query) => $query->where('is_complete', false));
    }

    /** @return BelongsToMany<Tool, $this> */
    public function tools(): BelongsToMany
    {
        return $this->belongsToMany(Tool::class);
    }

    /**
     * All hours, of labor and of printers.
     *
     * @return HasMany<TimeEntry, $this>
     */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class)->chaperone('project');
    }

    /** @return HasMany<TimeEntry, $this> */
    public function labor(): HasMany
    {
        return $this->timeEntries()->whereNull('tool_id');
    }

    /** @return HasMany<TimeEntry, $this> */
    public function printerHours(): HasMany
    {
        return $this->timeEntries()->whereNotNull('tool_id');
    }

    /** What an hour of labor costs. A project without its own rate has the one in the settings. */
    public function laborRate(): ?float
    {
        return $this->labor_rate ?? SiteSetting::current()->labor_rate;
    }

    /** What the supplies, labor and printer hours cost so far. Those without a known cost count as nothing. */
    public function cost(): float
    {
        return $this->stockChanges->sum(fn (StockChange $change) => $change->cost() ?? 0)
            + $this->timeEntries->sum(fn (TimeEntry $entry) => $entry->cost() ?? 0);
    }

    /**
     * How long it will take in total, for the estimate.
     *
     * @return HasMany<ExpectedHours, $this>
     */
    public function expectedHours(): HasMany
    {
        return $this->hasMany(ExpectedHours::class)->chaperone('project');
    }

    /** @return HasMany<ProjectCharge, $this> */
    public function charges(): HasMany
    {
        return $this->hasMany(ProjectCharge::class)->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** What is added to the cost of materials, in percent. A project without its own markup has the one in the settings. */
    public function markup(): float
    {
        return $this->markup ?? SiteSetting::current()->markup ?? 0;
    }

    /** @return Collection<int, PriceLine> What the customer pays for, as it is now. An invoice keeps its own copy. */
    public function priceLines(): Collection
    {
        return (new ProjectPrice($this))->lines();
    }

    public function paid(): float
    {
        return round($this->payments->sum('amount'), 2);
    }

    /** What has to happen before there can be an invoice, or null when there can be one now. */
    public function whyNoInvoice(): ?string
    {
        $reason = match (true) {
            $this->invoice()->exists() => 'This project has an invoice already.',
            ! $this->isComplete() => 'Complete the project first.',
            $this->customer_id === null => 'Choose a customer first.',
            default => null,
        };

        if ($reason !== null) {
            return $reason;
        }

        $lines = $this->priceLines();

        return match (true) {
            $lines->isEmpty() => 'There is nothing to invoice.',
            round($lines->sum('amount'), 2) < 0 => 'The total is below $0.',
            default => null,
        };
    }

    public function isComplete(): bool
    {
        return $this->status->is_complete;
    }
}
