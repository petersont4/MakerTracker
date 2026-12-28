<?php

namespace App\Models;

use Database\Factories\ProjectStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How far along a project can be, such as "In progress". The permanent one, "Complete",
 * can't be changed or deleted, so there is always a way to finish a project.
 */
#[Fillable(['name', 'is_complete', 'position'])]
class ProjectStatus extends Model
{
    /** @use HasFactory<ProjectStatusFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_complete' => 'boolean',
            'is_permanent' => 'boolean',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // A new one goes at the end of the list.
        static::creating(fn (self $status) => $status->position ??= self::query()->max('position') + 1);

        static::updated(fn (self $status) => $status->wasChanged('is_complete')
            ? $status->projects->each(fn (Project $project) => $project->updateSetAside())
            : null);
    }

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** What a new project starts with: the first one in the list that doesn't mean the work is done. */
    public static function forNewProjects(): ?self
    {
        return self::query()->orderBy('is_complete')->orderBy('position')->first();
    }
}
