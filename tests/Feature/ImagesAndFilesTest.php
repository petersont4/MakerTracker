<?php

namespace Tests\Feature;

use App\Filament\Items\AttachmentsRelationManager;
use App\Filament\Pages\OrderLists;
use App\Filament\Resources\Supplies\Pages\CreateSupply;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Resources\Supplies\Pages\ListSupplies;
use App\Filament\Resources\Tools\Pages\EditTool;
use App\Filament\Resources\Tools\Pages\ListTools;
use App\Models\Attachment;
use App\Models\Location;
use App\Models\PurchaseLink;
use App\Models\Supply;
use App\Models\Tool;
use App\Models\User;
use App\Support\ItemImage;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ImagesAndFilesTest extends TestCase
{
    use RefreshDatabase;

    private Filesystem $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = Storage::disk(ItemImage::DISK);
        $this->actingAs(User::factory()->create());
    }

    public function test_an_uploaded_image_is_the_icon_and_goes_away_with_the_item(): void
    {
        $tool = Tool::factory()->create();

        $this->edit($tool)->fillForm(['image' => UploadedFile::fake()->image('iron.jpg')])->call('save')->assertHasNoFormErrors();
        $first = $tool->refresh()->image;
        $this->disk->assertExists($first);
        Livewire::test(ListTools::class)->assertSeeHtml($tool->imageUrl());

        $this->edit($tool)->set('data.image', [])->fillForm(['image' => UploadedFile::fake()->image('better.jpg')])->call('save')->assertHasNoFormErrors();
        $second = $tool->refresh()->image;
        $this->disk->assertMissing($first)->assertExists($second);

        $tool->delete();
        $this->disk->assertMissing($second);
    }

    public function test_an_image_is_downloaded_from_a_url_and_made_smaller(): void
    {
        Http::fake(['shop.example.com/*' => Http::response($this->png(1600, 400))]);

        $page = Livewire::test(CreateSupply::class)->fillForm(['name' => 'ESP32', 'has_purchase' => false]);
        $this->download($page, 'https://shop.example.com/esp32.png')->assertHasNoErrors();
        $page->call('create')->assertHasNoFormErrors();

        $image = Supply::query()->sole()->image;
        $this->assertSame([800, 200], array_slice(getimagesizefromstring($this->disk->get($image)), 0, 2));
        Livewire::test(ListSupplies::class)->assertSeeHtml(basename($image));
    }

    public function test_a_url_without_a_usable_image_says_what_is_wrong_and_keeps_the_old_image(): void
    {
        $supply = Supply::factory()->create(['image' => ItemImage::store(imagecreatetruecolor(10, 10))]);
        Http::fake([
            'shop.example.com/page' => Http::response('<html></html>'),
            'shop.example.com/refused' => Http::response('', 403),
            'shop.example.com/gone' => fn () => throw new ConnectionException('Timed out'),
        ]);

        foreach (['page' => 'not an image', 'refused' => 'error 403', 'gone' => 'can\'t be reached'] as $path => $message) {
            $page = $this->download($this->edit($supply), "https://shop.example.com/{$path}")
                ->assertActionMounted(TestAction::make('imageFromUrl')->schemaComponent('image'))
                ->assertHasErrors('mountedActions.0.data.url');
            $this->assertStringContainsString($message, $page->errors()->first());
        }

        $this->download($this->edit($supply), 'file:///etc/passwd')->assertHasFormErrors(['url']);
        $this->assertCount(1, $this->disk->files(ItemImage::FOLDER));
    }

    public function test_the_image_of_another_item_can_not_be_taken_over(): void
    {
        $image = ItemImage::store(imagecreatetruecolor(10, 10));
        Supply::factory()->create(['image' => $image]);
        $other = Supply::factory()->create();

        $this->edit($other)->set('data.image', ['key' => $image])->call('save')->assertHasFormErrors(['image']);
        $this->assertNull($other->refresh()->image);
    }

    public function test_a_downloaded_image_that_was_never_saved_is_deleted_later(): void
    {
        $used = Supply::factory()->create(['image' => ItemImage::store(imagecreatetruecolor(10, 10))])->image;
        $unused = ItemImage::store(imagecreatetruecolor(10, 10));
        $new = ItemImage::store(imagecreatetruecolor(10, 10));

        foreach ([$used, $unused] as $path) {
            touch($this->disk->path($path), now()->subDays(2)->timestamp);
        }

        Http::fake(['*' => Http::response($this->png(10, 10))]);
        ItemImage::download('https://shop.example.com/a.png');

        $this->disk->assertMissing($unused)->assertExists([$used, $new]);
    }

    public function test_an_item_has_a_purchase_link_for_each_store(): void
    {
        $supply = Supply::factory()->create(['minimum_stock' => 5]);

        foreach ([null, 'javascript:alert(1)', 'shop.example.com', 'ftp://shop.example.com'] as $wrong) {
            $this->edit($supply)->set('data.purchaseLinks', ['a' => ['store' => null, 'url' => $wrong]])
                ->call('save')->assertHasFormErrors(['purchaseLinks.a.url']);
        }

        $this->edit($supply)
            ->set('data.purchaseLinks', [
                'a' => ['store' => 'Corner Store', 'url' => 'https://corner.example.com/m2?size=12'],
                'b' => ['store' => null, 'url' => 'https://www.other.example.com/m2'],
            ])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(['Corner Store', 'other.example.com'], $supply->purchaseLinks()->get()->map->label()->all());
        // The store can be chosen everywhere else too.
        Livewire::test(CreateSupply::class)->assertFormFieldExists('purchase.store', fn (Select $field) => array_key_exists('Corner Store', $field->getOptions()));

        $supply->delete();
        $this->assertSame(0, PurchaseLink::count());
    }

    public function test_the_lists_open_the_only_link_and_ask_which_one_when_there_are_more(): void
    {
        $one = Supply::factory()->has(PurchaseLink::factory()->state(['url' => 'https://example.com/one']))->create(['minimum_stock' => 5]);
        $two = Supply::factory()->has(PurchaseLink::factory()->count(2)->sequence(['store' => 'Store A'], ['store' => 'Store B']))->create(['minimum_stock' => 5]);
        $none = Supply::factory()->create();
        $button = TestAction::make('openPurchaseLinks');

        Livewire::test(ListSupplies::class)
            ->assertActionHasUrl($button->table($one), 'https://example.com/one')
            ->assertActionHidden(TestAction::make('openPurchaseLinks')->table($none))
            ->mountAction(TestAction::make('openPurchaseLinks')->table($two))
            ->assertMountedActionModalSee(['Store A', 'Store B']);

        Livewire::test(OrderLists::class)
            ->assertSee('https://example.com/one')
            ->mountAction(TestAction::make('openPurchaseLinks')->table("supply:{$two->id}"))
            ->assertMountedActionModalSee(['Store A', 'Store B']);
    }

    public function test_files_and_links_are_added_renamed_and_deleted(): void
    {
        $supply = Supply::factory()->create();
        $list = $this->attachments($supply);

        $list->callAction(TestAction::make('addFiles')->table(), ['files' => [
            UploadedFile::fake()->create('Datasheet.pdf', 13000, 'application/pdf'),
            UploadedFile::fake()->create('Case.stl', 10),
        ]])->assertHasNoFormErrors();
        $list->callAction(TestAction::make('addLink')->table(), ['name' => 'Pinout', 'url' => 'https://example.com/pinout'])->assertHasNoFormErrors();

        $this->assertSame(['Case.stl', 'Datasheet.pdf', 'Pinout'], $supply->attachments()->orderBy('name')->pluck('name')->all());
        $this->assertSame('https://example.com/pinout', $supply->attachments()->firstWhere('name', 'Pinout')->link());

        $file = $supply->attachments()->firstWhere('name', 'Datasheet.pdf');
        $list->callAction(TestAction::make(EditAction::class)->table($file), ['name' => 'Manual'])->assertHasNoFormErrors();
        $this->assertSame('Manual.pdf', $file->refresh()->downloadName());

        $list->callAction(TestAction::make(DeleteAction::class)->table($file));
        $this->disk->assertMissing($file->file);

        // The other file goes away with the supply.
        $supply->delete();
        $this->assertSame(0, Attachment::count());
        $this->assertSame([], $this->disk->files(Attachment::FOLDER));
    }

    public function test_only_safe_files_open_in_the_browser(): void
    {
        $tool = Tool::factory()->create();
        $text = Attachment::factory()->for($tool)->file('Notes')->create(['name' => 'Notes.txt']);
        $page = Attachment::factory()->for($tool)->file('<!DOCTYPE html><html><script>alert(1)</script></html>', 'html')->create(['name' => 'Page.html']);
        $link = Attachment::factory()->for($tool)->create();

        $this->assertStringStartsWith('inline', $this->get($text->link())->assertOk()->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get($page->link())->assertOk()->headers->get('Content-Disposition'));
        $this->get(route('filament.admin.attachment', $link))->assertNotFound();
    }

    public function test_images_and_files_are_only_for_people_who_are_logged_in(): void
    {
        $tool = Tool::factory()->create(['image' => ItemImage::store(imagecreatetruecolor(10, 10))]);
        $file = Attachment::factory()->for($tool)->file()->create();
        $location = Location::factory()->create();
        $tool->locations()->attach($location);

        $this->get($tool->imageUrl())->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get("/locations/{$location->id}")->assertSee($tool->imageUrl());

        auth()->logout();
        $this->get($tool->imageUrl())->assertRedirect('/login');
        $this->get($file->link())->assertRedirect('/login');
    }

    private function edit(Tool|Supply $item): Testable
    {
        return Livewire::test($item instanceof Tool ? EditTool::class : EditSupply::class, ['record' => $item->id]);
    }

    private function attachments(Supply $supply): Testable
    {
        return Livewire::test(AttachmentsRelationManager::class, ['ownerRecord' => $supply, 'pageClass' => EditSupply::class]);
    }

    private function download(Testable $page, string $url): Testable
    {
        return $page->callAction(TestAction::make('imageFromUrl')->schemaComponent('image'), ['url' => $url]);
    }

    private function png(int $width, int $height): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));

        return ob_get_clean();
    }
}
