<?php

namespace App\Models;

use App\Enums\LocationType;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A place where something is kept. Places are inside each other, such as
 * board > drawer > compartment. LocationType says which goes inside which.
 *
 * Rows and columns are counted from 1 at the top left.
 */
#[Fillable(['parent_id', 'type', 'name', 'color', 'photo', 'row', 'column', 'width', 'height', 'grid_columns', 'grid_rows'])]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    /** Photos are on this disk, which only people who are logged in get links to. */
    public const PHOTO_DISK = 'local';

    public const PHOTO_FOLDER = 'location-photos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LocationType::class,
            'row' => 'integer',
            'column' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'grid_columns' => 'integer',
            'grid_rows' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // One at a time instead of all at once, so the photos of everything inside are deleted too.
        static::deleting(fn (self $location) => $location->children()->get()->each->delete());

        static::deleted(fn (self $location) => $location->deletePhoto($location->photo));

        static::updated(function (self $location) {
            if ($location->wasChanged('photo')) {
                $location->deletePhoto($location->getOriginal('photo'));
            }
        });
    }

    private function deletePhoto(?string $photo): void
    {
        if ($photo !== null) {
            Storage::disk(self::PHOTO_DISK)->delete($photo);
        }
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return BelongsToMany<Tool, $this> */
    public function tools(): BelongsToMany
    {
        return $this->belongsToMany(Tool::class);
    }

    /** @return BelongsToMany<Supply, $this> */
    public function supplies(): BelongsToMany
    {
        return $this->belongsToMany(Supply::class);
    }

    /**
     * What is inside it, in the order it is seen: by position on a grid, and otherwise by name.
     *
     * @return Collection<int, self>
     */
    public function sortedChildren(): Collection
    {
        // "Natural" puts Shelf 2 before Shelf 10.
        return $this->children
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->sortBy(fn (self $child) => [$child->row, $child->column])
            ->values();
    }

    /** What to call it: its own label, or its position when it has none. */
    public function label(): string
    {
        return $this->name ?? $this->position() ?? $this->type->getLabel();
    }

    /** The label with everything it is inside of, such as "Shelving 1 > Shelf 2 > Cables". */
    public function fullName(): string
    {
        return $this->ancestors()->reverse()->push($this)->map->label()->implode(' > ');
    }

    /** Such as "Row 1, Column 4", or null when it isn't on a grid, or nobody filled that in yet. */
    public function position(): ?string
    {
        return $this->isPlaced() ? "Row {$this->row}, Column {$this->column}" : null;
    }

    /** Whether it has a place on a grid. An imported drawer or compartment doesn't, until its row and column are filled in. */
    public function isPlaced(): bool
    {
        return $this->type->isOnGrid() && $this->row !== null && $this->column !== null;
    }

    /**
     * What is inside it without a place on its grid.
     *
     * @return Collection<int, self>
     */
    public function childrenWithoutPosition(): Collection
    {
        return $this->sortedChildren()->filter(fn (self $child) => $child->type->isOnGrid() && ! $child->isPlaced())->values();
    }

    /**
     * Everything it is inside of, starting with the closest.
     *
     * @return Collection<int, self>
     */
    public function ancestors(): Collection
    {
        $ancestors = new Collection;

        for ($location = $this->parent; $location !== null; $location = $location->parent) {
            $ancestors->push($location);
        }

        return $ancestors;
    }

    /** The full name with the position, to tell drawers with the same label apart. */
    public function fullNameWithPosition(): string
    {
        return $this->fullName().($this->name !== null && $this->isPlaced() ? " ({$this->position()})" : '');
    }

    /** How many tools and supplies are stored in it, and in everything inside it. */
    public function countItems(): int
    {
        $ids = $this->idsWithInside();
        $isHere = fn (Builder $query) => $query->whereKey($ids);

        return Tool::query()->whereHas('locations', $isHere)->count()
            + Supply::query()->whereHas('locations', $isHere)->count();
    }

    /** Whether any supply has stock in it, or in anything inside it. */
    public function hasStock(): bool
    {
        return StockChange::query()->whereIn('location_id', $this->idsWithInside())->sum('quantity') > 0;
    }

    /**
     * Its own id, and the ids of everything inside it.
     *
     * @return list<int>
     */
    private function idsWithInside(): array
    {
        return [$this->id, ...$this->children->flatMap(fn (self $child) => $child->idsWithInside())];
    }

    /** How many places are inside it, on every level. */
    public function countInside(): int
    {
        return $this->children->sum(fn (self $child) => 1 + $child->countInside());
    }

    public function hasGrid(): bool
    {
        return $this->grid_columns !== null && $this->grid_rows !== null;
    }

    /** A link to the photo that stops working after a while. */
    public function photoUrl(): ?string
    {
        // The same link for up to an hour, so the browser doesn't download the photo each time.
        return $this->photo === null
            ? null
            : Storage::disk(self::PHOTO_DISK)->temporaryUrl($this->photo, now()->addHour()->endOfHour());
    }

    /** Black or white, whichever is easier to read on its color. */
    public function textColor(): string
    {
        [$red, $green, $blue] = sscanf($this->color ?? '#ffffff', '#%02x%02x%02x');

        return $red * 0.299 + $green * 0.587 + $blue * 0.114 > 140 ? '#000000' : '#ffffff';
    }

    /** Whether a rectangle of grid spaces covers any of the spaces this one is on. */
    public function covers(int $row, int $column, int $width, int $height): bool
    {
        return $this->isPlaced()
            && $row < $this->row + $this->height
            && $this->row < $row + $height
            && $column < $this->column + $this->width
            && $this->column < $column + $width;
    }

    /**
     * The first place on its grid with enough empty spaces, reading like a page from the given position.
     *
     * @return array{row: int, column: int}|null
     */
    public function emptySpot(int $width, int $height, int $fromRow = 1, int $fromColumn = 1): ?array
    {
        for ($row = $fromRow; $row + $height - 1 <= $this->grid_rows; $row++) {
            for ($column = $row === $fromRow ? $fromColumn : 1; $column + $width - 1 <= $this->grid_columns; $column++) {
                if (! $this->children->contains(fn (self $child) => $child->covers($row, $column, $width, $height))) {
                    return compact('row', 'column');
                }
            }
        }

        return null;
    }

    /** The name that follows another one: "Shelf 3" after "Shelf 2". Null when it doesn't end in a number. */
    public static function nameAfter(string $name): ?string
    {
        return preg_match('/^(.*?)(\d{1,9})$/', $name, $parts) ? $parts[1].($parts[2] + 1) : null;
    }
}
