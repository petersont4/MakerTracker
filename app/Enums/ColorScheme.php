<?php

namespace App\Enums;

use Filament\Support\Colors\Color;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * The colors to choose from on the Site settings page.
 *
 * To add one, add a case here with its shades. White text is shown on shades 600
 * and 700, so those must be dark enough to read it. ColorSchemeTest checks that.
 */
enum ColorScheme: string
{
    case Blue = 'blue';
    case Green = 'green';
    case Red = 'red';
    case Purple = 'purple';
    case Gray = 'gray';

    public function label(): string
    {
        return match ($this) {
            self::Blue => 'Blue',
            self::Green => 'Green',
            self::Red => 'Red',
            self::Purple => 'Purple',
            self::Gray => 'Gray',
        };
    }

    /**
     * The shades of the main color, from 50 (lightest) to 950 (darkest).
     *
     * @return array<int, string>
     */
    public function shades(): array
    {
        return match ($this) {
            // Green is lighter than the other colors, so its middle shades each move one darker.
            self::Green => array_replace(Color::Emerald, [
                500 => Color::Emerald[600],
                600 => Color::Emerald[700],
                700 => Color::Emerald[800],
            ]),
            self::Blue => Color::Blue,
            self::Red => Color::Red,
            self::Purple => Color::Violet,
            self::Gray => Color::Slate,
        };
    }

    /**
     * Every choice by name, with a sample of its color.
     *
     * @return array<string, Htmlable>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $scheme) {
            $options[$scheme->value] = new HtmlString(
                '<span style="display: inline-block; width: 1.25rem; height: 1.25rem; margin-inline-end: .5rem; vertical-align: middle; border-radius: 9999px; background: '
                .$scheme->shades()[600].'"></span>'.e($scheme->label()),
            );
        }

        return $options;
    }
}
