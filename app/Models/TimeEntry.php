<?php

namespace App\Models;

use App\Exceptions\ProjectIsComplete;
use Database\Factories\TimeEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Time that went into a project: hours of a printer, or labor when there is no printer. */
#[Fillable(['project_id', 'tool_id', 'minutes', 'hourly_rate', 'worked_on', 'note'])]
class TimeEntry extends Model
{
    /** @use HasFactory<TimeEntryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
            'hourly_rate' => 'float',
            'worked_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(fn (self $entry) => $entry->refuseWhenComplete());
        static::deleting(fn (self $entry) => $entry->refuseWhenComplete());

        // A printer is one of the tools that were used for the project.
        static::saved(fn (self $entry) => $entry->tool_id === null
            ? null
            : $entry->project->tools()->syncWithoutDetaching([$entry->tool_id]));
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

    /** What an hour costs, or null when that isn't known. */
    public function rate(): ?float
    {
        return $this->tool_id === null
            ? $this->project->laborRate()
            : $this->hourly_rate ?? $this->printer->hourly_rate;
    }

    public function cost(): ?float
    {
        $rate = $this->rate();

        return $rate === null ? null : round($this->minutes / 60 * $rate, 2);
    }

    /** Such as "7 h 35 min", "2 h" or "45 min". */
    public static function format(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => "{$rest} min",
            $rest === 0 => number_format($hours).' h',
            default => number_format($hours)." h {$rest} min",
        };
    }

    private function refuseWhenComplete(): void
    {
        if ($this->project->isComplete()) {
            throw new ProjectIsComplete($this->project);
        }
    }
}
