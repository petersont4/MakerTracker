<?php

namespace Tests\Feature;

use App\Enums\StockChangeType;
use App\Enums\Unit;
use App\Exceptions\NotEnoughStock;
use App\Filament\Purchases\PurchasesRelationManager;
use App\Filament\Resources\FilamentBrands\Pages\ManageFilamentBrands;
use App\Filament\Resources\FilamentMaterials\Pages\ManageFilamentMaterials;
use App\Filament\Resources\Orders\ItemsRelationManager;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Spools\Pages\AddSpools;
use App\Filament\Resources\Spools\Pages\ListSpools;
use App\Filament\Resources\Spools\Pages\ViewSpool;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Resources\Supplies\Pages\ListSupplies;
use App\Filament\Spools\SpoolActions;
use App\Filament\Spools\SpoolsRelationManager;
use App\Filament\Stock\StockHistoryRelationManager;
use App\Filament\Stock\StockRelationManager;
use App\Models\Customer;
use App\Models\FilamentBrand;
use App\Models\FilamentMaterial;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Purchase;
use App\Models\Spool;
use App\Models\StockChange;
use App\Models\Supply;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class FilamentSpoolsTest extends TestCase
{
    use RefreshDatabase;

    private Location $rack;

    private Location $shelf;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->rack = Location::factory()->bin()->create(['name' => 'Rack']);
        $this->shelf = Location::factory()->bin()->create(['name' => 'Shelf']);
    }

    private function filament(): Supply
    {
        $supply = Supply::factory()->filament('Black')->create();
        $supply->filamentBrand->emptySpools()->create(['name' => 'Plastic', 'weight' => 230]);

        return $supply;
    }

    private function buy(Supply $supply, int $spools = 1, ?Location $location = null, int $weight = 1000): Purchase
    {
        $purchase = Purchase::factory()->for($supply)->create(['packages' => $spools, 'package_size' => $weight, 'package_cost' => 20]);
        $supply->placePurchase($purchase, $location?->id);

        return $purchase;
    }

    private function spool(?Location $location = null): Spool
    {
        return $this->buy($this->filament(), 1, $location ?? $this->rack)->spools()->sole();
    }

    /** What the stock of the filament says has to match what its spools say. */
    private function assertSpool(float $left, ?Location $location, Spool $spool): void
    {
        $spool = $spool->fresh();
        $this->assertSame([$left, $location?->id], [$spool->left(), $spool->location_id]);

        $supply = $spool->supply;
        foreach ([$this->rack->id, $this->shelf->id, null] as $id) {
            $this->assertSame((float) $supply->spools->where('location_id', $id)->sum(fn (Spool $spool) => $spool->left()), $supply->stockAt($id));
        }
        // When nothing is left, it still has its usual location.
        $locations = $supply->spools->filter(fn (Spool $spool) => $spool->left() > 0)->pluck('location_id')->filter()->unique()->values()->all();
        $this->assertEqualsCanonicalizing(
            $locations === [] ? array_filter([$supply->usual_location_id]) : $locations,
            $supply->locations->pluck('id')->all(),
        );
    }

    public function test_adding_spools_makes_one_record_for_each(): void
    {
        $supply = $this->filament();

        Livewire::test(AddSpools::class)
            ->fillForm(['supply_id' => $supply->id, 'packages' => 3, 'package_size' => 750, 'package_cost' => 18.75, 'location_id' => $this->rack->id])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Spools added');

        $this->assertCount(3, $supply->spools);
        $supply->spools->each(fn (Spool $spool) => $this->assertSpool(750, $this->rack, $spool));
        $this->assertSame(0.025, $supply->purchases()->sole()->unitCost());

        Livewire::test(AddSpools::class)
            ->assertSchemaStateSet(['package_size' => 750, 'location_id' => null])
            ->fillForm(['supply_id' => $supply->id, 'packages' => 1.5])
            // The same as the last time.
            ->assertSchemaStateSet(['location_id' => $this->rack->id])
            ->call('create')
            ->assertHasFormErrors(['packages' => 'integer']);
    }

    public function test_a_new_filament_is_added_along_with_its_spools(): void
    {
        $brand = FilamentBrand::factory()->create(['name' => 'Overture']);
        $material = FilamentMaterial::query()->where('name', 'PLA')->sole();
        $data = ['filament_brand_id' => $brand->id, 'filament_material_id' => $material->id, 'color_name' => 'Black', 'color_hex' => '#000000', 'usual_location_id' => $this->shelf->id];

        $page = Livewire::test(AddSpools::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('supply_id'), $data)
            ->assertHasNoFormErrors();
        $supply = Supply::query()->sole();
        $this->assertSame(['Overture PLA Black', Unit::Grams, 'spool', '#000000'], [$supply->name, $supply->unit, $supply->purchasePackage(), $supply->color_hex]);
        $page->assertSchemaStateSet(['supply_id' => $supply->id, 'location_id' => $this->shelf->id]);

        Livewire::test(AddSpools::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('supply_id'), ['color_name' => 'black'] + $data)
            ->assertHasFormErrors(['color_name']);
    }

    public function test_a_print_is_logged_on_a_spool(): void
    {
        $spool = $this->spool();
        $project = Project::factory()->create();
        $complete = Project::factory()->for(ProjectStatus::query()->where('is_complete', true)->sole(), 'status')->create();

        foreach ([[null, 'required'], [$complete->id, 'in']] as [$id, $rule]) {
            Livewire::test(ListSpools::class)
                ->callAction(TestAction::make('logPrint')->table($spool), ['quantity' => 120.5, 'project_id' => $id])
                ->assertHasFormErrors(['project_id' => $rule]);
        }

        Livewire::test(ListSpools::class)
            ->callAction(TestAction::make('logPrint')->table($spool), ['quantity' => 120.5, 'project_id' => $project->id, 'reason' => 'Bracket'])
            ->assertHasNoFormErrors()
            ->assertNotified('Print logged');

        $this->assertSpool(879.5, $this->rack, $spool);
        $change = $spool->stockChanges()->where('type', StockChangeType::Used)->sole();
        $this->assertSame([-120.5, 'Bracket', $spool->purchase_id, $project->id], [$change->quantity, $change->reason, $change->purchase_id, $change->project_id]);
        $this->assertEqualsWithDelta(2.41, $change->cost(), 0.0001);
        Livewire::test(StockHistoryRelationManager::class, ['ownerRecord' => $spool->fresh(), 'pageClass' => ViewSpool::class])->assertSee($project->name);
    }

    public function test_a_print_without_a_project_is_shrink(): void
    {
        $spool = $this->spool();
        $shrink = fn (float $quantity, ?string $reason) => Livewire::test(ListSpools::class)
            ->callAction(TestAction::make('shrink')->table($spool), ['quantity' => $quantity, 'reason' => $reason]);

        $shrink(30, null)->assertHasFormErrors(['reason' => 'required']);
        $shrink(5000, 'Test print')->assertNotified('Not saved');
        $shrink(30, 'Test print')->assertHasNoFormErrors()->assertNotified('Shrink saved');

        $this->assertSpool(970, $this->rack, $spool);
        $change = $spool->stockChanges()->where('type', StockChangeType::Shrink)->sole();
        $this->assertSame([-30.0, 'Test print', null], [$change->quantity, $change->reason, $change->project_id]);
    }

    public function test_a_new_project_can_be_added_while_logging_a_print(): void
    {
        $spool = $this->spool();
        $customer = Customer::factory()->create();

        Livewire::test(ListSpools::class)
            ->mountAction(TestAction::make('logPrint')->table($spool))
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
        $spool->supply->undoStockChange($change);
        $page()->callAction(DeleteAction::class);
        $this->assertModelMissing($project);
    }

    public function test_filament_costs_as_much_as_the_most_expensive_spool_with_some_left(): void
    {
        $supply = $this->filament();
        $spools = collect([20, null, 30, 50])->map(function (?int $cost) use ($supply) {
            $purchase = $this->buy($supply, 1, $this->rack);
            $purchase->update(['package_cost' => $cost]);

            return $purchase->spools()->sole();
        });
        [$cheap, $unknown, $middle, $expensive] = $spools->all();
        $lastCost = fn () => $supply->stockChanges()->latest('id')->first()->cost();

        $supply->useFromSpool($cheap, 100);
        $this->assertEqualsWithDelta(5, $lastCost(), 0.0001);
        $this->assertSpool(900, $this->rack, $cheap);
        $this->assertSpool(1000, $this->rack, $expensive);

        // The last of the most expensive one still has its own cost, and doesn't count after that.
        $supply->finishSpool($expensive);
        $this->assertEqualsWithDelta(50, $lastCost(), 0.0001);

        // One without a cost counts as the highest known cost, as with other supplies.
        $supply->useFromSpool($cheap, 100);
        $this->assertEqualsWithDelta(5, $lastCost(), 0.0001);
        $supply->finishSpool($unknown);
        $supply->useFromSpool($cheap, 100);
        $this->assertEqualsWithDelta(3, $lastCost(), 0.0001);
        $supply->finishSpool($middle);
        $supply->useFromSpool($cheap, 100);
        $this->assertEqualsWithDelta(2, $lastCost(), 0.0001);
    }

    public function test_weighing_is_offered_when_a_print_needs_more_than_is_left(): void
    {
        $spool = $this->spool();
        $project = Project::factory()->create();

        foreach ([
            [Livewire::test(ListSpools::class), TestAction::make('logPrint')->table($spool)],
            [Livewire::test(SpoolsRelationManager::class, ['ownerRecord' => $spool->supply, 'pageClass' => EditSupply::class]), TestAction::make('logPrint')->table($spool)],
            [Livewire::test(ViewSpool::class, ['record' => $spool->id]), 'logPrint'],
        ] as $index => [$page, $action]) {
            $page->callAction($action, ['quantity' => 5000, 'project_id' => $project->id])
                ->assertNotified('Not saved')
                ->dispatch(SpoolActions::CORRECT_INSTEAD, spool: $spool->id)
                ->fillForm(['weight' => 1240 + $index])
                ->callMountedAction()
                ->assertHasNoFormErrors();
            $this->assertSpool(1010 + $index, $this->rack, $spool);
        }
    }

    public function test_weighing_saves_the_difference(): void
    {
        $spool = $this->spool();
        $plastic = $spool->supply->filamentBrand->emptySpools()->sole();
        $weigh = fn (float $weight, ?string $reason = null) => Livewire::test(ListSpools::class)
            ->callAction(TestAction::make('weigh')->table($spool), ['weight' => $weight, 'reason' => $reason])
            ->assertHasNoFormErrors()
            ->assertNotified('Weight saved');

        $weigh(1190, 'Failed print');
        $this->assertSpool(960, $this->rack, $spool);
        $this->assertSame(-40.0, $spool->stockChanges()->where('type', StockChangeType::Shrink)->sole()->quantity);
        $this->assertSame($plastic->id, $spool->fresh()->empty_spool_id);

        $weigh(1200);
        $this->assertSpool(970, $this->rack, $spool);
        $found = $spool->stockChanges()->where('type', StockChangeType::Found)->sole();
        $this->assertSame([10.0, 0.0], [$found->quantity, $found->cost()]);

        $count = $spool->stockChanges()->count();
        $weigh(1200);
        $this->assertSame($count, $spool->stockChanges()->count());

        // What was bought goes first, and then what was found.
        $spool->supply->useFromSpool($spool, 965);
        $this->assertSame([-960.0, -5.0], $spool->stockChanges()->where('type', StockChangeType::Used)->orderBy('id')->pluck('quantity')->all());
        $this->assertSpool(5, $this->rack, $spool);

        Livewire::test(ListSpools::class)
            ->callAction(TestAction::make('weigh')->table($spool), ['weight' => 229])
            ->assertHasFormErrors(['weight']);
    }

    public function test_a_weigh_in_that_is_lower_needs_a_reason(): void
    {
        $spool = $this->spool();
        $reason = fn () => $spool->stockChanges()->latest('id')->value('reason');

        foreach ([[1200, 'Failed print', 'Failed print'], [1210, 'Failed print', StockChange::WEIGHED]] as [$weight, $given, $saved]) {
            Livewire::test(ListSpools::class)
                ->callAction(TestAction::make('weigh')->table($spool), ['weight' => $weight, 'reason' => $given])
                ->assertHasNoFormErrors();
            $this->assertSame($saved, $reason());
        }

        // Without a reason nothing is saved.
        $left = $spool->left();
        Livewire::test(ListSpools::class)
            ->callAction(TestAction::make('weigh')->table($spool), ['weight' => 1190])
            ->assertHasFormErrors(['reason' => 'required']);
        Livewire::test(ViewSpool::class, ['record' => $spool->id])
            ->callAction('finish')
            ->assertHasFormErrors(['reason' => 'required']);
        $this->assertSame($left, $spool->fresh()->left());

        Livewire::test(ViewSpool::class, ['record' => $spool->id])->callAction('finish', ['reason' => 'Thrown away'])->assertHasNoFormErrors();
        $this->assertSame('Thrown away', $reason());

        // The reasons that the app fills in itself are not in the list.
        Livewire::test(ListSpools::class)
            ->removeTableFilters()
            ->mountAction(TestAction::make('weigh')->table($spool))
            ->assertFormFieldExists('reason', fn (Select $field) => array_keys($field->getOptions()) === ['Failed print', 'Thrown away']);
    }

    public function test_a_brand_can_have_several_empty_spools(): void
    {
        $spool = $this->spool();

        $page = Livewire::test(ListSpools::class)
            ->mountAction(TestAction::make('weigh')->table($spool))
            ->callAction(TestAction::make('createOption')->schemaComponent('empty_spool_id'), ['name' => 'Cardboard', 'weight' => 140])
            ->assertHasNoFormErrors();
        $cardboard = $spool->supply->filamentBrand->emptySpools()->where('name', 'Cardboard')->sole();

        $page->fillForm(['weight' => 1000, 'reason' => 'Failed print'])->callMountedAction()->assertHasNoFormErrors();
        $this->assertSpool(860, $this->rack, $spool);
        $this->assertSame($cardboard->id, $spool->fresh()->empty_spool_id);
    }

    public function test_a_spool_moves_with_what_is_left(): void
    {
        $spool = $this->spool();
        $spool->supply->useFromSpool($spool, 300);

        Livewire::test(ListSpools::class)
            ->callAction(TestAction::make('move')->table($spool), ['location' => $this->shelf->id])
            ->assertHasNoFormErrors();
        $this->assertSpool(700, $this->shelf, $spool);

        Livewire::test(ListSpools::class)->callAction(TestAction::make('move')->table($spool), ['location' => 'none']);
        $this->assertSpool(700, null, $spool);
    }

    public function test_an_empty_spool_is_hidden_from_the_list(): void
    {
        $spool = $this->spool();
        $other = $this->buy($spool->supply, 1, $this->shelf)->spools()->sole();

        Livewire::test(ViewSpool::class, ['record' => $spool->id])
            ->callAction('finish', ['reason' => 'Thrown away'])
            ->assertActionHidden('finish');
        $this->assertSpool(0, $this->rack, $spool);

        Livewire::test(ListSpools::class)
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$spool])
            ->removeTableFilters()
            ->assertCanSeeTableRecords([$other, $spool]);
    }

    public function test_the_last_change_of_a_spool_can_be_undone(): void
    {
        $spool = $this->spool();
        $spool->supply->useFromSpool($spool, 300);
        $spool->supply->moveSpool($spool, $this->shelf->id);
        [$used, $move] = [$spool->stockChanges()->where('type', StockChangeType::Used)->sole(), $spool->stockChanges()->where('type', StockChangeType::Move)->first()];

        $history = Livewire::test(StockHistoryRelationManager::class, ['ownerRecord' => $spool, 'pageClass' => ViewSpool::class])
            ->callAction(TestAction::make('undo')->table($used))
            ->assertNotified('Not saved');
        $this->assertSpool(700, $this->shelf, $spool);

        $history->unmountAction()->callAction(TestAction::make('undo')->table($move));
        $this->assertSpool(700, $this->rack, $spool);

        // Changes to another spool don't get in the way.
        $other = $this->buy($spool->supply, 1, $this->shelf)->spools()->sole();
        $other->supply->useFromSpool($other, 10);
        Livewire::test(StockHistoryRelationManager::class, ['ownerRecord' => $spool->supply, 'pageClass' => EditSupply::class])
            ->callAction(TestAction::make('undo')->table($used));
        $this->assertSpool(1000, $this->rack, $spool);
        $this->assertSpool(990, $this->shelf, $other);
    }

    public function test_changing_a_purchase_changes_its_spools(): void
    {
        $supply = $this->filament();
        $purchase = $this->buy($supply, 3, $this->rack);
        [$first, $second] = $purchase->spools()->orderBy('id')->get()->all();
        $supply->useFromSpool($first, 400);
        $supply->moveSpool($first, $this->shelf->id);

        // The unused ones go first, starting with the newest.
        $purchase->update(['packages' => 2]);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $purchase->spools()->pluck('id')->all());

        $purchase->update(['package_size' => 750]);
        $this->assertSpool(350, $this->shelf, $first);
        $this->assertSpool(750, $this->rack, $second);

        $purchase->update(['packages' => 4]);
        $this->assertSame(4, $purchase->spools()->count());
        $this->assertSpool(350, $this->shelf, $first);

        foreach ([['package_size' => 300], ['packages' => 0]] as $change) {
            try {
                $purchase->fresh()->update($change);
                $this->fail('Used filament was taken away.');
            } catch (NotEnoughStock) {
                $this->assertSpool(350, $this->shelf, $first);
            }
        }

        // The cost has nothing to do with the spools.
        $purchase->fresh()->update(['package_cost' => 30]);
        $this->assertSame(4, $purchase->spools()->count());
    }

    public function test_a_purchase_of_unused_spools_can_be_deleted(): void
    {
        $supply = $this->filament();
        $used = $this->buy($supply, 1, $this->rack);
        $unused = $this->buy($supply, 2, $this->shelf);
        $supply->useFromSpool($used->spools()->sole(), 1);

        $tab = Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $supply, 'pageClass' => EditSupply::class])
            ->callAction(TestAction::make(DeleteAction::class)->table($unused));
        $this->assertSame([$used->id], $supply->purchases()->pluck('id')->all());
        $this->assertSame(1, Spool::count());

        $tab->callAction(TestAction::make(DeleteAction::class)->table($used))->assertNotified('Not saved');
        $this->assertSpool(999, $this->rack, $used->spools()->sole());
    }

    public function test_a_purchase_on_the_supply_page_adds_spools(): void
    {
        $supply = $this->filament();

        Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $supply, 'pageClass' => EditSupply::class])
            ->callAction(TestAction::make(CreateAction::class)->table(), ['packages' => 2, 'package_size' => 1000, 'location_id' => $this->shelf->id])
            ->assertHasNoFormErrors();

        $this->assertCount(2, $supply->spools);
        $supply->spools->each(fn (Spool $spool) => $this->assertSpool(1000, $this->shelf, $spool));
    }

    public function test_filament_has_its_own_tab_and_fields_on_the_supply_page(): void
    {
        $spool = $this->spool();
        $supply = $spool->supply;
        $loose = Supply::factory()->create();

        $this->assertTrue(SpoolsRelationManager::canViewForRecord($supply, EditSupply::class));
        $this->assertFalse(StockRelationManager::canViewForRecord($supply, EditSupply::class));
        $this->assertFalse(SpoolsRelationManager::canViewForRecord($loose, EditSupply::class));

        Livewire::test(EditSupply::class, ['record' => $supply->id])
            ->assertFormFieldHidden('name')
            ->assertFormFieldHidden('locations')
            ->fillForm(['color_name' => 'Matte black'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertStringEndsWith('Matte black', $supply->fresh()->name);
        $this->assertSpool(1000, $this->rack, $spool);

        Livewire::test(EditSupply::class, ['record' => $loose->id])->assertFormFieldHidden('color_name')->assertFormFieldVisible('name');
        Livewire::test(ListSupplies::class)
            ->assertActionHidden(TestAction::make('count')->table($supply))
            ->assertActionVisible(TestAction::make('count')->table($loose));

        $this->get(ViewSpool::getUrl(['record' => $spool]))->assertOk()->assertSee('Matte black');
        $this->get(EditSupply::getUrl(['record' => $supply]))->assertOk()->assertSee('Spools');
    }

    public function test_stock_of_filament_only_changes_per_spool(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->spool()->supply->countStock(5, $this->rack->id);
    }

    public function test_deleting_a_location_keeps_its_spools(): void
    {
        $spool = $this->spool();
        $this->rack->delete();

        $this->assertSame([1000.0, null], [$spool->fresh()->left(), $spool->fresh()->location_id]);
        $this->assertSame(1000.0, $spool->supply->fresh()->stockAt(null));
    }

    public function test_brands_and_materials_are_managed_in_the_app(): void
    {
        Livewire::test(ManageFilamentBrands::class)
            ->callAction(CreateAction::class, ['name' => 'Overture', 'emptySpools' => [['name' => 'Plastic', 'weight' => 235], ['name' => 'Cardboard', 'weight' => 150]]])
            ->assertHasNoFormErrors();
        $brand = FilamentBrand::query()->sole();
        $this->assertSame([235.0, 150.0], $brand->emptySpools()->orderBy('id')->pluck('weight')->all());

        $supply = Supply::factory()->filament('Black')->create(['filament_brand_id' => $brand->id]);
        Livewire::test(ManageFilamentBrands::class)
            ->assertActionDisabled(TestAction::make(DeleteAction::class)->table($brand))
            ->callAction(TestAction::make(EditAction::class)->table($brand), ['name' => 'Polymaker'])
            ->assertHasNoFormErrors();
        $this->assertStringStartsWith('Polymaker ', $supply->fresh()->name);

        Livewire::test(ManageFilamentMaterials::class)
            ->assertActionDisabled(TestAction::make(DeleteAction::class)->table($supply->filamentMaterial))
            ->callAction(CreateAction::class, ['name' => 'PCTG'])
            ->assertHasNoFormErrors();
        $this->assertTrue(FilamentMaterial::query()->where('name', 'PCTG')->exists());
    }

    public function test_filament_from_an_order_becomes_separate_spools(): void
    {
        $filament = $this->filament();
        $order = Order::factory()->create(['shipping' => 6, 'tax' => 0]);
        $item = OrderItem::factory()->for($order)->create(['supply_id' => $filament->id, 'packages' => 4, 'package_size' => 1000, 'package_cost' => 15]);

        $page = Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->mountAction(TestAction::make('receive')->table($item));
        $undo = Repeater::fake();
        $page->fillForm(['rows' => [
            ['order_item_id' => $item->id, 'packages' => 1.5, 'location_id' => $this->rack->id],
        ]])
            ->callMountedAction()
            ->assertHasFormErrors();
        $page->fillForm(['rows' => [
            ['order_item_id' => $item->id, 'packages' => 2, 'location_id' => $this->rack->id],
            ['order_item_id' => $item->id, 'packages' => 1, 'location_id' => $this->shelf->id],
        ]])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $undo();

        [$first, $second, $third] = $filament->spools()->orderBy('id')->get()->all();
        $page->assertNotified(Notification::make()->success()->title('Received')
            ->body("Added {$first->number()}, {$second->number()} and {$third->number()}. The rest is still on order."));
        $this->assertSpool(1000, $this->rack, $first);
        $this->assertSpool(1000, $this->rack, $second);
        $this->assertSpool(1000, $this->shelf, $third);
        $this->assertSame([3, 1000.0], [$filament->spools()->count(), $filament->fresh()->quantityOnOrder()]);

        // Its share of the shipping counts, also when that changes after it was used.
        $filament->useFromSpool($first, 100);
        $this->assertSame(16.5, $first->purchase->fresh()->package_cost);
        $order->fresh()->update(['shipping' => 12]);
        $this->assertSame(18.0, $first->purchase->fresh()->package_cost);
        $this->assertSpool(900, $this->rack, $first);

        // Taking back what was received takes its spools along, unless one was used.
        $purchases = Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $filament->fresh(), 'pageClass' => EditSupply::class]);
        $purchases->callAction(TestAction::make(DeleteAction::class)->table($first->purchase))->unmountAction();
        $this->assertSpool(900, $this->rack, $first);
        $purchases->callAction(TestAction::make(DeleteAction::class)->table($third->purchase));
        $this->assertModelMissing($third);
        $this->assertSame([2, 2000.0], [$filament->spools()->count(), $filament->fresh()->quantityOnOrder()]);
    }

    public function test_a_new_filament_can_be_added_from_an_order(): void
    {
        $existing = $this->filament();
        $order = Order::factory()->create();
        $item = OrderItem::factory()->for($order)->create(['supply_id' => Supply::factory()->create()->id]);
        $new = TestAction::make('createOption')->schemaComponent('item');
        $sameBrand = ['type' => 'filament', 'filament_brand_id' => $existing->filament_brand_id, 'filament_material_id' => $existing->filament_material_id];

        // Both for a new line, and to change one that is there already.
        foreach ([[TestAction::make(CreateAction::class)->table(), 'Green'], [TestAction::make(EditAction::class)->table($item), 'Pink']] as [$open, $color]) {
            Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $order->fresh(), 'pageClass' => EditOrder::class])
                ->mountAction($open)
                ->mountAction($new)
                ->fillForm([...$sameBrand, 'color_name' => 'black'])
                ->callMountedAction()
                ->assertHasFormErrors(['color_name'])
                ->fillForm(['color_name' => $color])
                ->callMountedAction()
                ->assertHasNoFormErrors()
                ->assertSchemaStateSet(['package_size' => 1000])
                ->fillForm(['packages' => 2, 'package_cost' => 20])
                ->callMountedAction()
                ->assertHasNoFormErrors();

            $supply = Supply::query()->where('color_name', $color)->sole();
            $this->assertSame([true, Unit::Grams, 2000.0], [$supply->isFilament(), $supply->unit, $supply->quantityOnOrder()]);
            $this->assertStringEndsWith($color, $supply->name);
        }
    }
}
