<?php

namespace Tests\Feature;

use App\Enums\Unit;
use App\Filament\Purchases\PurchasesRelationManager;
use App\Filament\Resources\PackageTypes\Pages\ManagePackageTypes;
use App\Filament\Resources\Supplies\Pages\CreateSupply;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Resources\Supplies\Pages\ListSupplies;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Filament\Resources\SupplyCategories\Pages\ManageSupplyCategories;
use App\Filament\Resources\Tools\Pages\CreateTool;
use App\Filament\Resources\Tools\Pages\EditTool;
use App\Filament\Resources\Tools\Pages\ListTools;
use App\Filament\Resources\Tools\ToolResource;
use App\Models\PackageType;
use App\Models\Purchase;
use App\Models\Supply;
use App\Models\SupplyCategory;
use App\Models\Tool;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ToolsAndSuppliesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_a_tool_is_added_with_its_first_purchase(): void
    {
        Livewire::test(CreateTool::class)
            ->fillForm([
                'name' => 'Soldering iron',
                'purchase' => ['packages' => 1, 'package_cost' => 109.99, 'store' => 'Corner Store', 'purchased_on' => '2026-01-31'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $purchase = Tool::query()->where('name', 'Soldering iron')->sole()->purchases()->sole();
        $this->assertSame(109.99, $purchase->package_cost);
        $this->assertSame(1.0, $purchase->package_size);
        $this->assertSame('Corner Store', $purchase->store);
        $this->assertSame('2026-01-31', $purchase->purchased_on->toDateString());
        $this->assertNull($purchase->supply_id);
    }

    public function test_the_first_purchase_can_be_left_out(): void
    {
        Livewire::test(CreateTool::class)
            ->fillForm(['name' => 'Bench vise', 'has_purchase' => false])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, Tool::count());
        $this->assertSame(0, Purchase::count());
    }

    public function test_a_purchase_needs_only_a_quantity(): void
    {
        Livewire::test(CreateTool::class)
            ->fillForm(['name' => 'Bench vise', 'purchase' => ['packages' => null, 'purchased_on' => null]])
            ->call('create')
            ->assertHasFormErrors(['purchase.packages' => 'required'])
            ->fillForm(['purchase' => ['packages' => 1]])
            ->call('create')
            ->assertHasNoFormErrors();

        $purchase = Purchase::sole();
        $this->assertNull($purchase->package_cost);
        $this->assertNull($purchase->total_cost);
        $this->assertNull($purchase->store);
        $this->assertNull($purchase->purchased_on);
        $this->assertNull($purchase->unitCost());
    }

    public function test_pieces_are_whole_and_measured_supplies_can_have_decimals(): void
    {
        $page = Livewire::test(CreateSupply::class)
            ->fillForm(['name' => 'Red wire', 'unit' => Unit::Pieces->value, 'purchase' => ['packages' => 12.5]])
            ->call('create')
            ->assertHasFormErrors(['purchase.packages' => 'integer']);

        $page->fillForm(['unit' => Unit::Feet->value, 'purchase' => ['packages' => 12.5]])
            ->call('create')
            ->assertHasNoFormErrors();

        $supply = Supply::sole();
        $this->assertSame(Unit::Feet, $supply->unit);
        $this->assertSame(12.5, $supply->purchases()->sole()->quantity);
    }

    public function test_impossible_purchases_are_refused(): void
    {
        Livewire::test(CreateSupply::class)
            ->fillForm([
                'name' => 'Red wire',
                'purchase' => ['packages' => 0, 'package_cost' => -1, 'purchased_on' => today()->addDay()->toDateString()],
            ])
            ->call('create')
            ->assertHasFormErrors(['purchase.packages', 'purchase.package_cost', 'purchase.purchased_on']);

        $this->assertSame(0, Supply::count());
    }

    public function test_a_supply_name_can_be_used_once(): void
    {
        $supply = Supply::factory()->create(['name' => 'M2 nut']);

        Livewire::test(CreateSupply::class)
            ->fillForm(['name' => 'M2 nut', 'has_purchase' => false])
            ->call('create')
            ->assertHasFormErrors(['name' => 'unique']);

        Livewire::test(EditSupply::class, ['record' => $supply->id])
            ->fillForm(['notes' => 'In the M2 drawer'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('In the M2 drawer', $supply->fresh()->notes);
    }

    public function test_a_spool_is_bought_at_a_cost_per_spool_and_used_at_a_cost_per_gram(): void
    {
        Livewire::test(CreateSupply::class)
            ->fillForm(['name' => 'Black PLA', 'unit' => Unit::Grams->value, 'package_type_id' => $this->packageType('spool')->id])
            ->fillForm(['purchase' => ['packages' => 1.5, 'package_cost' => 19.99]])
            ->assertSee('Quantity (spools)')
            ->assertSee('Cost per spool')
            ->assertSee('Weight per spool')
            ->call('create')
            ->assertHasFormErrors(['purchase.packages' => 'integer', 'purchase.package_size' => 'required'])
            ->fillForm(['purchase' => ['packages' => 2, 'package_size' => 1000]])
            ->call('create')
            ->assertHasNoFormErrors();

        $supply = Supply::sole();
        $this->assertSame('spool', $supply->packageType->name);

        $purchase = $supply->purchases()->sole();
        $this->assertSame(2000.0, $purchase->quantity);
        $this->assertSame('39.98', $purchase->total_cost);
        $this->assertEqualsWithDelta(0.01999, $purchase->unitCost(), 0.0000001);

        Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $supply, 'pageClass' => EditSupply::class])
            ->assertTableColumnFormattedStateSet('quantity', '2 spools of 1,000 g', $purchase)
            ->assertTableColumnFormattedStateSet('package_cost', '$19.99', $purchase)
            ->assertTableColumnStateSet('unit_cost', '$0.02', $purchase)
            // The next spool is probably the same size.
            ->mountAction(TestAction::make(CreateAction::class)->table())
            ->assertSchemaStateSet(['package_size' => 1000]);
    }

    public function test_every_purchase_is_kept_separately_at_its_own_price(): void
    {
        $supply = Supply::factory()->create(['package_type_id' => $this->packageType('pack')->id]);
        $first = Purchase::factory()->for($supply)->create(['packages' => 1, 'package_size' => 100, 'package_cost' => 1.95]);

        $list = Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $supply, 'pageClass' => EditSupply::class])
            ->callAction(TestAction::make(CreateAction::class)->table(), ['packages' => 1, 'package_size' => 500, 'package_cost' => 6.25, 'store' => 'Corner Store', 'purchased_on' => '2026-02-01'])
            ->assertHasNoFormErrors();

        $second = $supply->purchases()->whereKeyNot($first->id)->sole();
        $list->assertCanSeeTableRecords([$first, $second])
            ->assertTableColumnStateSet('unit_cost', '$0.0195', $first)
            ->assertTableColumnStateSet('unit_cost', '$0.0125', $second);

        $list->callAction(TestAction::make(EditAction::class)->table($second), ['package_cost' => 7])
            ->assertHasNoFormErrors();
        $this->assertSame(7.0, $second->fresh()->package_cost);
        $this->assertSame(1.95, $first->fresh()->package_cost);

        $list->callAction(TestAction::make(DeleteAction::class)->table($second));
        $this->assertTrue($supply->purchases()->sole()->is($first));
    }

    public function test_a_purchase_keeps_its_package_size_when_the_supply_is_no_longer_bought_in_packages(): void
    {
        $supply = Supply::factory()->create();
        $purchase = Purchase::factory()->for($supply)->create(['packages' => 2, 'package_size' => 100]);

        Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $supply, 'pageClass' => EditSupply::class])
            ->assertTableColumnFormattedStateSet('quantity', '2 x 100 pcs', $purchase)
            ->callAction(TestAction::make(EditAction::class)->table($purchase), ['packages' => 3])
            ->assertHasNoFormErrors();

        $this->assertSame(300.0, $purchase->fresh()->quantity);
    }

    public function test_the_lists_add_up_the_purchases(): void
    {
        $supply = Supply::factory()->create(['unit' => Unit::Grams]);
        Purchase::factory()->for($supply)->create(['packages' => 2, 'package_size' => 500, 'package_cost' => 10, 'store' => 'Corner Store', 'purchased_on' => '2026-01-01']);
        Purchase::factory()->for($supply)->create(['packages' => 500.5, 'package_cost' => null, 'store' => null, 'purchased_on' => '2026-02-01']);
        $other = Supply::factory()->create();

        Livewire::test(ListSupplies::class)
            ->assertCanSeeTableRecords([$supply, $other])
            ->assertTableColumnFormattedStateSet('purchases_sum_quantity', '1,500.5 g', $supply)
            ->assertTableColumnFormattedStateSet('purchases_sum_total_cost', '$20.00', $supply)
            ->assertTableColumnFormattedStateSet('purchases_max_purchased_on', 'Feb 1, 2026', $supply)
            ->filterTable('store', 'Corner Store')
            ->assertCanSeeTableRecords([$supply])
            ->assertCanNotSeeTableRecords([$other])
            ->resetTableFilters()
            ->searchTable('Corner')
            ->assertCanSeeTableRecords([$supply])
            ->assertCanNotSeeTableRecords([$other]);

        $tool = Tool::factory()->create();
        Purchase::factory()->forTool($tool)->create(['packages' => 1]);
        Livewire::test(ListTools::class)
            ->assertTableColumnFormattedStateSet('purchases_sum_quantity', '1 pc', $tool);
    }

    public function test_deleting_a_tool_deletes_only_its_own_purchases(): void
    {
        $tool = Tool::factory()->create();
        Purchase::factory()->forTool($tool)->create();
        $kept = Purchase::factory()->create();

        Livewire::test(EditTool::class, ['record' => $tool->id])->callAction(DeleteAction::class);

        $this->assertSame(0, Tool::count());
        $this->assertTrue(Purchase::sole()->is($kept));
    }

    public function test_categories_are_managed_and_deleting_one_keeps_its_supplies(): void
    {
        Livewire::test(ManageSupplyCategories::class)
            ->callAction(CreateAction::class, ['name' => 'Resistors'])
            ->assertHasNoFormErrors()
            ->callAction(CreateAction::class, ['name' => 'Resistors'])
            ->assertHasFormErrors(['name' => 'unique']);

        $category = SupplyCategory::sole();
        $supply = Supply::factory()->for($category, 'category')->create();

        Livewire::test(ManageSupplyCategories::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($category));

        $this->assertSame(0, SupplyCategory::count());
        $this->assertNull($supply->fresh()->supply_category_id);
    }

    public function test_package_types_are_managed_but_one_in_use_is_not_deleted(): void
    {
        $spool = $this->packageType('spool');
        $box = $this->packageType('box');
        $supply = Supply::factory()->for($spool)->create();

        Livewire::test(ManagePackageTypes::class)
            ->assertCanSeeTableRecords(PackageType::all())
            ->callAction(CreateAction::class, ['name' => 'SPOOL'])
            ->assertHasFormErrors(['name' => 'unique']);

        Livewire::test(ManagePackageTypes::class)
            ->callAction(CreateAction::class, ['name' => 'Jar'])
            ->assertHasNoFormErrors()
            ->callAction(TestAction::make(EditAction::class)->table($spool), ['name' => 'Reel'])
            ->assertHasNoFormErrors()
            ->assertActionDisabled(TestAction::make(DeleteAction::class)->table($spool))
            ->callAction(TestAction::make(DeleteAction::class)->table($box));

        $this->assertSame('reel', $supply->fresh()->purchasePackage());
        $this->assertSame(['bottle', 'jar', 'pack', 'reel', 'roll'], PackageType::query()->orderBy('name')->pluck('name')->all());
    }

    private function packageType(string $name): PackageType
    {
        return PackageType::query()->where('name', $name)->sole();
    }

    public function test_a_category_can_be_added_while_adding_a_supply(): void
    {
        Livewire::test(CreateSupply::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('supply_category_id'), ['name' => 'Wire'])
            ->assertHasNoFormErrors()
            ->assertFormSet(['supply_category_id' => SupplyCategory::sole()->id]);
    }

    public function test_small_amounts_of_money_keep_enough_decimals(): void
    {
        $this->assertSame('$0.0195', Money::perUnit(1.95 / 100));
        $this->assertSame('$0.50', Money::perUnit(0.5));
        $this->assertSame('$2.66', Money::perUnit(7.99 / 3));
        $this->assertSame('$0.00', Money::perUnit(0));
    }

    public function test_a_new_store_is_added_from_the_dropdown_and_offered_again(): void
    {
        Livewire::test(CreateTool::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('purchase.store'), ['text' => 'Corner Store'])
            ->assertHasNoFormErrors()
            ->fillForm(['name' => 'Bench vise', 'purchase' => ['packages' => 1]])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame('Corner Store', Purchase::sole()->store);

        // Typing it in other capitals picks the one that is there.
        Livewire::test(CreateTool::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('purchase.store'), ['text' => 'corner store'])
            ->assertSchemaStateSet(['purchase.store' => 'Corner Store']);
    }

    public function test_searching_for_an_order_number_finds_everything_in_the_order(): void
    {
        $tool = Tool::factory()->create();
        $supply = Supply::factory()->create();
        Purchase::factory()->forTool($tool)->create(['order_number' => 'A-1001']);
        Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $supply, 'pageClass' => EditSupply::class])
            ->callAction(TestAction::make(CreateAction::class)->table(), ['packages' => 1, 'order_number' => 'A-1001'])
            ->assertHasNoFormErrors();
        $others = Purchase::factory()->count(2)->create(['order_number' => 'B-2002'])->pluck('supply');

        Livewire::test(ListTools::class)->searchTable('A-1001')->assertCanSeeTableRecords([$tool]);
        Livewire::test(ListSupplies::class)
            ->searchTable('A-1001')
            ->assertCanSeeTableRecords([$supply])
            ->assertCanNotSeeTableRecords($others);

        $this->assertSame([$tool->name], ToolResource::getGlobalSearchResults('A-1001')->pluck('title')->all());
        $this->assertSame([$supply->name], SupplyResource::getGlobalSearchResults('A-1001')->pluck('title')->all());
    }

    public function test_the_browser_adds_no_dropdowns_or_suggestions_of_its_own(): void
    {
        foreach (['/supplies/create', '/tools/create'] as $url) {
            $html = $this->get($url)->assertOk()->assertDontSee('<datalist', false)->getContent();

            $this->assertDoesNotMatchRegularExpression('/<select[^>]*id="form\./', $html);
            $this->assertMatchesRegularExpression('/<input[^>]*autocomplete="off"[^>]*id="form\.name"/', $html);
        }
    }
}
