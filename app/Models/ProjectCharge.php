<?php

namespace App\Models;

use Database\Factories\ProjectChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something else that a customer pays for, such as shipping. A discount has an amount below 0. */
#[Fillable(['project_id', 'description', 'amount'])]
class ProjectCharge extends Model
{
    /** @use HasFactory<ProjectChargeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'float',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
