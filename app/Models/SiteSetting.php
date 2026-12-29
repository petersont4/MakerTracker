<?php

namespace App\Models;

use App\Enums\ColorScheme;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Choices that apply to the whole site. There is one row, or none until someone
 * changes the starting values below.
 */
#[Fillable(['color_scheme', 'labor_rate'])]
class SiteSetting extends Model
{
    protected $attributes = [
        'color_scheme' => ColorScheme::Blue->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'color_scheme' => ColorScheme::class,
            'labor_rate' => 'float',
        ];
    }

    public static function current(): self
    {
        return self::query()->first() ?? new self;
    }
}
