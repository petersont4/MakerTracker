<?php

namespace App\Models;

use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time that a tool or a supply was bought: how many packages, how much is in each
 * one and what each one cost. Something bought loose, such as a tool, has a package size of 1.
 * The cost, store, order number and date are null when they aren't known.
 *
 * The database fills in quantity (everything in all packages) and total_cost.
 */
#[Fillable(['packages', 'package_size', 'package_cost', 'store', 'order_number', 'purchased_on'])]
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'package_size' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'packages' => 'float',
            'package_size' => 'float',
            'package_cost' => 'float',
            'quantity' => 'float',
            'total_cost' => 'decimal:2',
            'purchased_on' => 'date',
        ];
    }

    /** @return BelongsTo<Tool, $this> */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    /** @return BelongsTo<Supply, $this> */
    public function supply(): BelongsTo
    {
        return $this->belongsTo(Supply::class);
    }

    /** What one piece, foot, gram and so on cost, not rounded. Null when the cost isn't known. */
    public function unitCost(): ?float
    {
        return $this->package_cost === null ? null : $this->package_cost / $this->package_size;
    }
}
