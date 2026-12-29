<?php

namespace App\Filament\Resources\Projects;

use App\Filament\Items\ItemImageColumn;
use App\Filament\Resources\Spools\SpoolResource;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Filament\Spools\SpoolActions;
use App\Filament\Stock\CostSelect;
use App\Filament\Stock\StockActions;
use App\Filament\Stock\UseAnyway;
use App\Models\Project;
use App\Models\Spool;
use App\Models\StockChange;
use App\Models\Supply;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * What was used for a project, and what that cost. Adding something takes it out of stock right away.
 *
 * @method Project getOwnerRecord()
 */
class SuppliesRelationManager extends RelationManager
{
    /** Why nothing can be changed. */
    public const COMPLETE = 'Complete. Change the status to edit this.';

    protected static string $relationship = 'uses';

    protected static ?string $title = 'Supplies';

    public function table(Table $table): Table
    {
        $isComplete = $this->getOwnerRecord()->isComplete();

        return $table
            ->modelLabel('supply')
            ->modifyQueryUsing(fn ($query) => $query->with([
                'supply.packageType',
                'location.parent.parent',
                'batchChanges.purchase.supply.purchases',
                'batchChanges.costPurchase.supply.purchases',
            ]))
            ->description($isComplete ? self::COMPLETE : null)
            ->defaultSort(fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->columns([
                ItemImageColumn::make(fn (StockChange $record) => $record->supply->imageUrl()),
                TextColumn::make('supply.name')
                    ->label('Supply')
                    ->description(fn (StockChange $record) => $record->reason)
                    ->url(fn (StockChange $record) => $record->spool_id === null
                        ? SupplyResource::getUrl('edit', ['record' => $record->supply_id])
                        : SpoolResource::getUrl('view', ['record' => $record->spool_id]))
                    ->wrap()
                    ->searchable(),
                TextColumn::make('quantity')
                    ->state(fn (StockChange $record) => $record->supply->unit->format($record->batchQuantity())),
                TextColumn::make('cost')
                    ->state(fn (StockChange $record) => match (true) {
                        $record->batchCost() === null => 'Unknown',
                        // A single resistor can cost less than a cent.
                        $record->batchCost() < 0.01 => Money::perUnit($record->batchCost()),
                        default => Number::currency($record->batchCost()),
                    })
                    ->color(fn (StockChange $record) => $record->batchCost() === null ? 'danger' : null)
                    ->description(fn (StockChange $record) => $this->unitCost($record)),
                TextColumn::make('location')
                    ->state(fn (StockChange $record) => $record->location?->fullNameWithPosition())
                    ->description(fn (StockChange $record) => $record->spool_id === null ? null : Str::ucfirst($record->supply->container())." #{$record->spool_id}")
                    ->placeholder('No location')
                    ->wrap(),
                TextColumn::make('created_at')
                    ->label('Date')
                    ->date()
                    ->sortable(),
            ])
            ->headerActions([
                $this->addAction()->hidden($isComplete),
            ])
            ->recordActions([
                $this->editAction()->hidden($isComplete),
                $this->removeAction()->hidden($isComplete),
            ])
            ->emptyStateHeading('No supplies yet')
            ->emptyStateDescription(null);
    }

    private function addAction(): Action
    {
        return Action::make('addSupply')
            ->label('Add supply')
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large)
            ->schema([
                Select::make('supply_id')
                    ->label('Supply')
                    ->options(fn () => Supply::query()->with('stockPerLocation')->orderBy('name')->get()
                        ->mapWithKeys(fn (Supply $supply) => [$supply->id => "{$supply->name}: {$supply->unit->format($supply->totalStock())}"]))
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (?int $state, Set $set) {
                        $supply = Supply::query()->find($state);
                        $set('location', $supply === null || $supply->hasSpools() ? null : $this->likelyLocation($supply));
                        $set('spool_id', $supply?->hasSpools() ? $this->likelySpool($supply) : null);
                        $set('cost_purchase_id', null);
                    }),
                $this->quantity(fn (Get $get) => $this->chosen($get))
                    ->visible(fn (Get $get) => $this->chosen($get) !== null),
                Select::make('location')
                    ->options(fn (Get $get) => StockActions::locationOptions($this->chosen($get)))
                    ->selectablePlaceholder(false)
                    ->required()
                    ->visible(fn (Get $get) => $this->chosen($get)?->hasSpools() === false),
                Select::make('spool_id')
                    ->label(fn (Get $get) => Str::ucfirst($this->chosen($get)->container()))
                    ->options(fn (Get $get) => $this->spoolOptions($this->chosen($get)))
                    ->noOptionsMessage('Nothing is left. Add a purchase on the page of the supply first.')
                    ->selectablePlaceholder(false)
                    ->required()
                    ->visible(fn (Get $get) => $this->chosen($get)?->hasSpools() === true),
                CostSelect::make(fn (Get $get) => $this->chosen($get)),
                UseAnyway::make(fn (Get $get) => $this->chosen($get), fn () => $this->getOwnerRecord()),
                $this->note(),
            ])
            ->action(function (Action $action, array $data) {
                $supply = Supply::query()->findOrFail($data['supply_id']);
                $costPurchase = $supply->purchases()->find($data['cost_purchase_id'] ?? null);
                $project = $this->getOwnerRecord();

                if ($supply->hasSpools()) {
                    $spool = $supply->spools()->findOrFail($data['spool_id']);
                    $use = fn () => $supply->useFromSpool($spool, (float) $data['quantity'], $data['reason'], $project, $costPurchase);
                } else {
                    $use = fn () => $supply->useStock((float) $data['quantity'], StockActions::locationId($data['location']), $project, $costPurchase, $data['reason']);
                }

                StockActions::attempt($action, $use, $this->correctInstead($supply, $spool ?? null));
                $this->done('Supply added', $supply);
            });
    }

    private function editAction(): Action
    {
        return Action::make('edit')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->iconButton()
            ->tooltip('Edit')
            ->modalHeading(fn (StockChange $record) => "Edit {$record->supply->name}")
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large)
            ->fillForm(fn (StockChange $record) => [
                'quantity' => $record->batchQuantity(),
                // One without a known cost isn't in the list.
                'cost_purchase_id' => $record->costPurchase?->unitCost() === null ? null : $record->cost_purchase_id,
                'reason' => $record->reason,
            ])
            ->schema([
                $this->quantity(fn (StockChange $record) => $record->supply)
                    ->helperText(function (StockChange $record) {
                        $left = $record->spool?->left() ?? $record->supply->stockAt($record->location_id);

                        return "{$record->supply->unit->format($left)} left.";
                    }),
                CostSelect::make(fn (StockChange $record) => $record->supply),
                UseAnyway::make(fn (StockChange $record) => $record->supply, fn () => $this->getOwnerRecord(), fn (StockChange $record) => $record->batchQuantity()),
                $this->note(),
            ])
            ->action(function (Action $action, StockChange $record, array $data) {
                // The cost isn't asked when there is nothing to choose.
                $costPurchaseId = array_key_exists('cost_purchase_id', $data) ? $data['cost_purchase_id'] : $record->cost_purchase_id;

                StockActions::attempt($action, fn () => $record->supply->changeUse(
                    $record,
                    (float) $data['quantity'],
                    $record->supply->purchases()->find($costPurchaseId),
                    $data['reason'],
                ), $this->correctInstead($record->supply, $record->spool));
                $this->done('Saved', $record->supply);
            });
    }

    private function removeAction(): Action
    {
        return Action::make('remove')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->iconButton()
            ->tooltip('Remove')
            ->requiresConfirmation()
            ->modalHeading(fn (StockChange $record) => "Remove {$record->supply->name}")
            ->modalDescription(fn (StockChange $record) => "Puts {$record->supply->unit->format($record->batchQuantity())} back in stock.")
            ->modalSubmitActionLabel('Remove')
            ->action(function (Action $action, StockChange $record) {
                StockActions::attempt($action, fn () => $record->supply->undoStockChange($record));
                $this->done('Supply removed', $record->supply);
            });
    }

    /** The unit depends on the supply. */
    private function quantity(Closure $supply): TextInput
    {
        return StockActions::quantity($supply)
            // A spool or roll is never used as a whole, so this can't look like a number of those.
            ->label(fn (TextInput $component) => $component->evaluate($supply)?->hasSpools() ? 'Amount' : 'Quantity')
            ->live(debounce: 400)
            ->rule('gt:0');
    }

    private function note(): TextInput
    {
        return TextInput::make('reason')
            ->label('Note')
            ->trim()
            ->maxLength(255);
    }

    private function chosen(Get $get): ?Supply
    {
        return Supply::query()->with(['packageType', 'purchases'])->find($get('supply_id'));
    }

    /** The only location that has some, or the only one there is. */
    private function likelyLocation(Supply $supply): int|string|null
    {
        $withStock = collect($supply->stockList())->where('quantity', '>', 0);

        return $withStock->count() === 1
            ? $withStock->first()['location']?->id ?? StockActions::NO_LOCATION
            : $this->onlyKey(StockActions::locationOptions($supply));
    }

    /** The one with the least left, because an open one is used before a new one. */
    private function likelySpool(Supply $supply): ?int
    {
        return $supply->spools()->withLeft()->notEmpty()->orderBy('amount_left')->orderBy('id')->first()?->id;
    }

    /** @return Collection<int, string> The ones that aren't empty, such as "#12: 640 g left, Filament Row 1 > Section 1". */
    private function spoolOptions(Supply $supply): Collection
    {
        return $supply->spools()->withLeft()->notEmpty()->with('location.parent.parent')->orderBy('id')->get()->toBase()
            ->mapWithKeys(fn (Spool $spool) => [$spool->id => collect([
                "{$spool->number()}: {$supply->unit->format($spool->left())} left",
                $spool->location?->fullName(),
            ])->filter()->implode(', ')]);
    }

    /** @param  Collection<int|string, string>  $options */
    private function onlyKey(Collection $options): int|string|null
    {
        return $options->count() === 1 ? $options->keys()->first() : null;
    }

    /** Such as "$0.02 each". What was used can also come from purchases with different costs. */
    private function unitCost(StockChange $use): ?string
    {
        $unitCosts = $use->batchChanges
            ->map(fn (StockChange $change) => $change->cost() === null ? null : Money::perUnit($change->cost() / abs($change->quantity)))
            ->unique();

        return match (true) {
            $use->batchCost() === null => null,
            $unitCosts->count() > 1 => 'Different costs',
            default => "{$unitCosts->first()} {$use->supply->unit->per()}",
        };
    }

    /** Opens the page where the stock can be corrected, next to this one so that what was filled in stays. */
    private function correctInstead(Supply $supply, ?Spool $spool): Action
    {
        return Action::make($spool === null ? 'count' : SpoolActions::correctionFor($spool))
            ->button()
            ->url($spool === null
                ? SupplyResource::getUrl('edit', ['record' => $supply])
                : SpoolResource::getUrl('view', ['record' => $spool]), shouldOpenInNewTab: true);
    }

    private function done(string $title, Supply $supply): void
    {
        Notification::make()->success()->title($title)->body($supply->describeBackOnOrderLists())->send();

        // The cost at the top of the page changes too.
        $this->dispatch(StockActions::CHANGED);
    }
}
