<?php

namespace App\Models;

use App\Enums\ColorScheme;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Choices that apply to the whole site. There is one row, or none until someone
 * changes the starting values below.
 */
#[Fillable(['color_scheme', 'labor_rate', 'markup', 'business_name', 'business_address', 'business_email', 'business_phone', 'logo'])]
class SiteSetting extends Model
{
    /** The logo is on this disk, which only people who are logged in get links to. */
    public const LOGO_DISK = 'local';

    public const LOGO_FOLDER = 'logo';

    protected $attributes = [
        'color_scheme' => ColorScheme::Blue->value,
        'next_invoice_number' => 1001,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'color_scheme' => ColorScheme::class,
            'labor_rate' => 'float',
            'markup' => 'float',
            'next_invoice_number' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (self $settings) {
            if ($settings->wasChanged('logo') && $settings->getOriginal('logo') !== null) {
                Storage::disk(self::LOGO_DISK)->delete($settings->getOriginal('logo'));
            }
        });
    }

    public static function current(): self
    {
        return self::query()->first() ?? new self;
    }
}
