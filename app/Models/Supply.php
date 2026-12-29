<?php

namespace App\Models;

use App\Enums\Unit;
use App\Models\Concerns\HasImageAndFiles;
use App\Models\Concerns\HasLocations;
use App\Models\Concerns\HasPurchases;
use App\Models\Concerns\HasSetAside;
use App\Models\Concerns\HasSpools;
use App\Models\Concerns\HasStock;
use Database\Factories\SupplyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that gets used up, such as screws or wire. It is low when there is less than its minimum stock, if it has one.
 *
 * Filament is a supply with a brand, a material and a color. Those are its name, and it always comes in spools of grams.
 */
#[Fillable(['name', 'supply_category_id', 'unit', 'package_type_id', 'filament_brand_id', 'filament_material_id', 'color_name', 'color_hex', 'usual_location_id', 'minimum_stock', 'image', 'purchase_url', 'notes'])]
class Supply extends Model
{
    /** @use HasFactory<SupplyFactory> */
    use HasFactory, HasImageAndFiles, HasLocations, HasPurchases, HasSetAside, HasSpools, HasStock;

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

    protected static function booted(): void
    {
        static::saving(function (self $supply) {
            if ($supply->isFilament()) {
                $supply->name = self::filamentName($supply->filament_brand_id, $supply->filament_material_id, $supply->color_name);
                $supply->unit = Unit::Grams;
            }
        });

        static::saved(function (self $supply) {
            if ($supply->hasSpools() && ($supply->wasRecentlyCreated || $supply->wasChanged(['usual_location_id', 'unit']))) {
                $supply->syncSpoolLocations();
            }
        });
    }

    /** @return BelongsTo<SupplyCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SupplyCategory::class, 'supply_category_id');
    }

    /**
     * Where new spools, rolls and bottles go. Each one can be moved from there. What is counted in pieces doesn't have
     * this, because its stock is divided over its locations.
     *
     * @return BelongsTo<Location, $this>
     */
    public function usualLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function usualLocationId(): ?int
    {
        return ($this->hasSpools() ? $this->usual_location_id : null) ?? $this->onlyLocationId();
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
        return $this->isFilament() ? 'spool' : $this->packageType?->name;
    }
}
