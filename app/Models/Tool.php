<?php

namespace App\Models;

use App\Enums\Unit;
use App\Models\Concerns\HasLocations;
use App\Models\Concerns\HasPurchases;
use Database\Factories\ToolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Something that is used and kept, such as a soldering iron. */
#[Fillable(['name', 'notes'])]
class Tool extends Model
{
    /** @use HasFactory<ToolFactory> */
    use HasFactory, HasLocations, HasPurchases;

    /**
     * What it was used for.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }

    public function purchaseUnit(): Unit
    {
        return Unit::Pieces;
    }
}
