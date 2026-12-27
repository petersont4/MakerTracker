<?php

namespace App\Models;

use App\Models\Concerns\NamesFilament;
use Database\Factories\FilamentMaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** What filament is made of, such as PLA. */
#[Fillable(['name'])]
class FilamentMaterial extends Model
{
    /** @use HasFactory<FilamentMaterialFactory> */
    use HasFactory, NamesFilament;
}
