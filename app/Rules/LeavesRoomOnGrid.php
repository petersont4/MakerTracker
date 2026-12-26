<?php

namespace App\Rules;

use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A board or drawer can't get fewer columns or rows than what is already on its grid needs. */
class LeavesRoomOnGrid implements ValidationRule
{
    /** Laravel skips other rules when the field is empty, but that is how compartments are removed. */
    public bool $implicit = true;

    /**
     * @param  'column'|'row'  $start
     * @param  'width'|'height'  $size
     */
    public function __construct(private ?Location $location, private string $start, private string $size) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $end = fn (Location $child) => $child->{$this->start} + $child->{$this->size} - 1;

        $last = $this->location?->children->sortBy($end)->last();

        if ($last !== null && (int) $value < $end($last)) {
            $fail("\"{$last->label()}\" reaches {$this->start} {$end($last)}. Move or delete it first.");
        }
    }
}
