<?php

namespace App\Filament\Pages;

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Enums\LocationType;
use App\Exceptions\UnreadableFile;
use App\Filament\Orders\OrderItemFields;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Filament\ReusableTextSelect;
use App\Imports\ExcelFile;
use App\Imports\InventoryPreview;
use App\Imports\Line;
use App\Imports\Preview;
use App\Imports\ReceiptsPreview;
use App\Imports\Values;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Supply;
use App\Models\SupplyCategory;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Adds an inventory or receipts from an Excel file. After uploading it, this shows a preview, and nothing is
 * added before the Import button. The preview is still there when someone comes back to it later.
 *
 * App\Imports reads the file, and works out what each row will do.
 *
 * @property-read Schema $form
 * @property-read Schema $newLocationsForm
 */
class ImportFile extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Import';

    protected static ?string $slug = 'import';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?int $navigationSort = 7;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null The type of each new location that isn't inside another one. */
    public ?array $locationTypes = [];

    private Import|false|null $import = null;

    private ?Preview $preview = null;

    public function mount(): void
    {
        // Images of an earlier import that weren't all downloaded.
        if (ImportImages::hasImages()) {
            $this->redirect(ImportImages::getUrl());
        }

        $this->form->fill();
        $this->fillLocationTypes();
    }

    public function getSubheading(): ?string
    {
        return $this->import()?->file_name;
    }

    // Uploading

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Excel file')
                    ->description('You can check everything before it is added.')
                    ->schema([
                        FileUpload::make('file')
                            ->hiddenLabel()
                            ->validationAttribute('file')
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                            ->validationMessages(['mimetypes' => 'Choose an Excel file (.xlsx).'])
                            ->maxSize(10 * 1024)
                            // It is read right away, and not kept.
                            ->storeFiles(false)
                            ->required(),
                        View::make('filament.import-columns'),
                    ]),
            ]);
    }

    /** Not called "upload", because Livewire has a method with that name in the browser. */
    public function readFile(): void
    {
        $file = $this->form->getState()['file'];

        try {
            Import::start(ExcelFile::read($file->getRealPath()), Str::limit($file->getClientOriginalName(), 250, ''), auth()->user());
        } catch (UnreadableFile $exception) {
            $this->addError('data.file', $exception->getMessage());

            return;
        } finally {
            $file->delete();
        }

        // The columns of the table depend on what is in the file, so the page starts over.
        $this->redirect(self::getUrl());
    }

    // The preview

    public function content(Schema $schema): Schema
    {
        return $schema->components(fn () => $this->import() === null ? [
            Form::make([EmbeddedSchema::make('form')])
                ->id('import-form')
                ->livewireSubmitHandler('readFile')
                ->footer([
                    Actions::make([
                        Action::make('readFile')->label('Preview')->submit('readFile'),
                    ]),
                ]),
        ] : [
            ...array_map(fn (string $warning) => Callout::make($warning)->warning(), $this->preview()->warnings()),
            ...$this->import()->skipped_columns === [] ? [] : [
                Callout::make((count($this->import()->skipped_columns) === 1 ? 'Skipped column: ' : 'Skipped columns: ').implode(', ', $this->import()->skipped_columns))->info(),
            ],
            ...$this->preview() instanceof ReceiptsPreview ? [
                View::make('filament.import-orders')->viewData(['orders' => $this->preview()->orders()]),
            ] : [
                EmbeddedSchema::make('newLocationsForm'),
            ],
            EmbeddedTable::make(),
        ]);
    }

    public function newLocationsForm(Schema $schema): Schema
    {
        $preview = $this->import() === null ? null : $this->preview();

        if (! $preview instanceof InventoryPreview) {
            return $schema->components([]);
        }

        $new = $preview->newLocations();
        $outer = $preview->newOuterLocations();

        return $schema
            ->statePath('locationTypes')
            ->components($outer->isEmpty() && $new->isEmpty() ? [] : [
                Section::make('New locations ('.Number::format($new->count()).')')
                    ->columns(3)
                    ->schema([
                        ...$outer->map(fn (array $location, string $key) => Select::make($key)
                            ->label($location['name'])
                            ->options(collect(LocationType::inside(null))->mapWithKeys(fn (LocationType $type) => [$type->value => $type->getLabel()]))
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->afterStateUpdated($this->saveLocationTypes(...)))->values()->all(),
                        View::make('filament.import-locations')
                            ->viewData(['locations' => $new])
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        $isReceipts = $this->import()?->type === ImportType::Receipts;

        return $table
            ->query(fn () => ImportRow::query()->where('import_id', $this->import()?->id))
            ->defaultSort('number')
            ->recordAction('edit')
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->searchable()
            ->searchPlaceholder($isReceipts ? 'Item or order' : 'Item or location')
            ->searchUsing(fn (Builder $query, string $search) => $query->whereKey($this->rowIdsWith($search)))
            ->columns([
                TextColumn::make('number')
                    ->label('Row')
                    ->visibleFrom('md'),
                TextColumn::make('item')
                    ->state(fn (ImportRow $record) => $this->line($record)->name ?: 'None')
                    // What the file calls it, when that is something else.
                    ->description(function (ImportRow $record) {
                        $name = (string) $record->value('item');

                        return mb_strtolower($name) === mb_strtolower($this->line($record)->name) ? null : "In the file: {$name}";
                    })
                    ->wrap(),
                TextColumn::make('order')
                    ->state(fn (ImportRow $record) => $this->line($record)->order)
                    ->visible($isReceipts)
                    ->wrap(),
                TextColumn::make('location')
                    ->state(fn (ImportRow $record) => $this->line($record)->location)
                    ->placeholder('None')
                    ->description(fn (ImportRow $record) => $this->line($record)->isNewLocation ? 'New' : null)
                    ->hidden($isReceipts)
                    ->wrap(),
                TextColumn::make('quantity')
                    ->state(fn (ImportRow $record) => $this->quantity($record))
                    ->placeholder('Unknown'),
                TextColumn::make('in_stock')
                    ->state(function (ImportRow $record) {
                        $line = $this->line($record);

                        return $line->status()->isImported() ? Number::format($line->before, maxPrecision: 3).' → '.$line->unit->format($line->after) : null;
                    })
                    ->hidden($isReceipts),
                TextColumn::make('cost')
                    ->state(fn (ImportRow $record) => $this->cost($record))
                    ->placeholder('Unknown')
                    ->visible($isReceipts),
                TextColumn::make('category')
                    ->state(fn (ImportRow $record) => $this->line($record)->category)
                    ->placeholder('None'),
                TextColumn::make('image_and_links')
                    ->label('Image and links')
                    // The description is only shown below a state, not below a placeholder.
                    ->state(fn (ImportRow $record) => $this->imageAndLinks($record) ?? ($this->line($record)->unusableUrls === [] ? null : 'None'))
                    ->placeholder('None')
                    ->description(fn (ImportRow $record) => implode('. ', $this->line($record)->unusableUrls) ?: null)
                    ->visible(fn () => $this->hasImagesOrLinks())
                    ->wrap(),
                TextColumn::make('status')
                    ->state(fn (ImportRow $record) => $this->line($record)->status())
                    ->description(fn (ImportRow $record) => $this->line($record)->status() === ImportStatus::Problem ? $this->line($record)->problem : null)
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(ImportStatus::class)
                    ->query(fn (Builder $query, array $data) => $query->when(
                        ImportStatus::tryFrom($data['value'] ?? ''),
                        fn (Builder $query, ImportStatus $status) => $query->whereKey($this->preview()->rowIds($status)),
                    )),
            ])
            ->recordActions([
                $this->editAction($isReceipts),
                Action::make('skip')
                    ->label(fn (ImportRow $record) => $record->is_skipped ? 'Don\'t skip' : 'Skip')
                    ->color('gray')
                    ->action(function (ImportRow $record) {
                        $record->update(['is_skipped' => ! $record->is_skipped]);
                        $this->refreshPreview();
                    }),
            ])
            ->toolbarActions([
                $this->skipAction('skipAll', 'Skip', true),
                $this->skipAction('skipNone', 'Don\'t skip', false),
                BulkAction::make('category')
                    ->label('Change category')
                    ->icon(Heroicon::OutlinedTag)
                    ->color('gray')
                    ->modalWidth(Width::Medium)
                    ->modalSubmitActionLabel('Save')
                    ->modalDescription('Items that already have a category keep it.')
                    ->schema([$this->categoryField()])
                    ->deselectRecordsAfterCompletion()
                    ->action(function (EloquentCollection $records, array $data) {
                        ImportRow::query()->whereKey($records->modelKeys())->update(['category' => $data['category']]);
                        $this->refreshPreview();
                    }),
            ])
            ->emptyStateHeading('No rows');
    }

    private function editAction(bool $isReceipts): Action
    {
        return Action::make('edit')
            ->icon(Heroicon::PencilSquare)
            ->modalHeading(fn (ImportRow $record) => 'Edit '.($record->value('item') ?? 'row '.$record->number))
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large)
            ->fillForm(function (ImportRow $record) {
                $item = $this->line($record)->item;

                return ['item' => $item === null ? null : OrderItemFields::key($item), 'category' => $record->category];
            })
            ->schema([
                ($isReceipts ? OrderItemFields::itemSelect() : Select::make('item')
                    ->options(fn () => Supply::query()->orderBy('name')->get()->mapWithKeys(fn (Supply $supply) => [OrderItemFields::key($supply) => $supply->name]))
                    ->searchable())
                    ->placeholder('New item')
                    ->live(),
                // Only a new item gets one, or an item that has none.
                $this->categoryField()
                    ->visible(function (Get $get) {
                        $item = OrderItemFields::find($get('item'));

                        return $item === null || ($item instanceof Supply && $item->supply_category_id === null);
                    }),
            ])
            ->action(function (ImportRow $record, array $data) {
                $record->update(['item_key' => $data['item'], ...Arr::only($data, 'category')]);
                $this->refreshPreview();
            });
    }

    private function skipAction(string $name, string $label, bool $isSkipped): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->color('gray')
            ->deselectRecordsAfterCompletion()
            ->action(function (EloquentCollection $records) use ($isSkipped) {
                ImportRow::query()->whereKey($records->modelKeys())->update(['is_skipped' => $isSkipped]);
                $this->refreshPreview();
            });
    }

    private function categoryField(): Select
    {
        return ReusableTextSelect::make('category', fn () => SupplyCategory::query()->pluck('name')->toBase()
            ->merge($this->import()?->rows()->reorder()->whereNotNull('category')->distinct()->pluck('category')), 'category')
            ->placeholder('None');
    }

    // Importing

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label(fn () => 'Import '.$this->countRows($this->preview()->importedLines()->count()))
                ->visible(fn () => $this->import() !== null)
                ->disabled(fn () => $this->preview()->importedLines()->isEmpty())
                ->requiresConfirmation()
                ->modalHeading(fn () => 'Import '.$this->countRows($this->preview()->importedLines()->count()).'?')
                ->modalDescription(fn () => new HtmlString(implode('<br>', array_map(e(...), $this->confirmation()))))
                ->modalSubmitActionLabel('Import')
                ->action($this->runImport(...)),
            Action::make('cancel')
                ->color('gray')
                ->visible(fn () => $this->import() !== null)
                ->action(function () {
                    $this->import()->delete();
                    $this->redirect(self::getUrl());
                }),
        ];
    }

    private function runImport(): void
    {
        // Hundreds of rows take a while.
        set_time_limit(0);

        $import = $this->import();
        $orders = $this->preview() instanceof ReceiptsPreview ? $this->preview()->orders()->count() : null;
        $count = $import->run();

        if ($count > 0) {
            Notification::make()->success()
                ->title($orders === null ? 'Imported '.$this->countRows($count) : 'Added '.$orders.' '.Str::plural('order', $orders))
                ->send();
        }

        $this->redirect(match (true) {
            ImportImages::hasImages() => ImportImages::getUrl(),
            $orders === null => SupplyResource::getUrl(),
            default => OrderResource::getUrl(),
        });
    }

    /** @return list<string> */
    private function confirmation(): array
    {
        $skipped = count($this->preview()->rowIds(ImportStatus::Skipped));
        $problems = count($this->preview()->rowIds(ImportStatus::Problem));

        return array_values(array_filter([
            ...$this->preview()->warnings(),
            $skipped === 0 ? null : "{$this->countRows($skipped)} skipped.",
            $problems === 0 ? null : "{$this->countRows($problems)} can't be imported.",
            'You can\'t undo an import all at once.',
        ]));
    }

    // Helpers

    private function import(): ?Import
    {
        $this->import ??= Import::openFor(auth()->user()) ?? false;

        return $this->import ?: null;
    }

    private function preview(): Preview
    {
        return $this->preview ??= $this->import()->preview();
    }

    /** After something changed, so that it is worked out again. */
    private function refreshPreview(): void
    {
        $this->import = $this->preview = null;
        // The parts of the page were made with the old preview.
        $this->cacheSchema('content', null);
        $this->cacheSchema('newLocationsForm', null);
    }

    private function fillLocationTypes(): void
    {
        $preview = $this->import() === null ? null : $this->preview();

        if ($preview instanceof InventoryPreview) {
            $this->locationTypes = $preview->newOuterLocations()->map(fn (array $location) => $location['type']->value)->all();
        }
    }

    private function saveLocationTypes(): void
    {
        $this->import()->update(['location_types' => array_filter(
            array_filter($this->locationTypes ?? [], is_string(...)),
            fn (string $type) => LocationType::tryFrom($type)?->parent() === null && LocationType::tryFrom($type) !== null,
        )]);
        $this->refreshPreview();
    }

    private function line(ImportRow $row): Line
    {
        return $this->preview()->lines[$row->id];
    }

    /** @return list<int> */
    private function rowIdsWith(string $search): array
    {
        return $this->preview()->lines
            ->filter(fn (Line $line) => Str::contains("{$line->name}\n{$line->location}\n{$line->order}", $search, ignoreCase: true))
            ->keys()
            ->all();
    }

    private function quantity(ImportRow $row): ?string
    {
        if (Values::number($row->value('quantity')) === null) {
            return null;
        }

        $line = $this->line($row);
        $package = $line->item === null ? $line->packageType : $line->item->purchasePackage();

        return $line->order === null || $package === null
            ? $line->unit->format($line->quantity)
            : Number::format($line->quantity, maxPrecision: 3).' '.Str::plural($package, $line->quantity).' of '.$line->unit->format($line->size);
    }

    private function cost(ImportRow $row): ?string
    {
        $line = $this->line($row);
        $package = $line->item === null ? $line->packageType : $line->item->purchasePackage();

        return $line->cost === null ? null : Money::perUnit($line->cost).' '.($package === null ? $line->unit->per() : "per {$package}");
    }

    /** What the item gets, such as "Image, 2 purchase links, 1 link". */
    private function imageAndLinks(ImportRow $row): ?string
    {
        $line = $this->line($row);
        $count = fn (array $links, string $noun) => $links === [] ? null : count($links).' '.Str::plural($noun, count($links));

        return implode(', ', array_filter([
            $line->imageUrl === null ? null : 'Image',
            $count($line->purchaseLinks, 'purchase link'),
            $count($line->links, 'link'),
        ])) ?: null;
    }

    private function hasImagesOrLinks(): bool
    {
        return $this->import() !== null && $this->preview()->lines->contains(fn (Line $line) => $line->imageUrl !== null
            || $line->purchaseLinks !== [] || $line->links !== [] || $line->unusableUrls !== []);
    }

    private function countRows(int $count): string
    {
        return Number::format($count).' '.Str::plural('row', $count);
    }
}
