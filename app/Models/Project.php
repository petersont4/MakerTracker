<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    public function isComplete(): bool
    {
        return $this->status->is_complete;
    }
}
