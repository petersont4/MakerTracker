<?php

namespace Tests\Feature;

use App\Enums\LocationType;
use App\Filament\Pages\LocationMap;
use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Filament\Resources\Locations\Pages\ViewLocation;
use App\Filament\Resources\Supplies\Pages\CreateSupply;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Resources\Supplies\Pages\ListSupplies;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Filament\Resources\Tools\Pages\CreateTool;
use App\Filament\Resources\Tools\Pages\EditTool;
use App\Filament\Resources\Tools\Pages\ListTools;
use App\Models\Location;
use App\Models\Supply;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    private function page(Location $location): Testable
    {
        return Livewire::test(ViewLocation::class, ['record' => $location->id]);
    }

    public function test_a_board_is_added_and_its_page_opens(): void
    {
        Livewire::test(ListLocations::class)
            ->callAction('create', ['type' => 'board', 'name' => 'Drawer wall', 'color' => '#1d4ed8', 'grid_columns' => 40, 'grid_rows' => 30])
            ->assertHasNoFormErrors()
            ->assertRedirect('/locations/'.Location::sole()->id);

        $board = Location::sole();
        $this->assertSame([LocationType::Board, 'Drawer wall', 40, 30], [$board->type, $board->name, $board->grid_columns, $board->grid_rows]);
        $this->get("/locations/{$board->id}")->assertOk()->assertSee('40 columns, 30 rows');
    }

    public function test_shelving_is_added_down_to_the_bin(): void
    {
        Livewire::test(ListLocations::class)
            ->mountAction('create')
            ->fillForm(['type' => 'shelving'])
            ->assertSchemaStateSet(['name' => 'Shelving 1'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $shelving = Location::sole();
        $this->page($shelving)->callAction('create')->callAction('create')->assertHasNoFormErrors();
        $this->assertSame(['Shelf 1', 'Shelf 2'], $shelving->sortedChildren()->pluck('name')->all());

        $shelf = $shelving->sortedChildren()->last();
        $this->page($shelf)->callAction('create', ['name' => 'Wire Spools'])->assertHasNoFormErrors();

        $bin = Location::query()->where('type', LocationType::Bin)->sole();
        $this->assertSame('Shelving 1 > Shelf 2 > Wire Spools', $bin->fullName());
        $this->get("/locations/{$bin->id}")->assertOk();
    }

    public function test_a_place_without_a_grid_needs_a_label_nothing_else_has_there(): void
    {
        $shelf = Location::factory()->shelf()->create(['name' => 'Shelf 1']);

        $this->page($shelf->parent)->callAction('create', ['name' => 'Shelf 1'])->assertHasFormErrors(['name']);
        $this->page($shelf->parent)->callAction('create', ['name' => ''])->assertHasFormErrors(['name' => 'required']);

        // The same label is fine on other shelving.
        $this->page(Location::factory()->shelving()->create())->callAction('create', ['name' => 'Shelf 1'])->assertHasNoFormErrors();
    }

    public function test_clicking_the_map_fills_in_the_position(): void
    {
        $drawer = Location::factory()->drawer(1, 1, 4, 2)->create(['color' => '#facc15']);

        // The size and color come from the last drawer.
        $this->page($drawer->parent)
            ->mountAction('create', ['row' => 5, 'column' => 9])
            ->assertSchemaStateSet(['row' => 5, 'column' => 9, 'width' => 4, 'height' => 2, 'color' => '#facc15'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $new = Location::query()->latest('id')->first();
        $this->assertSame([$drawer->parent_id, LocationType::Drawer, 5, 9], [$new->parent_id, $new->type, $new->row, $new->column]);
        $this->assertSame('Row 5, Column 9', $new->label());
    }

    public function test_adding_another_moves_on_to_the_next_empty_spot(): void
    {
        $board = Location::factory()->create(['grid_columns' => 8, 'grid_rows' => 4]);

        $page = $this->page($board)
            ->mountAction('create')
            ->fillForm(['name' => 'One', 'row' => 1, 'column' => 1, 'width' => 4, 'height' => 2])
            ->callMountedAction(['another' => true])
            ->assertHasNoFormErrors()
            ->assertSchemaStateSet(['name' => null, 'row' => 1, 'column' => 5, 'width' => 4, 'height' => 2]);

        $page->callMountedAction(['another' => true])->assertHasNoFormErrors()->assertSchemaStateSet(['row' => 3, 'column' => 1]);
        $page->callMountedAction(['another' => true])->callMountedAction(['another' => true])->assertSchemaStateSet(['row' => null]);
        $this->assertSame(4, $board->children()->count());
    }

    public function test_two_drawers_cannot_be_in_the_same_spot(): void
    {
        $drawer = Location::factory()->drawer(3, 3, 4, 2)->create(['name' => 'M2']);
        $spot = ['width' => 2, 'height' => 2];

        $this->page($drawer->parent)
            ->callAction('create', ['row' => 4, 'column' => 6] + $spot)
            ->assertHasFormErrors(['row' => '"M2" is in the way. It starts at Row 3, Column 3, and is 4 wide and 2 high.']);

        // Right next to it and right under it are free.
        $this->page($drawer->parent)->callAction('create', ['row' => 3, 'column' => 7] + $spot)->assertHasNoFormErrors();
        $this->page($drawer->parent)->callAction('create', ['row' => 5, 'column' => 3] + $spot)->assertHasNoFormErrors();
    }

    public function test_a_drawer_stays_on_the_board(): void
    {
        $board = Location::factory()->create(['grid_columns' => 10, 'grid_rows' => 5]);

        $this->page($board)
            ->callAction('create', ['row' => 5, 'column' => 8, 'width' => 4, 'height' => 2])
            ->assertHasFormErrors(['width', 'height']);

        $this->page($board)
            ->callAction('create', ['row' => 4, 'column' => 7, 'width' => 4, 'height' => 2])
            ->assertHasNoFormErrors();
    }

    public function test_a_drawer_is_moved_and_changed(): void
    {
        $drawer = Location::factory()->drawer(1, 1, 4, 2)->create(['name' => 'M2']);
        $small = Location::factory()->create(['grid_columns' => 3, 'grid_rows' => 3]);
        $large = Location::factory()->create();

        $this->page($drawer)->callAction('edit', ['parent_id' => $small->id])->assertHasFormErrors(['width']);

        // One space over, which overlaps where it was itself.
        $this->page($drawer)
            ->callAction('edit', ['parent_id' => $large->id, 'name' => 'M2 screws', 'column' => 2, 'color' => '#262626'])
            ->assertHasNoFormErrors();

        $drawer->refresh();
        $this->assertSame([$large->id, 'M2 screws', 2, '#262626'], [$drawer->parent_id, $drawer->name, $drawer->column, $drawer->color]);
        $this->assertSame(LocationType::Drawer, $drawer->type);
    }

    public function test_a_place_only_moves_into_the_right_type_of_place(): void
    {
        $drawer = Location::factory()->drawer()->create();
        $shelf = Location::factory()->shelf()->create();

        $this->page($drawer)->callAction('edit', ['parent_id' => $shelf->id])->assertHasFormErrors(['parent_id']);
    }

    public function test_a_drawer_is_divided_into_compartments(): void
    {
        $drawer = Location::factory()->drawer()->create(['name' => 'M2']);
        $this->page($drawer)->assertActionHidden('create');

        $this->page($drawer)->callAction('edit', ['grid_columns' => 4])->assertHasFormErrors(['grid_rows']);
        $this->page($drawer)->callAction('edit', ['grid_columns' => 4, 'grid_rows' => 4])->assertHasNoFormErrors();
        $this->page($drawer)->callAction('create', ['name' => 'M2 Nut', 'row' => 4, 'column' => 4])->assertHasNoFormErrors();

        $compartment = Location::query()->where('type', LocationType::Compartment)->sole();
        $this->assertStringEndsWith(' > M2 > M2 Nut', $compartment->fullName());

        // Its page shows it in the drawer, and the drawer on the board.
        $this->get("/locations/{$compartment->id}")->assertOk()->assertSee('Location in M2')->assertSee("Location on {$drawer->parent->name}");
    }

    public function test_a_grid_cannot_get_smaller_than_what_is_on_it(): void
    {
        $compartment = Location::factory()->compartment(3, 4)->create();
        $drawer = $compartment->parent;

        $this->page($drawer)->callAction('edit', ['grid_rows' => 2])->assertHasFormErrors(['grid_rows']);
        $this->page($drawer)->callAction('edit', ['grid_columns' => null, 'grid_rows' => null])->assertHasFormErrors(['grid_columns', 'grid_rows']);
        $this->page($drawer)->callAction('edit', ['grid_rows' => 3])->assertHasNoFormErrors();

        $compartment->delete();
        $this->page($drawer)->callAction('edit', ['grid_columns' => null, 'grid_rows' => null])->assertHasNoFormErrors();
        $this->assertFalse($drawer->fresh()->hasGrid());
    }

    public function test_a_photo_is_only_shown_to_people_who_are_logged_in_and_goes_away_with_the_place(): void
    {
        $disk = Storage::disk(Location::PHOTO_DISK);
        $shelf = Location::factory()->shelf()->create();

        $this->page($shelf)->callAction('edit', ['photo' => UploadedFile::fake()->image('shelf.jpg')])->assertHasNoFormErrors();
        $first = $shelf->refresh()->photo;
        $disk->assertExists($first);
        $this->get("/locations/{$shelf->id}")->assertSee($first);

        // Removed first, the way the browser does it.
        $this->page($shelf)
            ->mountAction('edit')
            ->set('mountedActions.0.data.photo', [])
            ->fillForm(['photo' => UploadedFile::fake()->image('better.jpg')])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $second = $shelf->refresh()->photo;
        $disk->assertMissing($first)->assertExists($second);

        // Deleting the shelving takes the shelf and its photo along.
        $this->page($shelf->parent)->callAction('delete')->assertRedirect('/locations');
        $this->assertSame(0, Location::count());
        $disk->assertMissing($second);
    }

    public function test_the_list_starts_with_the_main_places_and_searches_everything(): void
    {
        $bin = Location::factory()->bin()->create(['name' => 'Batteries']);

        Livewire::test(ListLocations::class)
            ->assertCanSeeTableRecords([$bin->parent->parent])
            ->assertCanNotSeeTableRecords([$bin, $bin->parent])
            ->searchTable('batt')
            ->assertCanSeeTableRecords([$bin])
            ->searchTable('')
            ->filterTable('type', 'shelf')
            ->assertCanSeeTableRecords([$bin->parent]);
    }

    public function test_the_location_map_highlights_what_is_searched_for(): void
    {
        $compartment = Location::factory()->compartment()->create(['name' => 'M2 Nut']);
        $drawer = $compartment->parent;
        $other = Location::factory()->for($drawer->parent, 'parent')->drawer(10, 10)->create(['name' => 'Fuses']);
        $bin = Location::factory()->bin()->create(['name' => 'Nuts and bolts']);

        $this->get('/location-map')->assertOk()->assertSee('Fuses');

        $page = Livewire::test(LocationMap::class)
            ->assertViewHas('highlighted', [])
            ->set('find', 'nut')
            ->assertViewHas('highlighted', fn (array $ids) => in_array($drawer->id, $ids, true) && ! in_array($other->id, $ids, true))
            // A bin isn't on the wall, so it is only listed.
            ->assertSee($bin->fullName());

        $page->set('find', 'fuses')->assertViewHas('highlighted', [$other->id]);
        $page->set('find', 'nothing like this')->assertSee('Nothing found with this name.');
    }

    public function test_strangers_are_sent_to_the_login_page(): void
    {
        $board = Location::factory()->create();
        auth()->logout();

        foreach (['/location-map', '/locations', "/locations/{$board->id}"] as $page) {
            $this->get($page)->assertRedirect('/login');
        }
    }

    /** @return array<string, array{class-string<Tool|Supply>, class-string, class-string, class-string}> */
    public static function items(): array
    {
        return [
            'a tool' => [Tool::class, CreateTool::class, EditTool::class, ListTools::class],
            'a supply' => [Supply::class, CreateSupply::class, EditSupply::class, ListSupplies::class],
        ];
    }

    #[DataProvider('items')]
    public function test_the_locations_of_an_item_are_chosen_and_shown(string $model, string $createPage, string $editPage, string $listPage): void
    {
        $compartment = Location::factory()->compartment()->create(['name' => 'M2 Nut']);
        $drawer = $compartment->parent;
        $bin = Location::factory()->bin()->create(['name' => 'Batteries']);

        $fuses = Location::factory()->for($drawer->parent, 'parent')->drawer(10, 10)->create(['name' => 'Fuses']);

        // The map shows as soon as a place is chosen, before saving.
        Livewire::test($createPage)
            ->assertDontSee('Location on')
            ->fillForm(['name' => 'Hex nut', 'has_purchase' => false, 'locations' => [$compartment->id, $fuses->id, $bin->id]])
            ->assertSee("Location on {$drawer->parent->name}")
            ->call('create')
            ->assertHasNoFormErrors();

        $item = $model::sole();
        $this->assertEqualsCanonicalizing([$compartment->id, $fuses->id, $bin->id], $item->locations->modelKeys());
        Livewire::test($listPage)->assertSee($compartment->fullName())->assertSee($bin->fullName())->searchTable('Batteries')->assertCanSeeTableRecords([$item]);
        $this->get("/locations/{$compartment->id}")->assertSee('Hex nut');
        Livewire::test(LocationMap::class)->set('find', 'hex')->assertViewHas('highlighted', fn (array $ids) => array_diff([$drawer->id, $fuses->id], $ids) === [])->assertSee('Hex nut');

        Livewire::test($editPage, ['record' => $item->id])
            ->assertSchemaStateSet(fn (array $state) => $this->assertCount(3, $state['locations']))
            ->fillForm(['locations' => [$bin->id]])
            ->assertDontSee('Location on')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([$bin->id], $item->fresh()->locations->modelKeys());
    }

    public function test_deleting_a_place_keeps_what_was_in_it(): void
    {
        $bin = Location::factory()->bin()->create();
        $tool = Tool::factory()->hasAttached($bin)->create();
        $elsewhere = Location::factory()->bin()->create();
        $supply = Supply::factory()->hasAttached($bin)->hasAttached($elsewhere)->hasAttached($bin->parent)->create();

        $this->page($bin->parent)
            ->mountAction('delete')
            ->assertMountedActionModalSee('The location inside it is deleted too. 2 tools and supplies are stored there. They aren\'t deleted.')
            ->callMountedAction();

        $this->assertSame([], $tool->fresh()->locations->modelKeys());
        $this->assertSame([$elsewhere->id], $supply->fresh()->locations->modelKeys());
    }

    public function test_the_search_box_at_the_top_says_where_something_is(): void
    {
        $bin = Location::factory()->bin()->create();
        Supply::factory()->hasAttached($bin)->create(['name' => 'Coin cell']);

        $this->assertSame(['In stock' => '0 pcs', 'Locations' => $bin->fullName()], SupplyResource::getGlobalSearchResults('coin')->sole()->details);
    }
}
