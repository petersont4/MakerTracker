<?php

namespace App\Models;

use App\Enums\Unit;
use App\Models\Concerns\HasLocations;
use App\Models\Concerns\HasPurchases;
use App\Models\Concerns\HasStock;
use Database\Factories\SupplyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something that gets used up, such as screws or wire. It is low when there is less than its minimum stock, if it has one. */
#[Fillable(['name', 'supply_category_id', 'unit', 'package_type_id', 'minimum_stock', 'notes'])]
class Supply extends Model
{
    /** @use HasFactory<SupplyFactory> */
    use HasFactory, HasLocations, HasPurchases, HasStock;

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
            'minimum_stock' => 'float',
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

    /** @return BelongsTo<PackageType, $this> */
    public function packageType(): BelongsTo
    {
        return $this->belongsTo(PackageType::class);
    }

    public function purchasePackage(): ?string
    {
        return $this->packageType?->name;
    }
}
