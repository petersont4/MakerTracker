<?php

namespace App\Models;

use App\Enums\Unit;
use App\Models\Concerns\HasLocation;
use App\Models\Concerns\HasPurchases;
use Database\Factories\ToolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Something that is used and kept, such as a soldering iron. */
#[Fillable(['name', 'location_id', 'notes'])]
class Tool extends Model
{
    /** @use HasFactory<ToolFactory> */
    use HasFactory, HasLocation, HasPurchases;

    public function purchaseUnit(): Unit
    {
        return Unit::Pieces;
    }
}
