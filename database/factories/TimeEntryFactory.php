<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\Tool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Labor, unless it is for a printer.
 *
 * @extends Factory<TimeEntry>
 */
class TimeEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'minutes' => fake()->numberBetween(10, 600),
            'worked_on' => today(),
        ];
    }

    public function forPrinter(Tool $printer): static
    {
        return $this->state(['tool_id' => $printer->id, 'hourly_rate' => $printer->hourly_rate]);
    }
}
