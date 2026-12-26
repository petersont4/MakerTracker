<?php

namespace App\Models;

use App\Enums\Unit;
use App\Models\Concerns\HasPurchases;
use Database\Factories\SupplyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Something that gets used up, such as screws or wire. */
#[Fillable(['name', 'supply_category_id', 'unit', 'package', 'notes'])]
class Supply extends Model
{
    /** @use HasFactory<SupplyFactory> */
    use HasFactory, HasPurchases;

    /** @var array<string, mixed> */
    protected $attributes = [
        'unit' => Unit::Pieces->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit' => Unit::class,
        ];
    }

    /** @return BelongsTo<SupplyCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SupplyCategory::class, 'supply_category_id');
    }

    public function purchaseUnit(): Unit
    {
        return $this->unit;
    }

    public function purchasePackage(): ?string
    {
        return $this->package;
    }

    /** Stored in lowercase, because it is used in the middle of sentences: "cost per spool". */
    protected function package(): Attribute
    {
        return Attribute::set(fn (?string $value) => filled($value) ? Str::lower(trim($value)) : null);
    }
}
