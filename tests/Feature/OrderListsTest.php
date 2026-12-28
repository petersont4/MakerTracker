<?php

namespace Tests\Feature;

use App\Enums\Unit;
use App\Exceptions\ProjectIsComplete;
use App\Filament\Pages\OrderLists;
use App\Filament\Resources\Orders\ItemsRelationManager;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Projects\NeededRelationManager;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\SuppliesRelationManager;
use App\Filament\Resources\Spools\Pages\ViewSpool;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Stock\StockRelationManager;
use App\Models\Location;
use App\Models\NeededSupply;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PackageType;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Purchase;
use App\Models\Supply;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class OrderListsTest extends TestCase
{
    use RefreshDatabase;

    private Location $drawer;

    private Project $lamp;

    private Project $sign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->drawer = Location::factory()->bin()->create(['name' => 'Drawer']);
        $status = ProjectStatus::query()->where('name', 'In progress')->sole();
        $this->lamp = Project::factory()->for($status, 'status')->create(['name' => 'Lamp']);
        $this->sign = Project::factory()->for($status, 'status')->create(['name' => 'Sign']);
    }

    /** @param  array<string, mixed>  $details */
    private function supply(float $inStock = 0, array $details = []): Supply
    {
        $supply = Supply::factory()->create($details);

        if (! $supply->hasSpools()) {
            $supply->locations()->attach($this->drawer);
        }

        if ($inStock > 0) {
            Purchase::factory()->for($supply)->create(['packages' => 1, 'package_size' => $inStock, 'package_cost' => 1]);
        }

        return $supply->fresh();
    }

    /** @return array{float, float, float} What is set aside, on order and to order. */
    private function needed(Supply $supply, ?Project $project = null): array
    {
        $needed = NeededSupply::query()->whereBelongsTo($supply)->whereBelongsTo($project ?? $this->lamp)->first();

        return $needed === null ? [0.0, 0.0, 0.0] : [$needed->set_aside, $needed->onOrder(), $needed->to_order];
    }

    private function item(Supply $supply, float $packages, float $size = 1, Project ...$projects): OrderItem
    {
        $item = OrderItem::factory()->for(Order::factory())->create(['supply_id' => $supply->id, 'packages' => $packages, 'package_size' => $size, 'package_cost' => 1]);
        $item->orderFor($supply->neededSupplies()->whereIn('project_id', array_column($projects, 'id'))->pluck('id')->all());

        return $item->fresh();
    }

    private function receive(OrderItem $item, float $packages): Purchase
    {
        return $item->order->fresh()->receive([['order_item_id' => $item->id, 'packages' => $packages, 'location_id' => null]])->sole();
    }

    private function complete(Project $project, string $status = 'Complete'): void
    {
        $project->fresh()->update(['project_status_id' => ProjectStatus::query()->where('name', $status)->sole()->id]);
    }

    /** @param  class-string  $manager */
    private function tab(string $manager, ?Project $project = null): Testable
    {
        return Livewire::test($manager, ['ownerRecord' => ($project ?? $this->lamp)->fresh(), 'pageClass' => EditProject::class]);
    }

    public function test_a_project_lists_only_what_it_is_short_of(): void
    {
        $supply = $this->supply(3);

        $this->tab(NeededRelationManager::class)
            ->mountAction(TestAction::make('addNeeded')->table())
            ->fillForm(['supply_id' => $supply->id])
            ->fillForm(['quantity' => 5])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Supply added')
            ->assertSee('Set aside');
        $this->assertSame([3.0, 0.0, 2.0], $this->needed($supply));

        // Nothing is left for the next one.
        $supply->addNeeded($this->sign, 1);
        $this->assertSame([0.0, 0.0, 1.0], $this->needed($supply, $this->sign));

        // Adding it again adds to it, and editing sets the total.
        $supply->addNeeded($this->lamp, 1);
        $this->assertSame([3.0, 0.0, 3.0], $this->needed($supply));
        $needed = $supply->neededSupplies()->whereBelongsTo($this->lamp)->sole();
        $this->tab(NeededRelationManager::class)
            ->mountAction(TestAction::make('edit')->table($needed))
            ->fillForm(['quantity' => 2])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame([2.0, 0.0, 0.0], $this->needed($supply));
        $this->assertSame([1.0, 0.0, 0.0], $this->needed($supply, $this->sign));

        $this->tab(NeededRelationManager::class)->callAction(TestAction::make('remove')->table($needed));
        $this->assertSame([0.0, 0.0, 0.0], $this->needed($supply));
        Livewire::test(EditSupply::class, ['record' => $supply->id])->assertSee('3 pcs in stock, 1 pc set aside');
    }

    public function test_the_page_has_the_general_list_and_those_of_projects(): void
    {
        $low = $this->supply(4, ['name' => 'Screw', 'minimum_stock' => 10]);
        $this->supply(10, ['name' => 'Nut', 'minimum_stock' => 10]);
        $short = $this->supply(0, ['name' => 'Fuse']);
        $short->addNeeded($this->lamp, 2);
        $short->addNeeded($this->sign, 3);

        Livewire::test(OrderLists::class)
            ->assertSee(['Screw', '6 pcs', 'General', 'Fuse', 'Lamp', '2 pcs', 'Sign', '3 pcs'])
            ->assertDontSee('Nut')
            ->searchTable('scr')
            ->assertSee('Screw')
            ->assertDontSee('Fuse');
        Livewire::test(OrderLists::class)
            ->filterTable('list', [$this->sign->id])
            ->assertSee('3 pcs')
            ->assertDontSee('Screw')
            ->assertDontSee('2 pcs');

        // What is on order for the stock counts, and what is on order for a project doesn't.
        $this->item($low, 2);
        $this->assertSame(4.0, $low->fresh()->shortOfMinimum());
        $low->addNeeded($this->lamp, 7);
        $this->item($low, 3, 1, $this->lamp);
        $this->assertSame(4.0, $low->fresh()->shortOfMinimum());

        $this->complete($this->lamp);
        Livewire::test(OrderLists::class)->assertDontSee('Lamp')->assertSee('Sign');
        $this->get(OrderLists::getUrl())->assertOk();
    }

    public function test_checked_lines_become_one_order(): void
    {
        $screw = $this->supply(4, ['name' => 'Screw', 'minimum_stock' => 10]);
        $screw->update(['package_type_id' => PackageType::query()->where('name', 'pack')->value('id')]);
        $screw->purchases()->sole()->update(['package_size' => 100, 'packages' => 1]);
        $screw->shrink(96, $this->drawer->id, 'Lost');
        $screw->addNeeded($this->lamp, 12);
        $fuse = $this->supply(0, ['name' => 'Fuse']);
        $fuse->addNeeded($this->lamp, 2);
        $fuse->addNeeded($this->sign, 3);
        $keys = ["supply:{$screw->id}", ...array_map(fn (array $of) => 'needed:'.$of[0]->neededSupplies()->whereBelongsTo($of[1])->sole()->id, [[$fuse, $this->lamp], [$screw, $this->lamp], [$fuse, $this->sign]])];

        Livewire::test(OrderLists::class)
            ->selectTableRecords($keys)
            ->callAction(TestAction::make('createOrder')->table()->bulk())
            ->assertRedirect(CreateOrder::getUrl(['list' => $keys]));
        $this->tab(NeededRelationManager::class)
            ->selectTableRecords([NeededSupply::query()->whereBelongsTo($fuse)->whereBelongsTo($this->lamp)->sole()->id])
            ->callAction(TestAction::make('createOrder')->table()->bulk())
            ->assertRedirect();

        $form = Livewire::withQueryParams(['list' => $keys])->test(CreateOrder::class);
        $items = array_values($form->get('data.items'));
        // 6 for the minimum and 8 for the lamp fit in one pack.
        $this->assertSame([1, 5], array_map(fn (array $item) => (int) $item['packages'], $items));
        $this->assertSame(100, (int) $items[0]['package_size']);

        $form->set('data.store', 'Corner shop')->call('create')->assertHasNoFormErrors();

        $this->assertSame([4.0, 8.0, 0.0], $this->needed($screw));
        $this->assertSame([0.0, 2.0, 0.0], $this->needed($fuse));
        $this->assertSame([0.0, 3.0, 0.0], $this->needed($fuse, $this->sign));
        Livewire::test(OrderLists::class)->assertSee('Nothing to order');

        // Keys that nothing belongs to are ignored.
        Livewire::withQueryParams(['list' => ['needed:999', ['x'], 'nonsense']])->test(CreateOrder::class)->assertOk();
    }

    public function test_what_arrives_is_set_aside_for_its_projects(): void
    {
        $supply = $this->supply();
        $supply->addNeeded($this->lamp, 8);
        $supply->addNeeded($this->sign, 5);
        // The lamp isn't on this order.
        $item = $this->item($supply, 2, 3, $this->sign);

        $first = $this->receive($item, 1);
        $this->assertSame([3.0, 2.0, 0.0], $this->needed($supply, $this->sign));
        $this->receive($item, 1);
        // One was left over, so the lamp got it.
        $this->assertSame([5.0, 0.0, 0.0], $this->needed($supply, $this->sign));
        $this->assertSame([1.0, 0.0, 7.0], $this->needed($supply));

        // Taking it back puts it on order again.
        $first->fresh()->delete();
        $this->assertSame(3.0, $supply->fresh()->totalStock());
        $this->assertSame([2.0, 3.0, 0.0], $this->needed($supply, $this->sign));
        $this->assertSame([1.0, 0.0, 7.0], $this->needed($supply));
    }

    public function test_canceling_asks_whether_it_goes_back_on_the_order_list(): void
    {
        $supply = $this->supply();
        $supply->addNeeded($this->lamp, 8);
        $item = $this->item($supply, 10, 1, $this->lamp);
        $items = fn () => Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $item->order->fresh(), 'pageClass' => EditOrder::class]);

        // The other 8 are enough.
        $items()->assertSee('For Lamp')->callAction(TestAction::make('cancelItem')->table($item), ['packages' => 2, 'put_back' => true]);
        $this->assertSame([0.0, 8.0, 0.0], $this->needed($supply));
        $items()->callAction(TestAction::make('cancelItem')->table($item), ['packages' => 3, 'put_back' => true]);
        $this->assertSame([0.0, 5.0, 3.0], $this->needed($supply));
        $items()->callAction(TestAction::make('undoCancel')->table($item));
        $this->assertSame([0.0, 8.0, 0.0], $this->needed($supply));

        Livewire::test(EditOrder::class, ['record' => $item->order_id])
            ->mountAction('cancelOrder')
            ->assertFormFieldVisible('put_back')
            ->fillForm(['put_back' => false])
            ->callMountedAction();
        $this->assertSame([0.0, 0.0, 0.0], $this->needed($supply));

        // Without a project there is nothing to ask.
        Livewire::test(EditOrder::class, ['record' => $this->item($supply, 1)->order_id])
            ->mountAction('cancelOrder')
            ->assertFormFieldHidden('put_back');
    }

    public function test_changing_or_deleting_an_order_updates_the_lists(): void
    {
        $supply = $this->supply();
        $supply->addNeeded($this->lamp, 5);
        $item = $this->item($supply, 5, 1, $this->lamp);
        $manager = Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $item->order, 'pageClass' => EditOrder::class]);

        $manager->callAction(TestAction::make('edit')->table($item), ['packages' => 3])->assertHasNoFormErrors();
        $this->assertSame([0.0, 3.0, 2.0], $this->needed($supply));

        // The projects that need it are chosen when it is added to an order.
        $manager->mountAction(TestAction::make('create')->table())
            ->fillForm(['item' => "supply:{$supply->id}"])
            ->fillForm(['packages' => 2])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame([0.0, 5.0, 0.0], $this->needed($supply));

        $manager->callAction(TestAction::make('edit')->table($item), ['needed' => []])->assertHasNoFormErrors();
        $this->assertSame([0.0, 2.0, 3.0], $this->needed($supply));

        $item->order->fresh()->delete();
        $this->assertSame([0.0, 0.0, 5.0], $this->needed($supply));
    }

    public function test_using_what_was_set_aside_counts_as_used(): void
    {
        $supply = $this->supply(4);
        $supply->addNeeded($this->lamp, 6);

        $supply->useStock(3, $this->drawer->id, $this->lamp);
        $this->assertSame([1.0, 0.0, 2.0], $this->needed($supply));

        $use = $this->lamp->uses()->sole();
        $supply->fresh()->changeUse($use, 2, null, null);
        $this->assertSame([2.0, 0.0, 2.0], $this->needed($supply));

        $supply->fresh()->undoStockChange($this->lamp->uses()->sole());
        $this->assertSame([4.0, 0.0, 2.0], $this->needed($supply));
    }

    public function test_using_what_is_set_aside_for_another_project_asks_first(): void
    {
        $supply = $this->supply(5);
        $supply->addNeeded($this->lamp, 4);

        $add = fn (array $data) => $this->tab(SuppliesRelationManager::class, $this->sign)
            ->mountAction(TestAction::make('addSupply')->table())
            ->fillForm(['supply_id' => $supply->id])
            ->fillForm($data);

        $add(['quantity' => 1])->assertFormFieldHidden('use_anyway');
        // More than there is gets its own message.
        $add(['quantity' => 6])->assertFormFieldHidden('use_anyway');
        $add(['quantity' => 3])->assertMountedActionModalSee('2 pcs set aside for Lamp.')->callMountedAction()->assertHasFormErrors(['use_anyway']);
        $this->assertSame(5.0, $supply->fresh()->totalStock());

        $add(['quantity' => 3, 'use_anyway' => true])->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame([2.0, 0.0, 2.0], $this->needed($supply));
        $use = $this->sign->uses()->sole();

        // Only what is missing on top of that is asked about.
        $this->tab(SuppliesRelationManager::class, $this->sign)
            ->mountAction(TestAction::make('edit')->table($use))
            ->fillForm(['quantity' => 2])
            ->assertFormFieldHidden('use_anyway')
            ->fillForm(['quantity' => 4])
            ->assertMountedActionModalSee('1 pc set aside for Lamp.');

        // Removing it gives it back.
        $this->tab(SuppliesRelationManager::class, $this->sign)->callAction(TestAction::make('remove')->table($use));
        $this->assertSame([4.0, 0.0, 0.0], $this->needed($supply));

        // The project it is for doesn't have to ask.
        $this->tab(SuppliesRelationManager::class)
            ->mountAction(TestAction::make('addSupply')->table())
            ->fillForm(['supply_id' => $supply->id])
            ->fillForm(['quantity' => 5])
            ->assertFormFieldHidden('use_anyway');
    }

    public function test_the_use_buttons_of_supplies_and_spools_ask_too(): void
    {
        $pieces = $this->supply(5);
        $pieces->addNeeded($this->lamp, 5);
        Livewire::test(StockRelationManager::class, ['ownerRecord' => $pieces->fresh(), 'pageClass' => EditSupply::class])
            ->mountAction(TestAction::make('use')->table((string) $this->drawer->id))
            ->fillForm(['quantity' => 1, 'project_id' => $this->sign->id])
            ->assertMountedActionModalSee('1 pc set aside for Lamp.')
            ->callMountedAction()
            ->assertHasFormErrors(['use_anyway'])
            ->fillForm(['use_anyway' => true])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame([4.0, 0.0, 1.0], $this->needed($pieces));

        $wire = $this->supply(100, ['unit' => Unit::Feet]);
        $wire->addNeeded($this->lamp, 90);
        Livewire::test(ViewSpool::class, ['record' => $wire->spools()->sole()->id])
            ->mountAction('use')
            ->fillForm(['quantity' => 25, 'project_id' => $this->sign->id])
            ->assertMountedActionModalSee('15 ft set aside for Lamp.')
            ->fillForm(['use_anyway' => true])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame([75.0, 0.0, 15.0], $this->needed($wire));
    }

    public function test_the_last_project_misses_out_first_and_new_stock_goes_to_the_first(): void
    {
        $supply = $this->supply(6);
        $supply->addNeeded($this->lamp, 3);
        $supply->addNeeded($this->sign, 3);

        $supply->shrink(4, $this->drawer->id, 'Lost');
        $this->assertSame([2.0, 0.0, 1.0], $this->needed($supply));
        $this->assertSame([0.0, 0.0, 3.0], $this->needed($supply, $this->sign));
        $this->assertSame('3 pcs back on the order list of Sign. 1 pc back on the order list of Lamp.', $supply->describeBackOnOrderLists());

        $supply->countStock(4, $this->drawer->id);
        $this->assertSame([3.0, 0.0, 0.0], $this->needed($supply));
        $this->assertSame([1.0, 0.0, 2.0], $this->needed($supply, $this->sign));
    }

    public function test_nothing_is_set_aside_for_a_complete_or_deleted_project(): void
    {
        $supply = $this->supply(3);
        $supply->addNeeded($this->lamp, 3);
        $supply->addNeeded($this->sign, 3);

        $this->complete($this->lamp);
        $this->assertSame([3.0, 0.0, 0.0], $this->needed($supply, $this->sign));
        $this->tab(NeededRelationManager::class)->assertActionHidden(TestAction::make('addNeeded')->table());
        $this->assertThrows(fn () => $supply->addNeeded($this->lamp, 1), ProjectIsComplete::class);

        // It was the first one to need it.
        $this->complete($this->lamp, 'In progress');
        $this->assertSame([3.0, 0.0, 0.0], $this->needed($supply));
        $this->assertSame([0.0, 0.0, 3.0], $this->needed($supply, $this->sign));

        $this->lamp->fresh()->delete();
        $this->assertSame([3.0, 0.0, 0.0], $this->needed($supply, $this->sign));
    }
}
