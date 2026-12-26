<?php

namespace App\Models;

use App\Enums\Unit;
use App\Models\Concerns\HasLocations;
use App\Models\Concerns\HasPurchases;
use Database\Factories\ToolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Something that is used and kept, such as a soldering iron. */
#[Fillable(['name', 'notes'])]
class Tool extends Model
{
    /** @use HasFactory<ToolFactory> */
    use HasFactory, HasLocations, HasPurchases;

    public function purchaseUnit(): Unit
    {
        return Unit::Pieces;
    }
}
