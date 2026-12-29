<?php

namespace App\Filament\Stock;

use App\Enums\StockChangeType;
use App\Enums\Unit;
use App\Exceptions\NotEnoughStock;
use App\Exceptions\ProjectIsComplete;
use App\Filament\Locations\LocationField;
use App\Filament\NumberField;
use App\Filament\Projects\ProjectSelect;
use App\Filament\ReusableTextSelect;
use App\Models\Project;
use App\Models\StockChange;
use App\Models\Supply;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Js;
use Livewire\Component;

/**
 * The buttons that change the stock of a supply. They work in the list of supplies, and
 * on the Stock tab of a supply, where each row is one of its locations.
 */
class StockActions
{
    /** The Livewire event that tells the rest of the page to show the new numbers. */
    public const CHANGED = 'stock-changed';

    /** The event of the Count button in the message that there isn't enough. */
    public const COUNT_INSTEAD = 'count-stock-instead';

    /** How a dropdown says "no location", because an empty choice means that nothing was chosen. */
    public const NO_LOCATION = 'none';

    public static function count(): Action
    {
        return self::make('count', 'Count', Heroicon::OutlinedCalculator)
            ->modalDescription('Enter how much is there now. Less than recorded is saved as Shrink, and more as Found.')
            ->schema(fn (Component $livewire, mixed $record) => [
                self::location($livewire, $record),
                self::quantity(self::supply($livewire, $record))->minValue(0),
                // Asked in the browser while typing, so it is there before Save is clicked.
                self::reason()
                    ->label('Reason for the Shrink')
                    ->required(fn (Get $get) => filled($get('quantity')) && filled($get('location'))
                        && (float) $get('quantity') < self::supply($livewire, $record)->stockAt(self::locationId($get('location'))))
                    ->markAsRequired()
                    ->visibleJs(self::isLessThanRecordedJs(self::supply($livewire, $record))),
            ])
            ->action(function (Action $action, Component $livewire, mixed $record, array $data) {
                $supply = self::supply($livewire, $record);
                $changes = self::attempt($action, fn () => $supply->countStock((float) $data['quantity'], self::locationId($data['location']), $data['reason'] ?? null));

                $descriptions = [
                    StockChangeType::Shrink->value => 'saved as Shrink',
                    StockChangeType::Move->value => 'moved here from the stock without a location',
                    StockChangeType::Found->value => 'added as found',
                ];

                self::done($livewire, $supply, 'Count saved', $changes === []
                    ? 'It matches the recorded stock.'
                    : collect($changes)->map(fn (float $quantity, string $type) => $supply->unit->format($quantity).' '.$descriptions[$type].'.')->implode(' '));
            });
    }

    /** The same as on the page of a project, but from the supply. */
    public static function use(): Action
    {
        return self::make('use', 'Use', Heroicon::OutlinedScissors)
            ->schema(fn (Component $livewire, mixed $record) => [
                self::location($livewire, $record),
                self::quantity(self::supply($livewire, $record))->rule('gt:0')->live(debounce: 400),
                ProjectSelect::make()->required()->live(),
                CostSelect::make(fn () => self::supply($livewire, $record)),
                UseAnyway::make(fn () => self::supply($livewire, $record), fn (Get $get) => Project::query()->find($get('project_id'))),
            ])
            ->action(function (Action $action, Component $livewire, mixed $record, array $data) {
                $supply = self::supply($livewire, $record);

                self::attempt($action, fn () => $supply->useStock(
                    (float) $data['quantity'],
                    self::locationId($data['location']),
                    Project::query()->findOrFail($data['project_id']),
                    $supply->purchases()->find($data['cost_purchase_id'] ?? null),
                ), self::countInstead($data['location']));
                self::done($livewire, $supply, 'Use saved');
            });
    }

    public static function shrink(): Action
    {
        return self::make('shrink', 'Shrink', Heroicon::OutlinedMinusCircle)
            ->modalDescription('Takes some out of stock without a project, such as lost or broken pieces.')
            ->schema(fn (Component $livewire, mixed $record) => [
                self::location($livewire, $record),
                self::quantity(self::supply($livewire, $record))->rule('gt:0'),
                self::reason()->required(),
            ])
            ->action(function (Action $action, Component $livewire, mixed $record, array $data) {
                self::attempt($action, fn () => self::supply($livewire, $record)
                    ->shrink((float) $data['quantity'], self::locationId($data['location']), $data['reason'] ?? null), self::countInstead($data['location']));
                self::done($livewire, self::supply($livewire, $record), 'Shrink saved');
            });
    }

    public static function move(): Action
    {
        return self::make('move', 'Move', Heroicon::OutlinedArrowsRightLeft)
            ->schema(fn (Component $livewire, mixed $record) => [
                self::location($livewire, $record)->label('From'),
                self::quantity(self::supply($livewire, $record))->rule('gt:0'),
                Select::make('to')
                    ->options(fn () => [self::NO_LOCATION => 'No location'] + LocationField::options()->all())
                    ->searchable()
                    ->different('location')
                    ->validationMessages(['different' => 'Choose another location than the one it is in.'])
                    ->required(),
            ])
            ->action(function (Action $action, Component $livewire, mixed $record, array $data) {
                self::attempt($action, fn () => self::supply($livewire, $record)
                    ->moveStock((float) $data['quantity'], self::locationId($data['location']), self::locationId($data['to'])), self::countInstead($data['location']));
                self::done($livewire, self::supply($livewire, $record), 'Stock moved');
            });
    }

    /**
     * Runs a change to the stock. When there isn't enough, it says so and keeps the window open.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @param  ?Action  $instead  A button to correct the stock with, such as Count.
     * @return T
     */
    public static function attempt(Action $action, Closure $change, ?Action $instead = null): mixed
    {
        try {
            return $change();
        } catch (NotEnoughStock $exception) {
            Notification::make()
                ->danger()
                ->title('Not saved')
                ->body($exception->getMessage())
                ->actions($instead === null ? [] : [$instead])
                ->send();
        } catch (ProjectIsComplete $exception) {
            Notification::make()->danger()->title('Not saved')->body($exception->getMessage())->send();
        }

        $action->halt();
    }

    /** @param  int|string  $location  The chosen location, to offer a count of it. */
    private static function countInstead(int|string $location): Action
    {
        return Action::make('count')
            ->button()
            ->dispatch(self::COUNT_INSTEAD, ['location' => (string) $location])
            ->close();
    }

    private static function make(string $name, string $label, Heroicon $icon): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color('gray')
            ->modalHeading(fn (Component $livewire, mixed $record) => $label.' '.self::supply($livewire, $record)->name)
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large);
    }

    private static function location(Component $livewire, mixed $record): Select
    {
        $supply = self::supply($livewire, $record);

        $options = self::locationOptions($supply);

        return Select::make('location')
            ->options($options->all())
            ->default(match (true) {
                is_array($record) => $record['location_id'] ?? self::NO_LOCATION,
                $options->count() === 1 => $options->keys()->first(),
                default => null,
            })
            ->selectablePlaceholder(false)
            ->required();
    }

    /** @return Collection<int|string, string> The locations of a supply, with how much is in each. */
    public static function locationOptions(Supply $supply): Collection
    {
        return collect($supply->stockList())->mapWithKeys(fn (array $stock) => [
            $stock['location']?->id ?? self::NO_LOCATION => ($stock['location']?->fullNameWithPosition() ?? 'No location').': '.$supply->unit->format($stock['quantity']),
        ]);
    }

    /** @param  Supply|Closure  $supply  A function when the supply is only known once it is chosen in the form. */
    public static function quantity(Supply|Closure $supply): TextInput
    {
        $unit = fn (TextInput $component): ?Unit => ($supply instanceof Closure ? $component->evaluate($supply) : $supply)?->unit;

        return NumberField::make('quantity', decimals: fn (TextInput $component) => $unit($component)?->isWhole() ? 0 : 3)
            ->suffix(fn (TextInput $component) => $unit($component)?->symbol())
            ->autofocus()
            ->required();
    }

    /** Why something is gone. Every Shrink needs one. */
    public static function reason(): Select
    {
        return ReusableTextSelect::make('reason', fn () => StockChange::query()
            ->where('type', StockChangeType::Shrink)
            ->whereNotNull('reason')
            ->whereNotIn('reason', [StockChange::COUNTED, StockChange::WEIGHED, StockChange::EMPTIED, StockChange::USED_BEFORE])
            ->distinct()
            ->pluck('reason'), 'reason')
            ->validationMessages(['required' => 'Choose a reason, or add one with the + button.']);
    }

    private static function isLessThanRecordedJs(Supply $supply): string
    {
        $recorded = collect($supply->stockList())
            ->mapWithKeys(fn (array $stock) => [$stock['location']?->id ?? self::NO_LOCATION => $stock['quantity']]);

        return "![null, ''].includes(\$get('quantity') ?? null) && Number(\$get('quantity')) < (".Js::from($recorded)."[\$get('location')] ?? 0)";
    }

    /** The row itself in the list of supplies. On the page of a supply, the supply that page is about. */
    private static function supply(Component $livewire, mixed $record): Supply
    {
        return $record instanceof Supply ? $record : $livewire->getOwnerRecord();
    }

    /** The other way around: what a choice in locationOptions stands for. */
    public static function locationId(int|string $choice): ?int
    {
        return $choice === self::NO_LOCATION ? null : (int) $choice;
    }

    private static function done(Component $livewire, Supply $supply, string $title, ?string $body = null): void
    {
        Notification::make()->success()->title($title)->body(trim("{$body} {$supply->describeBackOnOrderLists()}"))->send();

        // The Stock tab made its rows before the change, and would show the old numbers.
        $livewire->flushCachedTableRecords();
        $livewire->dispatch(self::CHANGED);
    }
}
