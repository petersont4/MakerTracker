<?php

namespace App\Models;

use App\Enums\Unit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A type of spool that a brand uses, such as "Cardboard", with its weight in grams without filament. */
#[Fillable(['name', 'weight'])]
class EmptySpool extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weight' => 'float',
        ];
    }

    /** @return BelongsTo<FilamentBrand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(FilamentBrand::class, 'filament_brand_id');
    }

    /** Such as "Cardboard (140 g)". */
    public function label(): string
    {
        return "{$this->name} ({$this->formattedWeight()})";
    }

    public function formattedWeight(): string
    {
        return Unit::Grams->format($this->weight);
    }
}
