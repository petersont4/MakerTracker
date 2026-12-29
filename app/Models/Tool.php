<?php

namespace App\Models;

use App\Enums\Unit;
use App\Models\Concerns\HasImageAndFiles;
use App\Models\Concerns\HasLocations;
use App\Models\Concerns\HasPurchases;
use Database\Factories\ToolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something that is used and kept, such as a soldering iron. Printers also have an hourly rate. */
#[Fillable(['name', 'image', 'purchase_url', 'notes', 'is_printer', 'hourly_rate'])]
class Tool extends Model
{
    /** @use HasFactory<ToolFactory> */
    use HasFactory, HasImageAndFiles, HasLocations, HasPurchases;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_printer' => 'boolean',
            'hourly_rate' => 'float',
        ];
    }

    /**
     * What it was used for.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }

    /**
     * How long it ran, for a printer.
     *
     * @return HasMany<TimeEntry, $this>
     */
    public function printerHours(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function purchaseUnit(): Unit
    {
        return Unit::Pieces;
    }
}
