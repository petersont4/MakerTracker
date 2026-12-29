<?php

namespace App\Mcp\Lookups;

use App\Enums\StockChangeType;
use App\Enums\Unit;
use App\Models\EmptySpool;
use App\Models\FilamentBrand;
use App\Models\FilamentMaterial;
use App\Models\Order;
use App\Models\PackageType;
use App\Models\ProjectStatus;
use App\Models\Purchase;
use App\Models\SiteSetting;
use App\Models\StockChange;
use App\Models\SupplyCategory;

class ListChoices extends Lookup
{
    protected string $description = 'Lists what can be chosen for other fields: categories, package types, filament brands with their empty spools, materials, project statuses, stores, and reasons for Shrink.';

    protected function run(array $data): array
    {
        return [
            'categories' => SupplyCategory::query()->orderBy('name')->pluck('name')->all(),
            'units' => array_column(Unit::cases(), 'value'),
            'package_types' => PackageType::query()->orderBy('name')->pluck('name')->all(),
            'filament_brands' => FilamentBrand::query()->with('emptySpools')->orderBy('name')->get()->map(fn (FilamentBrand $brand) => [
                'name' => $brand->name,
                'empty_spools' => $brand->emptySpools->map(fn (EmptySpool $spool) => ['id' => $spool->id, 'name' => $spool->label()])->all(),
            ])->all(),
            'filament_materials' => FilamentMaterial::query()->orderBy('name')->pluck('name')->all(),
            'project_statuses' => ProjectStatus::query()->orderBy('position')->pluck('name')->all(),
            'stores' => Purchase::query()->whereNotNull('store')->distinct()->pluck('store')
                ->merge(Order::query()->distinct()->pluck('store'))->unique()->sort()->values()->all(),
            'shrink_reasons' => StockChange::query()->where('type', StockChangeType::Shrink)->whereNotNull('reason')->distinct()->orderBy('reason')->pluck('reason')->all(),
            'new_projects_start_with' => SiteSetting::current()->only(['labor_rate', 'markup']),
        ];
    }
}
