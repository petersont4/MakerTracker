<?php

namespace App\Imports;

use App\Enums\ImportStatus;
use App\Enums\Unit;
use App\Models\Supply;
use App\Models\Tool;

/** What will be done with one row of a file. */
class Line
{
    public ?string $problem = null;

    /** Null when it is a new item. */
    public Tool|Supply|null $item = null;

    /** What the item is called, or will be called. */
    public string $name = '';

    public bool $isTool = false;

    public Unit $unit = Unit::Pieces;

    /** The category it has, or will get. */
    public ?string $category = null;

    public float $quantity = 0;

    // Only for an inventory

    public ?string $location = null;

    /** Null when it has no location, or a new one. */
    public ?int $locationId = null;

    public bool $isNewLocation = false;

    /** How much there is in the location, before and after this row. */
    public float $before = 0;

    public float $after = 0;

    // Only for receipts. The quantity is how many packages there are, and the cost is for one package.

    public ?string $order = null;

    /** What a new supply comes in. */
    public ?string $packageType = null;

    public float $size = 1;

    public ?float $cost = null;

    public function __construct(public readonly bool $isSkipped) {}

    public function status(): ImportStatus
    {
        return match (true) {
            $this->isSkipped => ImportStatus::Skipped,
            $this->problem !== null => ImportStatus::Problem,
            $this->item === null => ImportStatus::New,
            default => ImportStatus::Existing,
        };
    }
}
