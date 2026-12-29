<?php

namespace Tests\Feature;

use App\Filament\Pages\ImportFile;
use App\Filament\Pages\ImportImages;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Imports\ExcelFile;
use App\Imports\Line;
use App\Imports\Urls;
use App\Models\Attachment;
use App\Models\Import;
use App\Models\ImportImage;
use App\Models\PurchaseLink;
use App\Models\Supply;
use App\Models\Tool;
use App\Models\User;
use App\Support\ItemImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ImportImagesAndLinksTest extends TestCase
{
    use RefreshDatabase;

    private const INVENTORY = ['Item', 'Location', 'QTY', 'Image URL', 'Purchase URL', 'Links'];

    private const RECEIPTS = ['Store', 'Date', 'Item', 'QTY', 'Type', 'Image URL', 'Purchase URL', 'Links'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(ItemImage::DISK);
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /** @param  list<list<mixed>>  $rows */
    private function import(array $rows): Import
    {
        $path = tempnam(sys_get_temp_dir(), 'import');
        $writer = new Writer;
        $writer->openToFile($path);
        array_map(fn (array $row) => $writer->addRow(Row::fromValues($row)), $rows);
        $writer->close();

        try {
            return Import::start(ExcelFile::read($path), 'file.xlsx', $this->user);
        } finally {
            unlink($path);
        }
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(20, 10));

        return ob_get_clean();
    }

    public function test_a_cell_can_have_several_urls_with_names(): void
    {
        $read = fn (mixed $value) => [array_map(fn (array $found) => [$found['name'], $found['url']], Urls::read($value)->found), Urls::read($value)->unusable];

        $this->assertSame([[], []], $read(null));
        $this->assertSame([[[null, 'https://a.example/x?b=1,2']], []], $read('https://a.example/x?b=1,2'));
        $this->assertSame([[['DigiKey', 'https://a.example/1'], [null, 'https://b.example'], ['Mouser Inc', 'http://c.example']], []], $read('DigiKey: https://a.example/1 https://b.example, Mouser Inc - http://c.example;'));
        $this->assertSame([[[null, 'https://a.example'], [null, 'https://b.example']], []], $read('https://a.example,https://b.example'));
        $this->assertSame([[[null, 'https://web.example/save/https://b.example']], []], $read('https://web.example/save/https://b.example'));
        $this->assertSame([[], ['www.example.com']], $read('www.example.com'));
        $this->assertSame([[[null, 'https://a.example']], ['in stock']], $read('https://a.example in stock'));
        $this->assertSame([[], ['12']], $read(12));
    }

    public function test_new_and_existing_items_get_links_they_do_not_have(): void
    {
        $led = Supply::factory()->create(['name' => 'LED', 'image' => 'item-images/led.webp']);
        PurchaseLink::factory()->for($led)->create(['store' => 'DigiKey', 'url' => 'https://digikey.example/led', 'position' => 4]);
        Attachment::factory()->for($led)->create(['name' => 'Datasheet', 'url' => 'https://example.com/led.pdf']);

        $import = $this->import([
            self::INVENTORY,
            ['led', 'Wall', 0, 'https://example.com/led.png', "digikey: https://digikey.example/led\ndigikey: https://digikey.example/led2", 'https://example.com/led.pdf'],
            ['Nut', 'Wall', 1, 'https://example.com/nut.png', 'https://www.shop.example/nut', "Drawing: https://example.com/nut.pdf\nhttps://www.example.com/more"],
            ['nut', 'Drawer', 1, 'https://example.com/other.png', 'https://www.shop.example/nut', null],
        ]);

        $lines = $import->preview()->lines->values();
        $this->assertSame([null, 'https://example.com/nut.png', null], $lines->map(fn (Line $line) => $line->imageUrl)->all());
        $this->assertSame([1, 1, 0], $lines->map(fn (Line $line) => count($line->purchaseLinks))->all());
        $this->assertSame([0, 2, 0], $lines->map(fn (Line $line) => count($line->links))->all());

        $import->run();

        $this->assertSame([['DigiKey', 'https://digikey.example/led', 4], ['DigiKey', 'https://digikey.example/led2', 5]], $led->purchaseLinks()->get()->map(fn (PurchaseLink $link) => [$link->store, $link->url, $link->position])->all());
        $this->assertSame(1, $led->attachments()->count());
        $this->assertSame(0.0, $led->totalStock());

        $nut = Supply::query()->firstWhere('name', 'Nut');
        $this->assertNull($nut->purchaseLinks()->sole()->store);
        $this->assertSame(['Drawing', 'example.com'], $nut->attachments()->orderBy('id')->pluck('name')->all());
        $this->assertSame($nut->id, ImportImage::query()->sole()->supply_id);
    }

    public function test_a_receipt_uses_the_store_of_the_order(): void
    {
        $this->import([
            self::RECEIPTS,
            ['Shop', '2026-12-20', 'Calipers', 1, 'Tool', 'https://example.com/calipers.png', 'https://shop.example/calipers', null],
            [null, null, 'LED', 1, null, null, 'Maker: https://maker.example/led', null],
        ])->run();

        $this->assertSame(['Shop', 'Maker'], PurchaseLink::query()->orderBy('id')->pluck('store')->all());
        $this->assertSame(Tool::query()->sole()->id, PurchaseLink::query()->orderBy('id')->first()->tool_id);
        $this->assertSame(Tool::query()->sole()->id, ImportImage::query()->sole()->tool_id);
    }

    public function test_a_url_that_can_not_be_used_is_left_out(): void
    {
        $import = $this->import([self::INVENTORY, ['LED', 'Wall', 1, 'led.png', 'www.shop.example', null], ['Nut', 'Wall', 1, null, null, 'https://example.com/nut']]);

        Livewire::test(ImportFile::class)
            ->assertSee(['Row 2 has a URL that can\'t be used.', 'Image URL "led.png" can\'t be used. Purchase URL "www.shop.example" can\'t be used', '1 link', 'Import 2 rows'])
            ->callAction('import')
            ->assertRedirect(SupplyResource::getUrl());

        $this->assertSame(2, Supply::query()->count());
        $this->assertSame(0, ImportImage::query()->count() + PurchaseLink::query()->count());
        $this->assertNotNull($import->fresh()->imported_at);
    }

    public function test_the_warning_for_a_repeated_file_ignores_images_and_links(): void
    {
        $this->import([['Item', 'Location', 'QTY'], ['LED', 'Wall', 1]])->run();

        $this->assertStringContainsString('already imported', $this->import([self::INVENTORY, ['LED', 'Wall', 1, 'https://example.com/led.png', null, null]])->preview()->warnings()[0]);
    }

    public function test_images_are_downloaded_after_the_import_and_failures_are_listed(): void
    {
        Http::fake([
            'example.com/led.png' => Http::response($this->png()),
            'example.com/gone.png' => Http::sequence()->push('', 404)->push($this->png()),
        ]);
        $this->import([self::INVENTORY, ['LED', 'Wall', 1, 'https://example.com/led.png', null, null], ['Nut', 'Wall', 1, 'https://example.com/gone.png', null, null]]);

        Livewire::test(ImportFile::class)->callAction('import')->assertNotified('Imported 2 rows')->assertRedirect(ImportImages::getUrl());
        Http::assertNothingSent();
        // It can be continued from the Import page.
        Livewire::test(ImportFile::class)->assertRedirect(ImportImages::getUrl());

        $page = Livewire::test(ImportImages::class)
            ->assertSee('Downloading images: 0 of 2')
            ->assertActionHidden('done')
            ->call('downloadImages')
            ->assertDontSee('Downloading images')
            ->assertSee(['1 image wasn\'t downloaded', 'Nut', 'error 404', 'https://example.com/gone.png'])
            ->assertNoRedirect();

        Storage::disk(ItemImage::DISK)->assertExists(Supply::query()->firstWhere('name', 'LED')->image);
        $this->assertNull(Supply::query()->firstWhere('name', 'Nut')->image);

        $page->callAction('tryAgain')
            ->assertSee('Downloading images: 1 of 2')
            ->call('downloadImages')
            ->assertNotified('Added 2 images')
            ->assertRedirect(SupplyResource::getUrl());

        $this->assertNotNull(Supply::query()->firstWhere('name', 'Nut')->image);
        $this->assertSame(0, ImportImage::query()->count());
    }

    public function test_an_image_that_was_added_in_the_meantime_is_kept(): void
    {
        $this->import([self::RECEIPTS, ['Shop', '2026-12-20', 'LED', 1, null, 'https://example.com/led.png', null, null]])->run();
        $supply = Supply::query()->sole();
        Http::fake(function () use ($supply) {
            $supply->update(['image' => ItemImage::store(imagecreatetruecolor(5, 5))]);

            return Http::response($this->png());
        });

        Livewire::test(ImportImages::class)->call('downloadImages')->assertRedirect(OrderResource::getUrl('index'));

        $this->assertSame([$supply->image], Storage::disk(ItemImage::DISK)->files(ItemImage::FOLDER));
        $this->assertSame($supply->image, $supply->fresh()->image);
    }

    public function test_stop_leaves_the_other_images_out_and_nobody_else_sees_them(): void
    {
        $this->import([self::INVENTORY, ['LED', 'Wall', 1, 'https://example.com/led.png', null, null]])->run();

        $this->actingAs(User::factory()->create());
        Livewire::test(ImportImages::class)->assertRedirect(ImportFile::getUrl());

        $this->actingAs($this->user);
        Livewire::test(ImportImages::class)->callAction('stop')->assertRedirect(SupplyResource::getUrl());
        $this->assertSame(0, ImportImage::query()->count());
    }
}
