<?php

namespace App\Imports;

use App\Enums\ImportStatus;
use App\Enums\Unit;
use App\Filament\Purchases\PurchaseFields;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\PackageType;
use App\Models\PurchaseLink;
use App\Models\Supply;
use App\Models\SupplyCategory;
use App\Models\Tool;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Works out what an uploaded file will add, and adds it. It looks at what is in the database now, so
 * make a new one after something changed.
 */
abstract class Preview
{
    /** @var Collection<int, Line> By the id of the ImportRow, in the order of the file. */
    public readonly Collection $lines;

    /** @var Collection<int, ImportRow> By id. */
    protected readonly Collection $rows;

    protected readonly Locations $locations;

    /** @var Collection<string, Supply> By the key of its name. */
    private Collection $supplies;

    /** @var Collection<string, Tool> By the key of its name. */
    private Collection $tools;

    /** @var array<string, int> The ids of categories, by the key of their name. */
    private array $categoryIds;

    /** @var array<string, string> By the key of the name. */
    private array $packageTypes;

    /** @var array<string, string> By the key of the name. */
    private array $stores;

    public function __construct(protected readonly Import $import)
    {
        $this->rows = $import->rows()->get()->toBase()->keyBy('id');
        $this->locations = new Locations($import->location_types ?? []);
        $this->supplies = Supply::query()->with(['category', 'packageType', 'stockPerLocation'])->get()->toBase()->keyBy(fn (Supply $supply) => Values::key($supply->name));
        $this->tools = Tool::query()->get()->toBase()->keyBy(fn (Tool $tool) => Values::key($tool->name));
        $this->lines = $this->makeLines();
        $this->addImagesAndLinks();
    }

    /** @return Collection<int, Line> */
    abstract protected function makeLines(): Collection;

    /** Adds everything that isn't skipped. This has to be in a database transaction. */
    abstract public function save(): void;

    /**
     * What to look at before importing, in full sentences.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        $earlier = $this->import->earlierImport();

        $rows = $this->importedLines()->filter(fn (Line $line) => $line->unusableUrls !== [])->keys()->map(fn (int $id) => $this->rows[$id]->number);

        return array_values(array_filter([
            $earlier === null ? null : "This file was already imported on {$earlier->imported_at->isoFormat('ll')}.",
            $rows->isEmpty() ? null : ($rows->count() === 1 ? 'Row ' : 'Rows ').$rows->take(20)->join(', ', ' and ')
                .($rows->count() > 20 ? ' and '.($rows->count() - 20).' more have' : ($rows->count() === 1 ? ' has' : ' have'))
                .' a URL that can\'t be used.',
        ]));
    }

    /** @return Collection<int, Line> */
    public function importedLines(): Collection
    {
        return $this->lines->filter(fn (Line $line) => $line->status()->isImported());
    }

    /** @return list<int> The ids of the rows with a status. */
    public function rowIds(ImportStatus $status): array
    {
        return $this->lines->filter(fn (Line $line) => $line->status() === $status)->keys()->all();
    }

    /** The store of a purchase link that has none in the file. */
    protected function storeOf(ImportRow $row): ?string
    {
        return null;
    }

    /** Fills in what both kinds of files have. */
    protected function startLine(ImportRow $row, bool $canBeTool): Line
    {
        $line = new Line($row->is_skipped);
        $name = (string) $row->value('item');
        $isTool = $canBeTool && Values::key((string) $row->value('type')) === 'tool';

        $line->item = $this->findItem($row, $name, $isTool, $canBeTool);
        $line->name = $line->item->name ?? $name;
        $line->isTool = $line->item === null ? $isTool : $line->item instanceof Tool;
        $line->unit = $line->item?->purchaseUnit() ?? ($isTool ? Unit::Pieces : Values::unit($row->value('unit')) ?? Unit::Pieces);
        $line->category = $line->isTool ? null : $line->item?->category->name ?? $row->category;
        $line->quantity = Values::number($row->value('quantity')) ?? 0;

        $line->problem = match (true) {
            $name === '' => 'No item',
            mb_strlen($name) > 255 => 'The name is too long',
            $row->value('quantity') === null => 'No quantity',
            Values::number($row->value('quantity')) === null => "Quantity \"{$row->value('quantity')}\" can't be used",
            ! $line->isTool && Values::unit($row->value('unit')) === null => "Unknown unit \"{$row->value('unit')}\"",
            ! $line->isTool && $row->value('unit') !== null && Values::unit($row->value('unit')) !== $line->unit => "MakerTracker has this item in {$line->unit->value}",
            default => null,
        };

        return $line;
    }

    /** The tool or supply of a line. A new one is made once, also when more lines have it. */
    protected function itemFor(Line $line): Tool|Supply
    {
        $item = $this->findOrCreateItem($line);
        $this->saveImageAndLinks($line, $item);

        return $item;
    }

    private function findOrCreateItem(Line $line): Tool|Supply
    {
        if ($line->isTool) {
            return $line->item ?? $this->tools[Values::key($line->name)] ??= Tool::query()->create(['name' => $line->name]);
        }

        $key = Values::key($line->name);
        // The database has its own idea of which names are the same, so it is asked too.
        $supply = $line->item ?? $this->supplies[$key] ??= Supply::query()->firstWhere('name', $line->name) ?? Supply::query()->create([
            'name' => $line->name,
            'unit' => $line->unit,
            'package_type_id' => $line->packageType === null ? null : PackageType::query()->firstOrCreate(['name' => $line->packageType])->id,
        ]);

        if ($supply->supply_category_id === null && $line->category !== null) {
            $supply->update(['supply_category_id' => $this->categoryId($line->category)]);
        }

        return $supply;
    }

    private function saveImageAndLinks(Line $line, Tool|Supply $item): void
    {
        if ($line->purchaseLinks !== []) {
            $position = (int) $item->purchaseLinks()->reorder()->max('position');

            foreach ($line->purchaseLinks as $link) {
                $item->purchaseLinks()->create([...$link, 'position' => ++$position]);
            }
        }

        $item->attachments()->createMany($line->links);

        // Downloading takes a while, so that is done after the import.
        if ($line->imageUrl !== null) {
            $this->import->images()->create([
                $item instanceof Tool ? 'tool_id' : 'supply_id' => $item->id,
                'url' => $line->imageUrl,
            ]);
        }
    }

    /** Works out which images and links each item gets. One that it has, or gets from an earlier row, isn't added again. */
    private function addImagesAndLinks(): void
    {
        $rows = $this->rows->filter(fn (ImportRow $row) => $this->lines[$row->id]->status()->isImported()
            && ($row->value('image_url') ?? $row->value('purchase_url') ?? $row->value('links')) !== null);

        if ($rows->isEmpty()) {
            return;
        }

        foreach ([Supply::class, Tool::class] as $class) {
            (new EloquentCollection($rows->map(fn (ImportRow $row) => $this->lines[$row->id]->item)->whereInstanceOf($class)->unique('id')->values()->all()))->load(['purchaseLinks', 'attachments']);
        }

        $hasImage = $has = [];

        foreach ($rows as $row) {
            $line = $this->lines[$row->id];
            $key = ($line->isTool ? 'tool:' : 'supply:').Values::key($line->name);
            $hasImage[$key] ??= $line->item?->image !== null;
            $has[$key] ??= [
                'purchase' => $line->item?->purchaseLinks->pluck('url')->all() ?? [],
                'link' => $line->item?->attachments->pluck('url')->all() ?? [],
            ];

            $image = Urls::read($row->value('image_url'));
            $purchase = Urls::read($row->value('purchase_url'));
            $links = Urls::read($row->value('links'));

            if (! $hasImage[$key] && $image->found !== []) {
                $line->imageUrl = $image->found[0]['url'];
                $hasImage[$key] = true;
            }

            foreach ($purchase->found as ['name' => $store, 'url' => $url]) {
                if (! in_array($url, $has[$key]['purchase'], true)) {
                    $has[$key]['purchase'][] = $url;
                    $store ??= $this->storeOf($row);
                    $line->purchaseLinks[] = ['store' => $store === null ? null : $this->storeName($store), 'url' => $url];
                }
            }

            foreach ($links->found as ['name' => $name, 'url' => $url]) {
                if (! in_array($url, $has[$key]['link'], true)) {
                    $has[$key]['link'][] = $url;
                    $line->links[] = ['name' => $name ?? (new PurchaseLink(['url' => $url]))->label(), 'url' => $url];
                }
            }

            foreach (['Image URL' => $image, 'Purchase URL' => $purchase, 'Link' => $links] as $column => $urls) {
                foreach ($urls->unusable as $text) {
                    $line->unusableUrls[] = "{$column} \"".Str::limit($text, 60).'" can\'t be used';
                }
            }
        }
    }

    /** What a store is called in MakerTracker, when there is one with this name. */
    private function storeName(string $name): string
    {
        $this->stores ??= PurchaseFields::usedStores()->mapWithKeys(fn (string $store) => [Values::key($store) => $store])->all();

        return $this->stores[Values::key($name)] ??= $name;
    }

    /** What a package type is called in MakerTracker, when there is one with this name. */
    protected function packageTypeName(string $name): string
    {
        $this->packageTypes ??= PackageType::query()->pluck('name')->mapWithKeys(fn (string $name) => [Values::key($name) => $name])->all();

        return $this->packageTypes[Values::key($name)] ??= mb_substr($name, 0, 255);
    }

    private function categoryId(string $name): int
    {
        $this->categoryIds ??= SupplyCategory::query()->pluck('id', 'name')->mapWithKeys(fn (int $id, string $name) => [Values::key($name) => $id])->all();

        return $this->categoryIds[Values::key($name)] ??= SupplyCategory::query()->firstOrCreate(['name' => $name])->id;
    }

    /** The one that was chosen in the preview, or else the one with the same name. */
    private function findItem(ImportRow $row, string $name, bool $isTool, bool $canBeTool): Tool|Supply|null
    {
        [$type, $id] = explode(':', $row->item_key ?? '') + [1 => null];
        $chosen = match ($type) {
            'supply' => $this->supplies->firstWhere('id', (int) $id),
            'tool' => $canBeTool ? $this->tools->firstWhere('id', (int) $id) : null,
            default => null,
        };
        $key = Values::key($name);

        return $chosen
            ?? ($isTool ? null : $this->supplies->get($key))
            ?? ($canBeTool ? $this->tools->get($key) : null);
    }
}
