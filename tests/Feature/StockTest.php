<?php

namespace Tests\Feature;

use App\Enums\StockChangeType;
use App\Enums\Unit;
use App\Exceptions\NotEnoughStock;
use App\Filament\Purchases\PurchasesRelationManager;
use App\Filament\Resources\Supplies\Pages\CreateSupply;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Resources\Supplies\Pages\ListSupplies;
use App\Filament\Stock\StockActions;
use App\Filament\Stock\StockHistoryRelationManager;
use App\Filament\Stock\StockRelationManager;
use App\Models\Location;
use App\Models\Purchase;
use App\Models\StockChange;
use App\Models\Supply;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Location $drawer;

    private Location $tote;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->user = User::factory()->create());
        $this->drawer = Location::factory()->bin()->create(['name' => 'Drawer']);
        $this->tote = Location::factory()->bin()->create(['name' => 'Tote']);
    }

    private function supply(int $locations = 2): Supply
    {
        $supply = Supply::factory()->create();
        $supply->locations()->attach(array_slice([$this->drawer->id, $this->tote->id], 0, $locations));

        return $supply;
    }

    private function buy(Supply $supply, float $quantity, ?float $cost = 1): Purchase
    {
        return Purchase::factory()->for($supply)->create(['packages' => $quantity, 'package_cost' => $cost]);
    }

    /** @param  class-string  $manager */
    private function tab(string $manager, Supply $supply): Testable
    {
        return Livewire::test($manager, ['ownerRecord' => $supply->fresh(), 'pageClass' => EditSupply::class]);
    }

    /** @param  array{0: float, 1: float, 2: float}  $expected  In the drawer, in the tote and without a location. */
    private function assertStock(array $expected, Supply $supply): void
    {
        $supply = $supply->fresh();
        $this->assertSame($expected, [$supply->stockAt($this->drawer->id), $supply->stockAt($this->tote->id), $supply->stockAt(null)]);
    }

    public function test_a_purchase_goes_to_the_only_location_or_to_none(): void
    {
        $this->buy($one = $this->supply(1), 100);
        $this->buy($two = $this->supply(2), 100);

        $this->assertStock([100.0, 0.0, 0.0], $one);
        $this->assertStock([0.0, 0.0, 100.0], $two);
    }

    public function test_stock_is_counted_per_location(): void
    {
        $this->buy($supply = $this->supply(), 200);

        // The first counts divide what was bought, so nothing is found or lost.
        $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('count')->table((string) $this->drawer->id), ['quantity' => 150])
            ->assertHasNoFormErrors()
            ->assertDispatched(StockActions::CHANGED)
            ->callAction(TestAction::make('count')->table((string) $this->tote->id), ['quantity' => 60])
            ->assertHasNoFormErrors();
        $this->assertStock([150.0, 60.0, 0.0], $supply);
        $found = $supply->stockChanges()->where('type', StockChangeType::Found)->sole();
        $this->assertSame([10.0, 0.0], [$found->quantity, $found->cost()]);

        $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('count')->table((string) $this->drawer->id), ['quantity' => 148, 'reason' => 'Lost']);
        $this->assertStock([148.0, 60.0, 0.0], $supply);
        $shrink = $supply->stockChanges()->where('type', StockChangeType::Shrink)->sole();
        $this->assertSame([-2.0, 2.0, $this->user->id], [$shrink->quantity, $shrink->cost(), $shrink->user_id]);

        $changes = StockChange::count();
        $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('count')->table((string) $this->drawer->id), ['quantity' => 148])
            ->assertNotified('Count saved');
        $this->assertSame($changes, StockChange::count());
    }

    public function test_a_lower_count_needs_a_reason(): void
    {
        $this->buy($supply = $this->supply(1), 10);
        $count = fn (int $counted, ?string $reason) => $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('count')->table((string) $this->drawer->id), ['quantity' => $counted, 'reason' => $reason]);

        $count(8, null)->assertHasFormErrors(['reason' => 'required']);
        $this->assertStock([10.0, 0.0, 0.0], $supply);

        $count(8, 'Broken')->assertHasNoFormErrors();
        $this->assertSame('Broken', $supply->stockChanges()->latest('id')->value('reason'));

        $count(8, null)->assertHasNoFormErrors();
        $count(9, null)->assertHasNoFormErrors();
        $this->assertStock([9.0, 0.0, 0.0], $supply);

        Livewire::test(ListSupplies::class)
            ->callAction(TestAction::make('count')->table($supply), ['quantity' => 1])
            ->assertHasFormErrors(['reason' => 'required']);
    }

    public function test_shrink_needs_a_reason(): void
    {
        $this->buy($supply = $this->supply(1), 10);

        $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('shrink')->table((string) $this->drawer->id), ['quantity' => 1])
            ->assertHasFormErrors(['reason' => 'required']);
        $this->assertStock([10.0, 0.0, 0.0], $supply);
    }

    public function test_the_stock_tab_shows_the_new_numbers_right_away(): void
    {
        $this->buy($supply = $this->supply(), 10);
        $key = (string) $this->drawer->id;

        $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('count')->table($key), ['quantity' => 9, 'reason' => 'Lost'])
            ->assertTableColumnStateSet('quantity', '9 pcs', $key)
            ->callAction(TestAction::make('shrink')->table($key), ['quantity' => 2, 'reason' => 'Lost'])
            ->assertTableColumnStateSet('quantity', '7 pcs', $key)
            ->callAction(TestAction::make('move')->table($key), ['quantity' => 3, 'to' => (string) $this->tote->id])
            ->assertTableColumnStateSet('quantity', '4 pcs', $key)
            ->assertTableColumnStateSet('quantity', '3 pcs', (string) $this->tote->id);
    }

    public function test_shrink_takes_the_highest_cost_first(): void
    {
        $supply = $this->supply(1);
        $cheap = $this->buy($supply, 10, 1);
        $unknown = $this->buy($supply, 10, null);
        $expensive = $this->buy($supply, 10, 3);
        $supply->countStock(35, $this->drawer->id);

        $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('shrink')->table((string) $this->drawer->id), ['quantity' => 32, 'reason' => 'Lost'])
            ->assertHasNoFormErrors();

        $shrinks = $supply->stockChanges()->where('type', StockChangeType::Shrink)->orderBy('id')->get();
        $this->assertSame([[$expensive->id, -10.0], [$unknown->id, -10.0], [$cheap->id, -10.0], [null, -2.0]], $shrinks->map(fn ($change) => [$change->purchase_id, $change->quantity])->all());
        $this->assertSame([30.0, 30.0, 10.0, 0.0], $shrinks->map->cost()->all());
        $this->assertStock([3.0, 0.0, 0.0], $supply);
    }

    public function test_the_cost_is_unknown_when_no_purchase_has_one(): void
    {
        $this->buy($supply = $this->supply(1), 10, null);
        $supply->shrink(1, $this->drawer->id);

        $this->assertNull($supply->stockChanges()->where('type', StockChangeType::Shrink)->sole()->cost());
    }

    public function test_a_count_is_offered_when_there_is_not_enough(): void
    {
        $this->buy($supply = $this->supply(1), 5);

        $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('shrink')->table((string) $this->drawer->id), ['quantity' => 8, 'reason' => 'Lost'])
            ->assertNotified('Not saved')
            ->dispatch(StockActions::COUNT_INSTEAD, location: (string) $this->drawer->id)
            ->fillForm(['quantity' => 9])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertStock([9.0, 0.0, 0.0], $supply);
    }

    public function test_no_more_goes_out_than_there_is(): void
    {
        $this->buy($supply = $this->supply(), 10);
        $supply->moveStock(4, null, $this->drawer->id);

        foreach (['shrink' => ['reason' => 'Lost'], 'move' => ['to' => (string) $this->tote->id]] as $action => $data) {
            $this->tab(StockRelationManager::class, $supply)
                ->callAction(TestAction::make($action)->table((string) $this->drawer->id), ['quantity' => 5] + $data)
                ->assertNotified('Not saved')
                ->fillForm(['quantity' => 0])
                ->callMountedAction()
                ->assertHasFormErrors(['quantity' => 'gt']);
        }

        $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('shrink')->table((string) $this->drawer->id), ['quantity' => 1.5, 'reason' => 'Lost'])
            ->assertHasFormErrors(['quantity' => 'integer']);
        $this->assertStock([4.0, 0.0, 6.0], $supply);
    }

    public function test_stock_moves_to_a_new_location_and_the_form_keeps_it(): void
    {
        $this->buy($supply = $this->supply(1), 10);
        $page = Livewire::test(EditSupply::class, ['record' => $supply->id])->assertSee('10 pcs in stock');

        $this->tab(StockRelationManager::class, $supply)
            ->callAction(TestAction::make('move')->table((string) $this->drawer->id), ['quantity' => 4, 'to' => (string) $this->tote->id])
            ->assertHasNoFormErrors();
        $this->assertStock([6.0, 4.0, 0.0], $supply);

        $page->dispatch(StockActions::CHANGED)->call('save')->assertHasNoFormErrors();
        $this->assertCount(2, $supply->fresh()->locations);
    }

    public function test_a_location_with_stock_is_not_taken_off_the_supply(): void
    {
        $this->buy($supply = $this->supply(1), 10);

        Livewire::test(EditSupply::class, ['record' => $supply->id])
            ->fillForm(['locations' => []])
            ->call('save')
            ->assertHasFormErrors(['locations'])
            ->assertSee('Drawer still has 10 pcs.');
        $this->assertCount(1, $supply->fresh()->locations);
    }

    public function test_deleting_a_location_keeps_its_stock(): void
    {
        $this->buy($supply = $this->supply(1), 10);

        $this->assertTrue($this->drawer->parent->hasStock());
        $this->drawer->parent->delete();

        $this->assertStock([0.0, 0.0, 10.0], $supply);
    }

    public function test_changes_are_undone_unless_later_ones_need_them(): void
    {
        $this->buy($supply = $this->supply(), 10);
        $supply->countStock(12, $this->drawer->id);
        $counted = $supply->stockChanges()->where('type', StockChangeType::Found)->sole();
        $supply->shrink(5, $this->drawer->id);
        $shrink = $supply->stockChanges()->where('type', StockChangeType::Shrink)->sole();
        $purchase = $supply->stockChanges()->where('type', StockChangeType::Purchase)->sole();

        $this->tab(StockHistoryRelationManager::class, $supply)
            ->assertActionHidden(TestAction::make('undo')->table($purchase))
            ->callAction(TestAction::make('undo')->table($counted))
            ->assertNotified('Not saved');
        $this->assertStock([7.0, 0.0, 0.0], $supply);

        $this->tab(StockHistoryRelationManager::class, $supply)->callAction(TestAction::make('undo')->table($shrink));
        $this->assertStock([12.0, 0.0, 0.0], $supply);

        // The count both moved and found some, which go back together.
        $this->tab(StockHistoryRelationManager::class, $supply)->callAction(TestAction::make('undo')->table($counted));
        $this->assertStock([0.0, 0.0, 10.0], $supply);
    }

    public function test_changing_a_purchase_changes_the_stock(): void
    {
        $purchase = $this->buy($supply = $this->supply(), 10);
        $supply->moveStock(10, null, $this->drawer->id);

        $edit = fn (int $quantity) => $this->tab(PurchasesRelationManager::class, $supply)
            ->callAction(TestAction::make(EditAction::class)->table($purchase), ['packages' => $quantity]);

        $edit(12);
        $this->assertStock([10.0, 0.0, 2.0], $supply);
        $edit(8);
        $this->assertStock([8.0, 0.0, 0.0], $supply);

        $supply->shrink(5, $this->drawer->id);
        $edit(4)->assertNotified('Not saved');
        $this->assertSame(8.0, $purchase->fresh()->packages);
        $this->tab(PurchasesRelationManager::class, $supply)
            ->callAction(TestAction::make(DeleteAction::class)->table($purchase))
            ->assertNotified('Not saved');
        $this->assertStock([3.0, 0.0, 0.0], $supply);

        $supply->undoStockChange($supply->stockChanges()->where('type', StockChangeType::Shrink)->sole());
        $this->tab(PurchasesRelationManager::class, $supply)->callAction(TestAction::make(DeleteAction::class)->table($purchase));
        $this->assertStock([0.0, 0.0, 0.0], $supply);
        $this->assertSame(0, Purchase::count());
    }

    public function test_a_purchase_is_added_to_a_chosen_location(): void
    {
        $supply = $this->supply(1);

        $this->tab(PurchasesRelationManager::class, $supply)
            ->mountAction(TestAction::make(CreateAction::class)->table())
            ->assertSchemaStateSet(['location_id' => $this->drawer->id])
            ->fillForm(['packages' => 5, 'location_id' => $this->tote->id])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertStock([0.0, 5.0, 0.0], $supply);
        $this->assertCount(2, $supply->fresh()->locations);
    }

    public function test_the_first_purchase_goes_to_a_location_of_the_new_supply(): void
    {
        Livewire::test(CreateSupply::class)
            ->fillForm(['name' => 'One', 'locations' => [$this->drawer->id], 'purchase' => ['packages' => 5]])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertStock([5.0, 0.0, 0.0], Supply::query()->where('name', 'One')->sole());

        Livewire::test(CreateSupply::class)
            ->fillForm(['name' => 'Two', 'locations' => [$this->drawer->id, $this->tote->id]])
            ->fillForm(['purchase' => ['packages' => 5, 'location_id' => $this->tote->id]])
            ->call('create')
            ->assertHasNoFormErrors();
        $two = Supply::query()->where('name', 'Two')->sole();
        $this->assertStock([0.0, 5.0, 0.0], $two);
        $this->assertCount(2, $two->locations);
    }

    public function test_low_supplies_are_marked_and_filtered(): void
    {
        $low = $this->supply(1);
        $low->update(['minimum_stock' => 20]);
        $this->buy($low, 19);
        $enough = $this->supply(1);
        $enough->update(['minimum_stock' => 20]);
        $this->buy($enough, 20);
        $empty = Supply::factory()->create(['minimum_stock' => 1]);
        $noMinimum = Supply::factory()->create();

        Livewire::test(ListSupplies::class)
            ->assertSee('Low, minimum 20 pcs')
            ->filterTable('low')
            ->assertCanSeeTableRecords([$low, $empty])
            ->assertCanNotSeeTableRecords([$enough, $noMinimum]);
    }

    public function test_a_supply_is_counted_from_the_list(): void
    {
        $supply = $this->supply(1);

        Livewire::test(ListSupplies::class)
            ->mountAction(TestAction::make('count')->table($supply))
            ->assertSchemaStateSet(['location' => $this->drawer->id])
            ->fillForm(['quantity' => 7])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertTableColumnStateSet('stock_changes_sum_quantity', '7 pcs', $supply);

        $this->assertStock([7.0, 0.0, 0.0], $supply);
    }

    public function test_measured_supplies_keep_their_decimals(): void
    {
        $supply = Supply::factory()->create(['unit' => Unit::Feet]);
        $this->buy($supply, 0.3);
        $roll = $supply->spools()->sole();
        $supply->useFromSpool($roll, 0.1);
        $supply->useFromSpool($roll, 0.2);

        $this->assertSame(0.0, $supply->totalStock());
        $this->expectException(NotEnoughStock::class);
        $supply->useFromSpool($roll, 0.001);
    }

    public function test_the_pages_open(): void
    {
        $this->buy($supply = $this->supply(), 10);
        $supply->countStock(4, $this->drawer->id);

        $this->get("/supplies/{$supply->id}/edit")->assertOk()->assertSee('10 pcs in stock');
        $this->get("/locations/{$this->drawer->id}")->assertOk()->assertSee('4 pcs');
        $this->tab(StockRelationManager::class, $supply)->assertSee('No location')->assertSee('6 pcs');
        $this->tab(StockHistoryRelationManager::class, $supply)->assertSee('+4 pcs')->assertSee('-4 pcs');
    }
}
