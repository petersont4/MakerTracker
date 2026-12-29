<?php

namespace App\Support;

/** One line of what a customer pays for a project. The markup is part of the amount, and isn't shown anywhere. */
readonly class PriceLine
{
    /** @param  bool  $isUnknown  Whether a cost or rate isn't known, so that part of it counts as nothing. */
    public function __construct(
        public string $description,
        public ?string $quantity,
        public float $amount,
        public bool $isUnknown = false,
    ) {}
}
