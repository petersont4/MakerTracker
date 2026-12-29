<?php

namespace App\Filament\Orders;

use App\Exceptions\MoreThanOrdered;
use App\Filament\Locations\LocationField;
use App\Filament\NumberField;
use App\Filament\ReusableTextSelect;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Purchase;
use App\Models\Spool;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Component;

/** The buttons to receive and cancel. They work for a whole order, and for one item on it. */
class OrderActions
{
    /** The Livewire event that tells the rest of the page to show what changed. */
    public const CHANGED = 'order-changed';

    public static function receive(): Action
    {
        return Action::make('receive')
            ->icon(Heroicon::OutlinedInboxArrowDown)
            ->modalHeading(fn (Order|OrderItem $record) => 'Receive '.$record->name())
            ->modalDescription('Enter what arrived, and where it goes. The rest stays on order.')
            ->modalSubmitActionLabel('Receive')
            ->modalWidth(Width::ThreeExtraLarge)
            ->visible(fn (Order|OrderItem $record) => self::itemsOnOrder($record)->isNotEmpty())
            ->schema(fn (Order|OrderItem $record) => [self::rows(self::itemsOnOrder($record))])
            ->action(function (Action $action, Component $livewire, Order|OrderItem $record, array $data) {
                $received = self::attempt($action, fn () => self::order($record)->receive(array_map(fn (array $row) => [
                    'order_item_id' => (int) $row['order_item_id'],
                    'packages' => (float) $row['packages'],
                    'location_id' => $row['location_id'] === null ? null : (int) $row['location_id'],
                ], $data['rows'])));

                $order = self::order($record)->fresh();
                // Spools, rolls and bottles have a number, to write on them.
                $spools = $received->flatMap(fn (Purchase $purchase) => $purchase->spools()->orderBy('id')->get())
                    ->map(fn (Spool $spool) => $spool->number());

                self::done($livewire, 'Received', implode(' ', array_filter([
                    $spools->isEmpty() ? null : 'Added '.$spools->join(', ', ' and ').'.',
                    $order->isOpen() ? 'The rest is still on order.' : 'Nothing is on order anymore.',
                ])));
            });
    }

    /** For one item, of which a part can be canceled. */
    public static function cancelItem(): Action
    {
        return Action::make('cancelItem')
            ->label('Cancel')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('gray')
            ->modalHeading(fn (OrderItem $record) => 'Cancel '.$record->name())
            ->modalDescription('For what never arrives, or arrived broken. It doesn\'t go in stock.')
            ->modalSubmitActionLabel('Save')
            ->modalCancelActionLabel('Back')
            ->modalWidth(Width::Large)
            ->visible(fn (OrderItem $record) => $record->packagesOnOrder() > 0)
            ->schema(fn (OrderItem $record) => [
                self::packages($record)->default($record->packagesOnOrder()),
                self::note()->default($record->cancel_note),
                self::putBack($record),
            ])
            ->action(function (Action $action, Component $livewire, OrderItem $record, array $data) {
                self::attempt($action, fn () => $record->cancel((float) $data['packages'], $data['note'], $data['put_back'] ?? true));
                self::done($livewire, 'Canceled');
            });
    }

    public static function undoCancel(): Action
    {
        return Action::make('undoCancel')
            ->label('Undo cancel')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(fn (OrderItem $record) => "{$record->describe($record->canceled_packages)} will be on order again.")
            ->visible(fn (OrderItem $record) => $record->canceled_packages > 0)
            ->action(function (Component $livewire, OrderItem $record) {
                $record->undoCancel();
                self::done($livewire, 'On order again');
            });
    }

    /** For everything on an order that didn't arrive yet. */
    public static function cancelOrder(): Action
    {
        return Action::make('cancelOrder')
            ->label('Cancel order')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('gray')
            ->modalHeading('Cancel what is still on order')
            ->modalDescription('For what never arrives. What was received stays in stock.')
            ->modalSubmitActionLabel('Save')
            ->modalCancelActionLabel('Back')
            ->modalWidth(Width::Large)
            ->visible(fn (Order $record) => $record->isOpen())
            ->schema(fn (Order $record) => [self::note(), self::putBack($record)])
            ->action(function (Component $livewire, Order $record, array $data) {
                $record->cancel($data['note'], $data['put_back'] ?? true);
                self::done($livewire, 'Canceled');
            });
    }

    /**
     * A row for each item, which can be split over several locations.
     *
     * @param  Collection<int, OrderItem>  $items
     */
    private static function rows(Collection $items): Repeater
    {
        $item = fn (Get $get): ?OrderItem => $items->get($get('order_item_id'));

        return Repeater::make('rows')
            ->hiddenLabel()
            ->default($items->map(fn (OrderItem $item) => [
                'order_item_id' => $item->id,
                'packages' => $item->packagesOnOrder(),
                'location_id' => $item->item()->usualLocationId(),
            ])->values()->all())
            ->addable(false)
            ->reorderable(false)
            ->minItems(1)
            ->validationMessages(['min' => 'There is nothing left to receive.'])
            ->itemLabel(function (array $state) use ($items) {
                $item = $items->get($state['order_item_id'] ?? null);

                return $item === null ? null : "{$item->name()}: {$item->describe($item->packagesOnOrder())} on order";
            })
            ->deleteAction(fn (Action $action) => $action->label('Not received')->tooltip('Not received'))
            ->extraItemActions([
                Action::make('split')
                    ->label('Split')
                    ->tooltip('Split over several locations')
                    ->link()
                    ->action(fn (array $arguments, Repeater $component) => self::split($component, $arguments['item'])),
            ])
            ->columns(2)
            ->schema([
                Hidden::make('order_item_id'),
                NumberField::make('packages', decimals: fn () => 3)
                    ->label(fn (Get $get) => self::packagesLabel($item($get)))
                    ->suffix(fn (Get $get) => self::packagesSuffix($item($get)))
                    ->rule('gt:0')
                    ->rule('integer', fn (Get $get) => ! self::allowsFractions($item($get)))
                    ->required(),
                Select::make('location_id')
                    ->label('Location')
                    ->placeholder('None')
                    ->options(fn () => LocationField::options())
                    ->searchable()
                    ->live(),
                View::make('filament.location-preview')
                    ->columnSpanFull()
                    ->visible(fn (Get $get) => $get('location_id') !== null)
                    ->viewData(fn (Get $get) => ['locations' => Location::query()->with('parent.parent')->findMany([$get('location_id')])]),
            ]);
    }

    /** Adds a row for the same item right after it, for another location. */
    private static function split(Repeater $rows, string $key): void
    {
        $split = [];

        foreach ($rows->getRawState() as $rowKey => $row) {
            $split[$rowKey] = $row;

            if ($rowKey === $key) {
                $split[(string) Str::uuid()] = ['order_item_id' => $row['order_item_id'], 'packages' => null, 'location_id' => null];
            }
        }

        $rows->rawState($split);
    }

    private static function packages(OrderItem $item): TextInput
    {
        return NumberField::make('packages', decimals: fn () => self::allowsFractions($item) ? 3 : 0)
            ->label(self::packagesLabel($item))
            ->suffix(self::packagesSuffix($item))
            ->rule('gt:0')
            ->required();
    }

    private static function packagesLabel(?OrderItem $item): string
    {
        $package = $item?->item()->purchasePackage();

        return $package === null ? 'Quantity' : 'Quantity ('.Str::plural($package).')';
    }

    private static function packagesSuffix(?OrderItem $item): ?string
    {
        return $item?->item()->purchasePackage() === null ? $item?->item()->purchaseUnit()->symbol() : null;
    }

    private static function allowsFractions(?OrderItem $item): bool
    {
        return $item?->item()->purchasePackage() === null && ! $item?->item()->purchaseUnit()->isWhole();
    }

    private static function note(): Select
    {
        return ReusableTextSelect::make('note', fn () => OrderItem::query()->whereNotNull('cancel_note')->distinct()->pluck('cancel_note'), 'note');
    }

    /** Only asked about what is for a project. The general list has everything that is below its minimum anyway. */
    private static function putBack(Order|OrderItem $record): Checkbox
    {
        return Checkbox::make('put_back')
            ->label('Put back on the order list')
            ->default(true)
            ->visible(self::itemsOnOrder($record)->contains(fn (OrderItem $item) => $item->neededOnOrder() > 0));
    }

    private static function order(Order|OrderItem $record): Order
    {
        return $record instanceof Order ? $record : $record->order;
    }

    /** @return Collection<int, OrderItem> By id. */
    private static function itemsOnOrder(Order|OrderItem $record): Collection
    {
        return collect($record instanceof Order ? $record->items : [$record])
            ->filter(fn (OrderItem $item) => $item->packagesOnOrder() > 0)
            ->keyBy('id');
    }

    /**
     * Runs a change. When it is more than was ordered, it says so and keeps the window open.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private static function attempt(Action $action, Closure $change): mixed
    {
        try {
            return $change();
        } catch (MoreThanOrdered $exception) {
            Notification::make()->danger()->title('Not saved')->body($exception->getMessage())->send();

            $action->halt();
        }
    }

    private static function done(Component $livewire, string $title, ?string $body = null): void
    {
        Notification::make()->success()->title($title)->body($body)->send();

        $livewire->dispatch(self::CHANGED);
    }
}
