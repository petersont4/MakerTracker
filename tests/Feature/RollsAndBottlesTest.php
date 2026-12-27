<?php

namespace Tests\Feature;

use App\Enums\StockChangeType;
use App\Enums\Unit;
use App\Filament\Purchases\PurchasesRelationManager;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Spools\Pages\ListSpools;
use App\Filament\Resources\Spools\Pages\ViewSpool;
use App\Filament\Resources\Supplies\Pages\CreateSupply;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Resources\Supplies\Pages\ListSupplies;
use App\Filament\Spools\SpoolActions;
use App\Filament\Spools\SpoolsRelationManager;
use App\Filament\Stock\StockActions;
use App\Filament\Stock\StockHistoryRelationManager;
use App\Filament\Stock\StockRelationManager;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PackageType;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Purchase;
use App\Models\Spool;
use App\Models\Supply;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class RollsAndBottlesTest extends TestCase
{
    use RefreshDatabase;

    private Location $shelf;

    private Location $drawer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->shelf = Location::factory()->bin()->create(['name' => 'Shelf']);
        $this->drawer = Location::factory()->bin()->create(['name' => 'Drawer']);
    }

    private function supply(Unit $unit = Unit::Feet, ?string $package = 'spool'): Supply
    {
        return Supply::factory()->create([
            'unit' => $unit,
            'package_type_id' => $package === null ? null : PackageType::query()->where('name', $package)->sole()->id,
        ]);
    }

    private function buy(Supply $supply, float $packages, float $size, ?float $cost = 10): Purchase
    {
        $purchase = Purchase::factory()->for($supply)->create(['packages' => $packages, 'package_size' => $size, 'package_cost' => $cost]);
        $supply->placePurchase($purchase, $this->shelf->id);

        return $purchase;
    }

    private function tab(Supply $supply): Testable
    {
        return Livewire::test(SpoolsRelationManager::class, ['ownerRecord' => $supply->fresh(), 'pageClass' => EditSupply::class]);
    }

    public function test_only_what_is_measured_is_tracked_one_by_one(): void
    {
        foreach (Unit::cases() as $unit) {
            $supply = $this->supply($unit, null);
            $this->assertSame($unit !== Unit::Pieces, SpoolsRelationManager::canViewForRecord($supply, EditSupply::class));
            $this->assertSame($unit === Unit::Pieces, StockRelationManager::canViewForRecord($supply, EditSupply::class));
        }

        $this->assertSame('Bottles', SpoolsRelationManager::getTitle($this->supply(Unit::Milliliters, 'bottle'), EditSupply::class));
        $this->assertSame('Rolls', SpoolsRelationManager::getTitle($this->supply(Unit::Feet, null), EditSupply::class));

        $this->buy($screws = $this->supply(Unit::Pieces, 'pack'), 2, 100);
        $this->assertSame([0, 200.0], [$screws->spools()->count(), $screws->stockAt($this->shelf->id)]);
    }

    public function test_something_bought_loose_is_one_roll(): void
    {
        $this->buy($supply = $this->supply(package: null), 12.5, 1, 0.4);

        $roll = $supply->spools()->sole();
        $this->assertSame([12.5, 5.0], [$roll->left(), $roll->cost()]);

        $supply->purchases()->sole()->update(['packages' => 20.25]);
        $this->assertSame(20.25, $supply->spools()->sole()->left());
    }

    public function test_use_and_count_change_one_bottle(): void
    {
        $this->buy($supply = $this->supply(Unit::Milliliters, 'bottle'), 2, 1000, 30);
        $dear = $this->buy($supply, 1, 500, 25);
        [$first, $second] = $supply->spools()->orderBy('id')->get()->all();

        $project = Project::factory()->create();
        $complete = Project::factory()->for(ProjectStatus::query()->where('is_complete', true)->sole(), 'status')->create();

        foreach ([[null, 'required'], [$complete->id, 'in']] as [$id, $rule]) {
            $this->tab($supply)
                ->callAction(TestAction::make('use')->table($first), ['quantity' => 100.5, 'project_id' => $id])
                ->assertHasFormErrors(['project_id' => $rule]);
        }

        $this->tab($supply)
            ->callAction(TestAction::make('use')->table($first), ['quantity' => 100.5, 'project_id' => $project->id])
            ->assertHasNoFormErrors()
            ->assertActionHidden(TestAction::make('weigh')->table($first))
            ->assertActionHidden(TestAction::make('logPrint')->table($first));
        $this->assertSame([899.5, 1000.0, 2399.5], [$first->left(), $second->left(), $supply->fresh()->totalStock()]);

        // The highest cost, as with filament.
        $used = $first->stockChanges()->where('type', StockChangeType::Used)->sole();
        $this->assertSame([$dear->id, $project->id], [$used->cost_purchase_id, $used->project_id]);
        Livewire::test(StockHistoryRelationManager::class, ['ownerRecord' => $first->fresh(), 'pageClass' => ViewSpool::class])->assertSee($project->name);
        $this->assertEqualsWithDelta(5.025, $used->cost(), 0.0001);

        $this->tab($supply)
            ->callAction(TestAction::make('count')->table($first), ['quantity' => 800])
            ->assertHasFormErrors(['reason' => 'required']);
        $this->tab($supply)
            ->callAction(TestAction::make('count')->table($first), ['quantity' => 800, 'reason' => 'Spilled'])
            ->assertHasNoFormErrors()
            ->assertNotified('Count saved');
        $this->assertSame([800.0, 'Spilled'], [$first->left(), $first->stockChanges()->latest('id')->value('reason')]);
        $this->tab($supply)
            ->callAction(TestAction::make('count')->table($first), ['quantity' => 810])
            ->assertHasNoFormErrors();
        $this->assertSame(810.0, $first->left());
    }

    public function test_a_count_is_offered_when_there_is_not_enough(): void
    {
        $this->buy($supply = $this->supply(), 1, 100);
        $spool = $supply->spools()->sole();
        $project = Project::factory()->create();

        foreach ([
            [$this->tab($supply), TestAction::make('use')->table($spool)],
            [Livewire::test(ViewSpool::class, ['record' => $spool->id]), 'use'],
        ] as $index => [$page, $action]) {
            $page->callAction($action, ['quantity' => 500, 'project_id' => $project->id])
                ->assertNotified('Not saved')
                ->dispatch(SpoolActions::CORRECT_INSTEAD, spool: $spool->id)
                ->fillForm(['quantity' => 120 + $index])
                ->callMountedAction()
                ->assertHasNoFormErrors();
            $this->assertSame(120.0 + $index, $spool->left());
        }
    }

    public function test_a_new_project_can_be_added_while_using_something(): void
    {
        $this->buy($supply = $this->supply(), 1, 100);
        $spool = $supply->spools()->sole();
        $customer = Customer::factory()->create();

        $this->tab($supply)
            ->mountAction(TestAction::make('use')->table($spool))
            ->mountAction(TestAction::make('createOption')->schemaComponent('project_id'))
            ->fillForm(['name' => 'Night light', 'customer_id' => $customer->id])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->fillForm(['quantity' => 10])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $project = Project::query()->sole();
        $this->assertSame(['Night light', $customer->id, false], [$project->name, $project->customer_id, $project->isComplete()]);
        $change = $project->stockChanges()->sole();
        $this->assertSame([-10.0, $spool->id], [$change->quantity, $change->spool_id]);

        // It stays while something is used for it.
        $page = fn () => Livewire::test(EditProject::class, ['record' => $project->id]);
        $page()->assertActionDisabled(DeleteAction::class);
        $supply->undoStockChange($change);
        $page()->callAction(DeleteAction::class);
        $this->assertModelMissing($project);
    }

    public function test_a_roll_moves_as_a_whole(): void
    {
        $this->buy($supply = $this->supply(), 2, 100);
        $first = $supply->spools()->orderBy('id')->first();
        $supply->useFromSpool($first, 40);

        $this->tab($supply)
            ->callAction(TestAction::make('move')->table($first), ['location' => $this->drawer->id])
            ->assertHasNoFormErrors();

        $supply = $supply->fresh();
        $this->assertSame([60.0, 100.0], [$supply->stockAt($this->drawer->id), $supply->stockAt($this->shelf->id)]);
        $this->assertCount(2, $supply->locations);
    }

    public function test_the_filament_page_only_has_filament(): void
    {
        $this->buy($wire = $this->supply(), 1, 100);
        $this->buy($filament = Supply::factory()->filament('Black')->create(), 1, 1000);

        Livewire::test(ListSpools::class)
            ->assertCanSeeTableRecords($filament->spools)
            ->assertCanNotSeeTableRecords($wire->spools)
            ->removeTableFilters()
            ->assertCanNotSeeTableRecords($wire->spools);

        $this->get(ViewSpool::getUrl(['record' => $wire->spools()->sole()]))
            ->assertOk()
            ->assertSee('Edit supply')
            ->assertSee('Cost per foot')
            ->assertDontSee('Empty spool');
    }

    public function test_every_supply_has_a_location_where_its_new_rolls_go(): void
    {
        Livewire::test(CreateSupply::class)
            ->assertFormFieldVisible('locations')
            ->assertFormFieldHidden('usual_location_id')
            ->fillForm(['name' => 'Red wire', 'unit' => Unit::Feet->value, 'package_type_id' => PackageType::query()->where('name', 'spool')->sole()->id])
            ->assertFormFieldHidden('locations')
            ->fillForm(['usual_location_id' => $this->drawer->id, 'purchase.packages' => 2, 'purchase.package_size' => 100])
            ->assertFormFieldHidden('purchase.location_id')
            ->call('create')
            ->assertHasNoFormErrors();

        $supply = Supply::query()->where('name', 'Red wire')->sole();
        $locations = fn () => $supply->spools()->orderBy('id')->pluck('location_id')->all();
        $this->assertSame([$this->drawer->id, $this->drawer->id], $locations());

        // It is filled in for the next ones, which can still go somewhere else.
        $purchases = fn () => Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $supply->fresh(), 'pageClass' => EditSupply::class])
            ->mountAction(TestAction::make(CreateAction::class)->table())
            ->fillForm(['packages' => 1, 'package_size' => 100]);
        $purchases()->callMountedAction()->assertHasNoFormErrors();
        $purchases()->fillForm(['location_id' => $this->shelf->id])->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame([$this->drawer->id, $this->drawer->id, $this->drawer->id, $this->shelf->id], $locations());
        $this->assertSame($this->drawer->id, $supply->fresh()->usual_location_id);

        // Changing it leaves the rolls where they are.
        Livewire::test(EditSupply::class, ['record' => $supply->id])
            ->assertFormFieldVisible('usual_location_id')
            ->fillForm(['usual_location_id' => $this->shelf->id])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([$this->drawer->id, $this->drawer->id, $this->drawer->id, $this->shelf->id], $locations());
        Livewire::test(ListSupplies::class)->assertActionHidden(TestAction::make('count')->table($supply));
    }

    public function test_the_first_location_of_a_roll_becomes_the_usual_one(): void
    {
        $supply = $this->supply();
        $page = Livewire::test(EditSupply::class, ['record' => $supply->id])->assertSchemaStateSet(['usual_location_id' => null]);
        $this->buy($supply, 1, 100);

        // Saving the page that was open already doesn't empty it.
        $page->dispatch(StockActions::CHANGED)->call('save')->assertHasNoFormErrors();
        $this->assertSame($this->shelf->id, $supply->fresh()->usual_location_id);
    }

    public function test_a_supply_without_rolls_is_still_at_its_location(): void
    {
        $supply = Supply::factory()->create(['unit' => Unit::Feet, 'usual_location_id' => $this->shelf->id]);
        $this->assertSame([$this->shelf->id], $supply->locations()->pluck('locations.id')->all());

        $supply->update(['usual_location_id' => $this->drawer->id]);
        $this->assertSame([$this->drawer->id], $supply->locations()->pluck('locations.id')->all());
    }

    public function test_a_supply_with_purchases_stays_in_pieces_or_measured(): void
    {
        $this->buy($supply = $this->supply(), 1, 100);
        $page = fn (Supply $supply, Unit $unit) => Livewire::test(EditSupply::class, ['record' => $supply->id])
            ->fillForm(['unit' => $unit->value])
            ->call('save');

        $page($supply, Unit::Pieces)->assertHasFormErrors(['unit']);
        $page($supply, Unit::Meters)->assertHasNoFormErrors();
        $page($this->supply(), Unit::Pieces)->assertHasNoFormErrors();
    }

    public function test_deleting_a_purchase_deletes_its_unused_rolls(): void
    {
        $purchase = $this->buy($supply = $this->supply(), 3, 100);
        $purchase->delete();

        $this->assertSame([0, 0.0], [Spool::query()->count(), $supply->fresh()->totalStock()]);
    }

    public function test_what_arrives_from_an_order_is_tracked_one_by_one(): void
    {
        $resin = $this->supply(Unit::Milliliters, 'bottle');
        $wire = $this->supply(Unit::Feet, null);
        $order = Order::factory()->create();
        $bottles = OrderItem::factory()->for($order)->create(['supply_id' => $resin->id, 'packages' => 3, 'package_size' => 500]);
        $loose = OrderItem::factory()->for($order)->create(['supply_id' => $wire->id, 'packages' => 12.5, 'package_size' => 1]);

        $order->receive([
            ['order_item_id' => $bottles->id, 'packages' => 2, 'location_id' => $this->shelf->id],
            ['order_item_id' => $loose->id, 'packages' => 12.5, 'location_id' => $this->drawer->id],
        ]);

        $spools = fn (Supply $supply) => $supply->spools()->orderBy('id')->get()->map(fn (Spool $spool) => [$spool->left(), $spool->location_id])->all();
        $this->assertSame([[500.0, $this->shelf->id], [500.0, $this->shelf->id]], $spools($resin));
        $this->assertSame([[12.5, $this->drawer->id]], $spools($wire));
        $this->assertSame(500.0, $resin->fresh()->quantityOnOrder());
    }
}
