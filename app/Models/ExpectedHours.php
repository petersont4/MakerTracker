<?php

namespace App\Models;

use Database\Factories\ExpectedHoursFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How long a project will take in total: of a printer, or labor when there is no printer. The time that was
 * logged already is part of it. It is only for the estimate, so it doesn't count once the project is complete.
 */
#[Fillable(['project_id', 'tool_id', 'minutes'])]
class ExpectedHours extends Model
{
    /** @use HasFactory<ExpectedHoursFactory> */
    use HasFactory;

    protected $table = 'expected_hours';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Tool, $this> */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(Tool::class, 'tool_id');
    }

    public function logged(): int
    {
        return (int) $this->project->timeEntries->where('tool_id', $this->tool_id)->sum('minutes');
    }

    /** What is left of it. Nothing when it took longer than expected. */
    public function minutesLeft(): int
    {
        return max(0, $this->minutes - $this->logged());
    }
}
