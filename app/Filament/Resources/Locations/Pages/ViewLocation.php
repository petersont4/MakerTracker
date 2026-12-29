<?php

namespace App\Filament\Resources\Locations\Pages;

use App\Enums\LocationType;
use App\Filament\Resources\Locations\LocationResource;
use App\Filament\Resources\Locations\Schemas\LocationForm;
use App\Models\Location;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * One place: where it is, what is inside it, and the buttons to change it.
 *
 * @method Location getRecord()
 */
class ViewLocation extends ViewRecord
{
    protected static string $resource = LocationResource::class;

    protected string $view = 'filament.pages.view-location';

    /** The page shows the place in its own way, and not as a form. */
    protected function fillForm(): void {}

    public function getTitle(): string
    {
        return $this->getRecord()->label();
    }

    public function getSubheading(): string
    {
        $location = $this->getRecord();
        $facts = [$location->type->getLabel()];

        if ($location->name !== null) {
            $facts[] = $location->position();
        }

        if ($location->type->isOnGrid() && ! $location->isPlaced()) {
            $facts[] = 'No position';
        } elseif ($location->type->isOnGrid() && $location->type !== LocationType::Compartment) {
            $facts[] = "{$location->width} wide, {$location->height} high";
        }

        if ($location->type === LocationType::Board && $location->hasGrid()) {
            $facts[] = "{$location->grid_columns} columns, {$location->grid_rows} rows";
        }

        return implode(' · ', array_filter($facts));
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        $breadcrumbs = [LocationResource::getUrl() => LocationResource::getBreadcrumb()];

        foreach ($this->getRecord()->ancestors()->reverse()->push($this->getRecord()) as $location) {
            $breadcrumbs[LocationResource::getUrl('view', ['record' => $location])] = $location->label();
        }

        return $breadcrumbs;
    }

    protected function getHeaderActions(): array
    {
        // Worked out now, because the record is gone once it has been deleted.
        $parentId = $this->getRecord()->parent_id;
        $afterDeleting = $parentId === null
            ? LocationResource::getUrl()
            : LocationResource::getUrl('view', ['record' => $parentId]);

        return [
            $this->addAction(),
            EditAction::make()
                ->after(fn () => $this->getRecord()->unsetRelations()),
            DeleteAction::make()
                ->modalDescription(fn () => $this->deletingWarning())
                ->successRedirectUrl($afterDeleting),
        ];
    }

    private function deletingWarning(): string
    {
        $places = $this->getRecord()->countInside();
        $items = $this->getRecord()->countItems();

        return implode(' ', array_filter([
            $places === 0 ? null : ($places === 1 ? 'The location inside it is deleted too.' : "The {$places} locations inside it are deleted too."),
            $items === 0 ? null : ($items === 1 ? '1 tool or supply is stored there. It isn\'t deleted.' : "{$items} tools and supplies are stored there. They aren't deleted."),
            $this->getRecord()->hasStock() ? 'The stock there is kept, without a location.' : null,
            'You can\'t undo this.',
        ]));
    }

    /** Adds something inside this place. Clicking an empty space on the map opens it too, with the row and column. */
    private function addAction(): CreateAction
    {
        return CreateAction::make()
            ->label(fn () => $this->addLabel())
            ->modalHeading(fn () => $this->addLabel())
            ->visible(fn () => $this->canAdd())
            ->fillForm(fn (array $arguments) => LocationForm::startingValues($this->getRecord(), $arguments))
            // Whatever the browser sends, it goes inside the place this page is about.
            ->mutateDataUsing(fn (array $data) => ['parent_id' => $this->getRecord()->id] + $data)
            ->preserveFormDataWhenCreatingAnother(fn (array $data) => LocationForm::valuesForAnother($this->getRecord(), $data))
            ->forceRenderAfterCreateAnother()
            ->after(fn () => $this->getRecord()->unsetRelations());
    }

    public function canAdd(): bool
    {
        $location = $this->getRecord();

        return LocationType::inside($location->type) !== []
            && ($location->hasGrid() || ! $location->type->canHaveGrid());
    }

    private function addLabel(): string
    {
        $types = LocationType::inside($this->getRecord()->type);

        return count($types) === 1 ? 'Add '.lcfirst($types[0]->getLabel()) : 'Add drawer or hook';
    }
}
