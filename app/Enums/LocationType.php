<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The kinds of places things are kept in, and which kind goes inside which.
 *
 * The places themselves are in the database. See App\Models\Location.
 */
enum LocationType: string implements HasLabel
{
    case Board = 'board';
    case Drawer = 'drawer';
    case Hook = 'hook';
    case Compartment = 'compartment';
    case Shelving = 'shelving';
    case Shelf = 'shelf';
    case Bin = 'bin';
    case FilamentRow = 'filament_row';
    case FilamentSection = 'filament_section';

    public function getLabel(): string
    {
        return match ($this) {
            self::Board => 'Wall board',
            self::Drawer => 'Drawer',
            self::Hook => 'Hook or holder',
            self::Compartment => 'Compartment',
            self::Shelving => 'Shelving',
            self::Shelf => 'Shelf',
            self::Bin => 'Bin',
            self::FilamentRow => 'Filament row',
            self::FilamentSection => 'Section',
        };
    }

    /** What it goes inside of, or null when it stands on its own. */
    public function parent(): ?self
    {
        return match ($this) {
            self::Board, self::Shelving, self::FilamentRow => null,
            self::Drawer, self::Hook => self::Board,
            self::Compartment => self::Drawer,
            self::Shelf => self::Shelving,
            self::Bin => self::Shelf,
            self::FilamentSection => self::FilamentRow,
        };
    }

    /**
     * What can go inside it, or what can stand on its own when no type is given.
     *
     * @return list<self>
     */
    public static function inside(?self $parent): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->parent() === $parent));
    }

    /** Whether it has a row and a column on the grid of what it is inside of. */
    public function isOnGrid(): bool
    {
        return in_array($this, [self::Drawer, self::Hook, self::Compartment], true);
    }

    /** Whether it can have a grid of its own. A drawer only has one when it is divided into compartments. */
    public function canHaveGrid(): bool
    {
        return in_array($this, [self::Board, self::Drawer], true);
    }

    public function hasColor(): bool
    {
        return in_array($this, [self::Board, self::Drawer, self::Hook], true);
    }

    /** Whether these are usually numbered, such as "Shelf 2", so the next number can be filled in. */
    public function isNumbered(): bool
    {
        return in_array($this, [self::Shelving, self::Shelf, self::FilamentRow, self::FilamentSection], true);
    }
}
