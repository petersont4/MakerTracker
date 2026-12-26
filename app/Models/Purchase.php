<?php

namespace App\Models;

use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time that a tool or a supply was bought. The cost is for the whole quantity.
 * The store, date and cost are null when they aren't known.
 */
#[Fillable(['quantity', 'cost', 'store', 'purchased_on'])]
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'cost' => 'decimal:2',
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
        return $this->cost === null ? null : (float) $this->cost / $this->quantity;
    }
}
