<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Unit;
use App\Exceptions\MoreThanOrdered;
use App\Filament\Orders\OrderActions;
use App\Filament\Orders\OrderItemFields;
use App\Filament\Purchases\PurchasesRelationManager;
use App\Filament\Resources\Orders\ItemsRelationManager;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Resources\Supplies\Pages\ListSupplies;
use App\Filament\Resources\Tools\Pages\EditTool;
use App\Filament\Resources\Tools\Pages\ListTools;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PackageType;
use App\Models\Purchase;
use App\Models\Supply;
use App\Models\Tool;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class OrdersTest extends TestCase
{
    use RefreshDatabase;

    private Location $drawer;

    private Location $tote;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->drawer = Location::factory()->bin()->create(['name' => 'Drawer']);
        $this->tote = Location::factory()->bin()->create(['name' => 'Tote']);
    }

    /** @param  array<string, mixed>  $details */
    private function order(array $details = []): Order
    {
        return Order::factory()->create($details);
    }

    private function item(Order $order, Tool|Supply $item, float $packages, ?float $cost = 1, float $size = 1): OrderItem
    {
        return OrderItem::factory()->for($order)->create([
            'supply_id' => $item instanceof Supply ? $item->id : null,
            'tool_id' => $item instanceof Tool ? $item->id : null,
            'packages' => $packages,
            'package_size' => $size,
            'package_cost' => $cost,
        ]);
    }

    private function items(Order $order): Testable
    {
        return Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $order->fresh(), 'pageClass' => EditOrder::class]);
    }

    private function filament(): Supply
    {
        return Supply::factory()->create(['unit' => Unit::Grams, 'package_type_id' => PackageType::query()->where('name', 'spool')->value('id')]);
    }

    public function test_an_order_is_added_with_tools_and_supplies(): void
    {
        $undo = Repeater::fake();
        [$filament, $tool] = [$this->filament(), Tool::factory()->create()];

        Livewire::test(CreateOrder::class)
            ->fillForm([
                'store' => null,
                'items' => [['item' => null]],
            ])
            ->call('create')
            ->assertHasFormErrors(['store' => 'required', 'items.0.item' => 'required', 'items.0.packages' => 'required']);

        Livewire::test(CreateOrder::class)
            ->set('data.store', 'Corner shop')
            ->fillForm([
                'order_number' => 'A-1',
                'expected_on' => today()->addWeek()->toDateString(),
                'shipping' => 5,
                'items' => [
                    ['item' => OrderItemFields::key($filament), 'packages' => 2, 'package_size' => 1000, 'package_cost' => 20],
                    ['item' => OrderItemFields::key($tool), 'packages' => 1, 'package_cost' => 10],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $undo();

        $order = Order::query()->sole();
        $this->assertSame(['Corner shop', 'A-1', 55.0, OrderStatus::OnOrder], [$order->store, $order->order_number, $order->total(), $order->status()]);
        $this->assertSame(
            [[$filament->id, null, 2.0, 1000.0, 20.0], [null, $tool->id, 1.0, 1.0, 10.0]],
            $order->items->map(fn (OrderItem $item) => [$item->supply_id, $item->tool_id, $item->packages, $item->package_size, $item->package_cost])->all(),
        );
        $this->assertSame([0, 0.0, 2000.0], [Purchase::count(), $filament->totalStock(), $filament->quantityOnOrder()]);
    }

    public function test_a_new_tool_or_supply_can_be_added_from_an_order(): void
    {
        $order = $this->order();
        $this->item($order, $existing = Supply::factory()->create(), 1);
        $new = TestAction::make('createOption')->schemaComponent('item');

        $this->items($order)
            ->mountAction(TestAction::make(CreateAction::class)->table())
            ->mountAction($new)
            ->fillForm(['type' => 'supply', 'name' => $existing->name])
            ->callMountedAction()
            ->assertHasFormErrors(['name']);

        $this->items($order)
            ->mountAction(TestAction::make(CreateAction::class)->table())
            ->mountAction($new)
            ->fillForm(['type' => 'supply', 'name' => 'Copper tape', 'unit' => Unit::Feet])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->fillForm(['packages' => 12.5, 'package_cost' => 0.4])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertDispatched(OrderActions::CHANGED);

        $supply = Supply::query()->where('name', 'Copper tape')->sole();
        $this->assertSame([Unit::Feet, 12.5], [$supply->unit, $supply->quantityOnOrder()]);
    }

    public function test_shipping_and_tax_are_spread_by_price(): void
    {
        $order = $this->order(['shipping' => 8, 'tax' => 2]);
        $expensive = $this->item($order, Supply::factory()->create(), 1, 60);
        $cheap = $this->item($order, Supply::factory()->create(), 4, 10);
        $unknown = $this->item($order, Supply::factory()->create(), 5, null);

        $this->assertSame([66.0, 11.0, null], array_map($order->costWithExtras(...), [$expensive, $cheap, $unknown]));
        $this->assertSame(110.0, $order->total());

        $free = $this->order(['shipping' => 6]);
        $gift = $this->item($free, Supply::factory()->create(), 3, 0);
        $this->assertSame(2.0, $free->costWithExtras($gift));
    }

    public function test_receiving_puts_a_supply_in_stock_in_the_chosen_locations(): void
    {
        $order = $this->order(['shipping' => 6]);
        $item = $this->item($order, $filament = $this->filament(), 3, 20, 1000);
        $undo = Repeater::fake();

        $page = Livewire::test(EditOrder::class, ['record' => $order->id])
            ->mountAction('receive')
            ->assertSchemaStateSet(['rows' => [['order_item_id' => $item->id, 'packages' => 3.0, 'location_id' => null]]])
            ->fillForm(['rows' => [
                ['order_item_id' => $item->id, 'packages' => 1.5, 'location_id' => $this->drawer->id],
            ]])
            ->callMountedAction()
            ->assertHasFormErrors(['rows.0.packages' => 'integer'])
            ->fillForm(['rows' => [
                ['order_item_id' => $item->id, 'packages' => 2, 'location_id' => $this->drawer->id],
                ['order_item_id' => $item->id, 'packages' => 2, 'location_id' => $this->tote->id],
            ]])
            ->callMountedAction()
            ->assertNotified('Not saved');
        $this->assertSame(0, Purchase::count());

        $page->fillForm(['rows' => [
            ['order_item_id' => $item->id, 'packages' => 1, 'location_id' => $this->drawer->id],
            ['order_item_id' => $item->id, 'packages' => 1, 'location_id' => $this->tote->id],
        ]])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Received')
            ->assertSee('Partly received');
        $undo();

        $filament = $filament->fresh();
        $this->assertSame([1000.0, 1000.0, 1000.0], [$filament->stockAt($this->drawer->id), $filament->stockAt($this->tote->id), $filament->quantityOnOrder()]);
        $this->assertEqualsCanonicalizing([$this->drawer->id, $this->tote->id], $filament->locations->modelKeys());

        $purchase = $filament->purchases()->first();
        $this->assertSame([22.0, $order->store, $order->order_number], [$purchase->package_cost, $purchase->store, $purchase->order_number]);
        $this->assertTrue($purchase->purchased_on->isSameDay($order->ordered_on));
    }

    public function test_the_only_location_is_filled_in_and_a_row_can_be_split(): void
    {
        $supply = Supply::factory()->create();
        $supply->locations()->attach($this->drawer);
        $item = $this->item($order = $this->order(), $supply, 10);

        $page = Livewire::test(ListOrders::class)->mountAction(TestAction::make('receive')->table($order));
        $rows = $page->get('mountedActions.0.data.rows');
        $this->assertEquals([['order_item_id' => $item->id, 'packages' => 10, 'location_id' => $this->drawer->id]], array_values($rows));

        $page->callAction(TestAction::make('split')->schemaComponent('rows')->arguments(['item' => array_key_first($rows)]));
        $this->assertEquals(['order_item_id' => $item->id, 'packages' => null, 'location_id' => null], array_values($page->get('mountedActions.0.data.rows'))[1]);
    }

    public function test_a_received_tool_gets_the_location(): void
    {
        $tool = Tool::factory()->create();
        $tool->locations()->attach($this->tote);
        $item = $this->item($order = $this->order(), $tool, 2);

        $order->receive([['order_item_id' => $item->id, 'packages' => 1, 'location_id' => $this->drawer->id]]);

        $this->assertEqualsCanonicalizing([$this->drawer->id, $this->tote->id], $tool->fresh()->locations->modelKeys());
        $this->assertSame([1.0, 1.0], [$tool->purchases()->sole()->quantity, $tool->quantityOnOrder()]);
    }

    public function test_nothing_is_received_twice(): void
    {
        $item = $this->item($order = $this->order(), Supply::factory()->create(), 5);
        $rows = [['order_item_id' => $item->id, 'packages' => 5, 'location_id' => null]];
        $order->receive($rows);

        $this->assertThrows(fn () => Order::query()->sole()->receive($rows), MoreThanOrdered::class);
        $this->assertSame([1, OrderStatus::Received], [Purchase::count(), $order->status()]);
    }

    public function test_purchases_follow_changes_to_the_order(): void
    {
        $order = $this->order();
        $item = $this->item($order, $supply = Supply::factory()->create(), 10, 2);
        $order->receive([['order_item_id' => $item->id, 'packages' => 10, 'location_id' => null]]);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['shipping' => 5, 'order_number' => 'NEW'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([2.5, 'NEW'], [$supply->purchases()->sole()->package_cost, $supply->purchases()->sole()->order_number]);

        // Another item takes a part of the shipping.
        $this->item($order, Supply::factory()->create(), 1, 20);
        $this->assertSame(2.25, $supply->purchases()->sole()->package_cost);

        $this->items($order)
            ->callAction(TestAction::make(EditAction::class)->table($item), ['packages' => 9])
            ->assertHasFormErrors(['packages']);
        $this->items($order)
            ->callAction(TestAction::make(EditAction::class)->table($item), ['package_cost' => 6])
            ->assertHasNoFormErrors();
        $this->assertSame([6.375, $supply->id], [$supply->purchases()->sole()->package_cost, $item->fresh()->supply_id]);
    }

    public function test_deleting_a_received_purchase_puts_it_on_order_again(): void
    {
        $item = $this->item($order = $this->order(), $supply = Supply::factory()->create(), 5);
        $order->receive([['order_item_id' => $item->id, 'packages' => 5, 'location_id' => $this->drawer->id]]);
        $purchase = $supply->purchases()->sole();

        Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $supply->fresh(), 'pageClass' => EditSupply::class])
            ->assertActionHidden(TestAction::make(EditAction::class)->table($purchase))
            ->assertActionVisible(TestAction::make('order')->table($purchase))
            ->callAction(TestAction::make(DeleteAction::class)->table($purchase));

        $supply = $supply->fresh();
        $this->assertSame([0.0, 5.0], [$supply->totalStock(), $supply->quantityOnOrder()]);
    }

    public function test_items_can_be_canceled(): void
    {
        $order = $this->order(['shipping' => 5]);
        $item = $this->item($order, $supply = Supply::factory()->create(), 5, 2);
        $this->item($order, $other = Supply::factory()->create(), 1, 10);

        $this->items($order)
            ->callAction(TestAction::make('cancelItem')->table($item), ['packages' => 6])
            ->assertNotified('Not saved');
        $this->items($order)
            ->callAction(TestAction::make('cancelItem')->table($item), ['packages' => 1])
            ->assertHasNoFormErrors()
            ->assertDispatched(OrderActions::CHANGED);
        $this->assertSame([4.0, 0.0], [$supply->quantityOnOrder(), $supply->totalStock()]);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->callAction('cancelOrder')
            ->assertHasNoFormErrors()
            ->assertActionHidden('receive')
            ->assertActionHidden('cancelOrder');
        $order = $order->fresh();
        $this->assertSame([OrderStatus::Canceled, 5.0, 1.0], [$order->status(), ...$order->items->pluck('canceled_packages')]);

        $this->items($order)->callAction(TestAction::make('undoCancel')->table($item));
        $this->assertSame([5.0, 0.0], [$supply->fresh()->quantityOnOrder(), $other->quantityOnOrder()]);
    }

    public function test_open_orders_are_listed_with_late_ones_first(): void
    {
        [$someday, $soon, $late, $done] = array_map(
            fn (?int $days) => $this->order(['expected_on' => $days === null ? null : today()->addDays($days)]),
            [null, 3, -2, -5],
        );

        foreach (['Washers' => $someday, 'Magnets' => $soon, 'Hinges' => $late] as $name => $order) {
            $this->item($order, Supply::factory()->create(['name' => $name]), 1);
        }

        $item = $this->item($done, Supply::factory()->create(), 1);
        $done->receive([['order_item_id' => $item->id, 'packages' => 1, 'location_id' => null]]);

        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$late, $soon, $someday], inOrder: true)
            ->assertCanNotSeeTableRecords([$done])
            ->searchTable('magnet')
            ->assertCountTableRecords(1)
            ->searchTable()
            ->set('activeTab', 'all')
            ->assertCountTableRecords(4);

        $this->assertSame([true, false, false], [$late->isLate(), $soon->isLate(), $done->fresh()->isLate()]);
        $this->get('/')->assertSee('Late orders');
    }

    public function test_tools_and_supplies_show_what_is_on_order(): void
    {
        $order = $this->order(['expected_on' => today()->subDay()]);
        $this->item($order, $supply = Supply::factory()->create(), 40);
        $this->item($order, $tool = Tool::factory()->create(), 1);
        $idle = Supply::factory()->create();

        Livewire::test(ListSupplies::class)
            ->assertSee('40 pcs')
            ->assertSee('Late, expected')
            ->filterTable('on_order')
            ->assertCanSeeTableRecords([$supply])
            ->assertCanNotSeeTableRecords([$idle]);
        Livewire::test(ListTools::class)->assertSee('1 pc');
        Livewire::test(EditSupply::class, ['record' => $supply->id])->assertSee('0 pcs in stock, 40 pcs on order');

        Livewire::test(EditTool::class, ['record' => $tool->id])
            ->assertSee('1 pc on order')
            ->callAction(DeleteAction::class)
            ->assertNotified('Not deleted');
        $this->assertModelExists($tool);
    }

    public function test_deleting_an_order_or_a_supply_keeps_the_rest(): void
    {
        $order = $this->order(['shipping' => 4]);
        $item = $this->item($order, $supply = Supply::factory()->create(), 2, 10);
        $deleted = $this->item($order, $gone = Supply::factory()->create(), 1, 20);
        $order->receive([
            ['order_item_id' => $item->id, 'packages' => 2, 'location_id' => null],
            ['order_item_id' => $deleted->id, 'packages' => 1, 'location_id' => null],
        ]);

        $gone->delete();
        $order = $order->fresh();
        $this->assertSame([OrderStatus::Received, 44.0], [$order->status(), $order->total()]);
        $this->items($order)->assertSee('Deleted item');
        $this->assertSame(0, Order::query()->open()->count());

        Livewire::test(EditOrder::class, ['record' => $order->id])->callAction(DeleteAction::class);
        $this->assertSame([0, 0, 2.0], [Order::count(), OrderItem::count(), $supply->totalStock()]);
        $this->assertNull($supply->purchases()->sole()->order_item_id);
    }

    public function test_only_web_addresses_become_tracking_links(): void
    {
        $this->assertSame('https://example.com/1', $this->order(['tracking' => 'https://example.com/1'])->trackingLink());
        $this->assertNull($this->order(['tracking' => '1Z999'])->trackingLink());
        $this->assertNull($this->order(['tracking' => 'javascript:alert(1)'])->trackingLink());
    }
}
