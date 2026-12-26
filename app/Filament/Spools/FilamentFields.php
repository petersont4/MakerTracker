<?php

namespace App\Filament\Spools;

use App\Filament\Resources\FilamentBrands\FilamentBrandResource;
use App\Filament\Resources\FilamentMaterials\FilamentMaterialResource;
use App\Models\Supply;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;

/** What makes a supply filament: its brand, material and color. Together they are its name. */
class FilamentFields
{
    /** @return array<Field> For a form about a supply. */
    public static function make(): array
    {
        return [
            Select::make('filament_brand_id')
                ->label('Brand')
                ->relationship('filamentBrand', 'name')
                ->searchable()
                ->preload()
                ->required()
                ->createOptionForm(FilamentBrandResource::fields())
                ->createOptionModalHeading('New brand')
                ->createOptionAction(fn (Action $action) => $action->label('New brand')),
            Select::make('filament_material_id')
                ->label('Material')
                ->relationship('filamentMaterial', 'name')
                ->searchable()
                ->preload()
                ->required()
                ->createOptionForm([FilamentMaterialResource::nameField()])
                ->createOptionModalHeading('New material')
                ->createOptionAction(fn (Action $action) => $action->label('New material')),
            TextInput::make('color_name')
                ->label('Color')
                ->required()
                ->trim()
                ->maxLength(100)
                ->rule(fn (Get $get, ?Supply $record) => function (string $attribute, mixed $value, Closure $fail) use ($get, $record) {
                    $name = Supply::filamentName((int) $get('filament_brand_id'), (int) $get('filament_material_id'), $value);

                    $exists = Supply::query()
                        ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                        ->when($record, fn (Builder $query) => $query->whereKeyNot($record->id))
                        ->exists();

                    if ($exists) {
                        $fail("There is already a supply called {$name}. Choose that one instead.");
                    }
                }),
            ColorPicker::make('color_hex')
                ->label('Color on screen')
                ->hexColor()
                ->belowContent(fn (ColorPicker $component) => Html::make(view('filament.color-swatches', [
                    'colors' => ['#262626', '#ffffff', '#9ca3af', '#dc2626', '#f97316', '#facc15', '#16a34a', '#2563eb', '#7c3aed', '#ec4899', '#92400e'],
                    'statePath' => $component->getStatePath(),
                ]))),
        ];
    }
}
