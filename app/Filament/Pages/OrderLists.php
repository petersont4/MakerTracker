<?php

namespace App\Filament\Pages;

use App\Filament\Items\ItemFields;
use App\Filament\Items\ItemImageColumn;
use App\Filament\Orders\OrderList;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Models\Purchase;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use UnitEnum;

/** Everything that has to be ordered: the general list, and the list of each project. Checked lines become one order. */
class OrderLists extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Order lists';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?int $navigationSort = 4;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, array $filters) => $this->rows($search, $filters['list']['values'] ?? []))
            ->paginated(false)
            ->searchable()
            ->searchPlaceholder('Supply')
            ->columns([
                ItemImageColumn::make(fn (array $record) => $record['image']),
                TextColumn::make('name')
                    ->label('Supply')
                    ->url(fn (array $record) => SupplyResource::getUrl('edit', ['record' => $record['supply_id']]))
                    ->wrap(),
                TextColumn::make('list')
                    ->url(fn (array $record) => $record['project_id'] === null ? null : ProjectResource::getUrl('edit', ['record' => $record['project_id']]))
                    ->wrap(),
                TextColumn::make('quantity')
                    ->label('To order'),
                TextColumn::make('in_stock'),
                TextColumn::make('store')
                    ->label('Last store')
                    ->placeholder('Unknown')
                    ->visibleFrom('md'),
            ])
            ->recordActions([
                ItemFields::openPurchaseLinks(fn (array $record) => $record['purchase_links']),
            ])
            ->filters([
                SelectFilter::make('list')
                    ->multiple()
                    ->options(fn () => OrderList::lines()->mapWithKeys(fn (array $line) => [
                        $line['needed']->project_id ?? 'general' => $line['needed']->project->name ?? OrderList::GENERAL,
                    ])),
            ])
            ->toolbarActions([
                OrderList::createOrder(fn (Collection $records) => $records->keys()->all()),
            ])
            ->emptyStateHeading('Nothing to order');
    }

    /**
     * @param  array<int|string>  $lists  Only these: ids of projects, and "general".
     * @return Collection<string, array<string, mixed>>
     */
    private function rows(?string $search, array $lists): Collection
    {
        return OrderList::lines()
            ->filter(fn (array $line) => blank($search) || Str::contains($line['supply']->name, $search, ignoreCase: true))
            ->filter(fn (array $line) => $lists === [] || in_array((string) ($line['needed']->project_id ?? 'general'), array_map(strval(...), $lists), true))
            ->map(fn (array $line) => [
                'supply_id' => $line['supply']->id,
                'project_id' => $line['needed']?->project_id,
                'name' => $line['supply']->name,
                'image' => $line['supply']->imageUrl(),
                'purchase_links' => $line['supply']->purchaseLinks,
                'list' => $line['needed']->project->name ?? OrderList::GENERAL,
                'quantity' => $line['supply']->unit->format($line['quantity']),
                'in_stock' => $line['supply']->unit->format($line['supply']->totalStock()),
                'store' => $line['supply']->purchases->whereNotNull('store')->sortBy(fn (Purchase $purchase) => [$purchase->purchased_on, $purchase->id])->last()?->store,
            ]);
    }
}
