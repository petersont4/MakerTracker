<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** What happens with a row of a file when it is imported. */
enum ImportStatus: string implements HasColor, HasLabel
{
    case New = 'new';
    case Existing = 'existing';
    case Skipped = 'skipped';
    case Problem = 'problem';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'New item',
            self::Existing => 'Existing item',
            self::Skipped => 'Skipped',
            self::Problem => 'Can\'t import',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'success',
            self::Existing => 'info',
            self::Skipped => 'gray',
            self::Problem => 'danger',
        };
    }

    public function isImported(): bool
    {
        return $this === self::New || $this === self::Existing;
    }
}
