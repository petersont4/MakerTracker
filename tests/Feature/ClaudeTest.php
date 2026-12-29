<?php

namespace Tests\Feature;

use App\Enums\StockChangeType;
use App\Enums\Unit;
use App\Filament\Pages\ConnectClaude;
use App\Mcp\Action;
use App\Mcp\Lookups;
use App\Mcp\Tools;
use App\Models\Customer;
use App\Models\FilamentBrand;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Order;
use App\Models\PackageType;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Purchase;
use App\Models\Supply;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class ClaudeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ?string $token = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    // Connecting

    /** @param  array<string, mixed>  $params */
    private function send(?string $token, string $method, array $params = [], string $ip = '192.168.1.20'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withHeaders($token === null ? [] : ['Authorization' => "Bearer {$token}"])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]);
    }

    public function test_claude_connects_with_a_token_from_the_own_network(): void
    {
        $token = $this->user->createClaudeToken();

        $this->send($token, 'initialize', ['protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'claude', 'version' => '1']])
            ->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'MakerTracker')
            ->assertJsonPath('result.serverInfo.version', config('app.version'));

        $supply = Supply::factory()->create();
        $this->send($token, 'tools/call', ['name' => 'save-purchase', 'arguments' => ['supply_id' => $supply->id, 'quantity' => 5]])
            ->assertOk()
            ->assertJsonPath('result.isError', false);

        // It is saved by the account of the token.
        $this->assertSame($this->user->id, $supply->stockChanges()->sole()->user_id);
    }

    public function test_others_cant_connect(): void
    {
        $token = $this->user->createClaudeToken();

        $this->send(null, 'tools/list')->assertUnauthorized();
        $this->send('wrong', 'tools/list')->assertUnauthorized();
        $this->send($token, 'tools/list', ip: '203.0.113.5')->assertForbidden();

        $newToken = $this->user->createClaudeToken();
        $this->refreshGuards();
        $this->send($token, 'tools/list')->assertUnauthorized();

        $this->user->update(['is_active' => false]);
        $this->refreshGuards();
        $this->send($newToken, 'tools/list')->assertUnauthorized();

        $this->user->update(['is_active' => true]);
        $this->user->removeClaudeToken();
        $this->refreshGuards();
        $this->send($newToken, 'tools/list')->assertUnauthorized();
    }

    /** Each request has a new one outside of the tests. */
    private function refreshGuards(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_only_lookups_say_that_they_change_nothing_and_nothing_deletes(): void
    {
        $tools = collect($this->send($this->user->createClaudeToken(), 'tools/list')->assertOk()->json('result.tools'));

        $this->assertCount(32, $tools);

        foreach ($tools as $tool) {
            $isLookup = str_starts_with($tool['name'], 'list-') || str_starts_with($tool['name'], 'show-');
            $this->assertSame($isLookup, $tool['annotations']['readOnlyHint'] ?? false, $tool['name']);
            $this->assertDoesNotMatchRegularExpression('/delete|remove|invoice.*save|payment|setting/', $tool['name']);
        }
    }

    public function test_the_page_makes_a_token_and_the_extension(): void
    {
        $this->actingAs($this->user);
        $this->get(ConnectClaude::getUrl())->assertOk()->assertSee('Create token');

        $page = Livewire::test(ConnectClaude::class)
            ->callAction('createToken')
            ->assertSee('Copy it now');
        $this->assertSame(hash('sha256', $page->get('token')), $this->user->fresh()->claude_token);

        $page->callAction('download')->assertFileDownloaded('makertracker.mcpb');
        $path = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, base64_decode($page->effects['download']['content']));
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertSame(url('/'), json_decode($zip->getFromName('manifest.json'), true)['user_config']['url']['default']);
        $this->assertNotFalse($zip->getFromName('server.js'));
        unlink($path);

        $page->callAction('turnOff')->assertDontSee('Copy it now');
        $this->assertNull($this->user->fresh()->claude_token);
    }

    // What it can do

    /**
     * @param  class-string<Action>  $action
     * @param  array<string, mixed>  $input
     */
    private function callTool(string $action, array $input): TestResponse
    {
        $this->token ??= $this->user->createClaudeToken();

        return $this->send($this->token, 'tools/call', ['name' => app($action)->name(), 'arguments' => (object) $input])->assertOk();
    }

    /**
     * @param  class-string<Action>  $action
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function ask(string $action, array $input = []): array
    {
        $result = $this->callTool($action, $input)->json('result');
        $this->assertFalse($result['isError'], $result['content'][0]['text']);

        return json_decode($result['content'][0]['text'], true);
    }

    /**
     * @param  class-string<Action>  $action
     * @param  array<string, mixed>  $input
     */
    private function assertRefused(string $message, string $action, array $input): void
    {
        $result = $this->callTool($action, $input)->json('result');
        $this->assertTrue($result['isError'], $result['content'][0]['text']);
        $this->assertStringContainsString($message, $result['content'][0]['text']);
    }

    private function bin(string $name): Location
    {
        return Location::factory()->bin()->create(['name' => $name]);
    }

    private function buy(Supply $supply, float $quantity, float $cost = 1, float $size = 1): Purchase
    {
        return $supply->purchases()->create(['packages' => $quantity, 'package_size' => $size, 'package_cost' => $cost])->refresh();
    }

    private function wire(): Supply
    {
        return Supply::factory()->create(['unit' => Unit::Feet, 'package_type_id' => PackageType::query()->where('name', 'roll')->value('id')]);
    }

    private function completeProject(): Project
    {
        return Project::factory()->create(['project_status_id' => ProjectStatus::query()->where('is_complete', true)->value('id')]);
    }

    public function test_adding_and_changing_a_supply(): void
    {
        $bin = $this->bin('Nuts');

        $this->assertRefused('There is no category called Hardware', Tools\SaveSupply::class, ['name' => 'M3 nut', 'category' => 'Hardware']);
        $this->assertDatabaseCount('supplies', 0);

        $supply = $this->ask(Tools\SaveSupply::class, ['name' => ' M3 nut ', 'category' => 'Hardware', 'add_choices' => true, 'minimum_stock' => 20, 'location_ids' => [$bin->id]]);
        $this->assertSame('M3 nut', $supply['name']);
        $this->assertSame(['category Hardware'], $supply['also_added']);
        $this->assertTrue($supply['is_low']);
        $this->assertSame([$bin->fullNameWithPosition()], $supply['locations']);

        $this->assertRefused("with id {$supply['id']}", Tools\SaveSupply::class, ['name' => 'm3 NUT']);

        // What isn't given stays as it is.
        $changed = $this->ask(Tools\SaveSupply::class, ['id' => $supply['id'], 'notes' => 'Steel']);
        $this->assertSame(['M3 nut', 'Hardware', 'Steel'], [$changed['name'], $changed['category'], $changed['notes']]);

        $this->ask(Tools\SavePurchase::class, ['supply_id' => $supply['id'], 'quantity' => 50, 'cost' => 0.05]);
        $this->assertRefused('still has 50 pcs', Tools\SaveSupply::class, ['id' => $supply['id'], 'location_ids' => []]);
        $this->assertRefused('can\'t change between pieces', Tools\SaveSupply::class, ['id' => $supply['id'], 'unit' => 'feet']);
        $this->assertRefused('Unknown: price', Tools\SaveSupply::class, ['id' => $supply['id'], 'price' => 1]);
    }

    public function test_adding_filament(): void
    {
        $bin = $this->bin('Row');
        $input = ['filament_brand' => 'Overture', 'filament_material' => 'PLA', 'filament_color' => 'Black'];

        $this->assertRefused('instead of name', Tools\SaveSupply::class, ['name' => 'Black PLA', ...$input]);
        $this->assertRefused('needs a brand, material and color', Tools\SaveSupply::class, ['filament_material' => 'PLA']);

        $filament = $this->ask(Tools\SaveSupply::class, [...$input, 'add_choices' => true, 'location_ids' => [$bin->id]]);
        $this->assertSame('Overture PLA Black', $filament['name']);
        $this->assertSame('grams', $filament['unit']);
        $this->assertRefused('already a supply', Tools\SaveSupply::class, $input);

        $purchase = $this->ask(Tools\SavePurchase::class, ['supply_id' => $filament['id'], 'quantity' => 2, 'package_size' => 1000, 'cost' => 20]);
        $this->assertCount(2, $purchase['spool_ids']);

        $brand = FilamentBrand::query()->where('name', 'Overture')->sole();
        $empty = $brand->emptySpools()->create(['name' => 'Plastic', 'weight' => 200]);
        $weigh = ['spool_id' => $purchase['spool_ids'][0], 'scale_weight' => 1100, 'empty_spool_id' => $empty->id];
        $this->assertRefused('100 g less than recorded', Tools\CountStock::class, $weigh);
        $this->assertSame(900, $this->ask(Tools\CountStock::class, [...$weigh, 'reason' => 'Test print'])['left']);
        $this->assertRefused('Filament is weighed', Tools\CountStock::class, ['spool_id' => $purchase['spool_ids'][0], 'quantity' => 5]);
        $this->assertSame(0, $this->ask(Tools\CountStock::class, ['spool_id' => $purchase['spool_ids'][0], 'quantity' => 0, 'reason' => 'Tangled'])['left']);

        $shown = $this->ask(Lookups\ShowSupply::class, ['id' => $filament['id']]);
        $this->assertCount(1, $shown['spools']);
        $this->assertSame('Black', $shown['filament']['color']);
    }

    public function test_locations_follow_the_same_rules_as_the_form(): void
    {
        $board = $this->ask(Tools\SaveLocation::class, ['type' => 'board', 'name' => 'Wall', 'grid_columns' => 10, 'grid_rows' => 10]);
        $drawer = $this->ask(Tools\SaveLocation::class, ['type' => 'drawer', 'parent_id' => $board['id'], 'name' => 'M3', 'width' => 4, 'height' => 2]);
        $this->assertSame([1, 1], [$drawer['row'], $drawer['column']]);

        $next = $this->ask(Tools\SaveLocation::class, ['type' => 'drawer', 'parent_id' => $board['id'], 'width' => 4, 'height' => 2]);
        $this->assertSame('Wall > Row 1, Column 5', $next['name']);

        $this->assertRefused('is in the way', Tools\SaveLocation::class, ['id' => $next['id'], 'column' => 3]);
        $this->assertRefused('past the edge', Tools\SaveLocation::class, ['id' => $next['id'], 'column' => 8]);
        $this->assertRefused('Move or delete it first', Tools\SaveLocation::class, ['id' => $board['id'], 'grid_columns' => 6]);
        $this->assertRefused('has no compartments', Tools\SaveLocation::class, ['type' => 'compartment', 'parent_id' => $drawer['id']]);
        $this->assertRefused('goes inside a wall board', Tools\SaveLocation::class, ['type' => 'drawer']);
        $this->assertRefused('isn\'t inside another location', Tools\SaveLocation::class, ['type' => 'shelving', 'name' => 'A', 'parent_id' => $board['id']]);
        $this->assertRefused('already one with this name', Tools\SaveLocation::class, ['type' => 'board', 'name' => 'Wall', 'grid_columns' => 5, 'grid_rows' => 5]);
        $this->assertRefused('doesn\'t have row', Tools\SaveLocation::class, ['type' => 'shelving', 'name' => 'A', 'row' => 1]);

        $this->assertSame(1, $this->ask(Lookups\ListLocations::class, ['search' => 'm3 wall'])['total']);
        $this->assertCount(2, $this->ask(Lookups\ShowLocation::class, ['id' => $board['id']])['inside']);
    }

    public function test_an_order_is_added_once_and_received(): void
    {
        $bin = $this->bin('Screws');
        $screw = Supply::factory()->create(['name' => 'Screw']);
        $wire = $this->wire();
        $iron = Tool::factory()->create();
        $input = ['store' => 'Amazon', 'order_number' => '112-1', 'date' => '2026-12-01', 'shipping' => 5, 'tax' => 5, 'items' => [
            ['supply_id' => $screw->id, 'quantity' => 100, 'cost' => 0.2],
            ['supply_id' => $wire->id, 'quantity' => 2, 'package_size' => 25, 'cost' => 10],
            ['tool_id' => $iron->id, 'quantity' => 1, 'cost' => 60],
        ]];

        // Nothing is saved when one of the items is wrong.
        $this->assertRefused('Item 1: Screw has no package type', Tools\SaveOrder::class, ['items' => [['supply_id' => $screw->id, 'quantity' => 1, 'package_size' => 100]]] + $input);
        $this->assertRefused('Unknown: items.*.price', Tools\SaveOrder::class, ['items' => [['supply_id' => $screw->id, 'quantity' => 1, 'price' => 3]]] + $input);
        $this->assertDatabaseCount('orders', 0);

        $order = $this->ask(Tools\SaveOrder::class, $input);
        $this->assertSame(110, $order['total']);
        $this->assertCount(3, $order['items']);

        $this->assertRefused('already an order with this number', Tools\SaveOrder::class, ['store' => 'Amazon.com', 'order_number' => '#112-1'] + $input);
        $this->assertRefused('already an order with this number', Tools\SavePurchase::class, ['supply_id' => $screw->id, 'quantity' => 1, 'order_number' => '112-1']);
        $this->ask(Tools\SaveOrder::class, ['id' => $order['id'], 'order_number' => '112-1', 'notes' => 'Gift']);
        $this->assertSame(1, $this->ask(Lookups\ListOrders::class, ['search' => '112-1'])['total']);

        $this->assertRefused('Give a location_id for Screw', Tools\ReceiveOrder::class, ['order_id' => $order['id']]);
        $received = $this->ask(Tools\ReceiveOrder::class, ['order_id' => $order['id'], 'items' => [
            ['order_item_id' => $order['items'][0]['order_item_id'], 'quantity' => 60, 'location_id' => $bin->id],
            ['order_item_id' => $order['items'][1]['order_item_id'], 'location_id' => null],
        ]]);
        $this->assertCount(2, $received['spool_ids']);
        $this->assertSame(60.0, $screw->fresh()->stockAt($bin->id));
        $this->assertEqualsWithDelta(0.22, $screw->purchases()->sole()->package_cost, 0.0001);

        $this->assertRefused('Only 40 pcs', Tools\ReceiveOrder::class, ['order_id' => $order['id'], 'items' => [['order_item_id' => $order['items'][0]['order_item_id'], 'quantity' => 41]]]);
        $this->assertRefused('received or canceled already', Tools\SaveOrderItem::class, ['id' => $order['items'][0]['order_item_id'], 'quantity' => 50]);
        $this->ask(Tools\CancelOrderItem::class, ['order_item_id' => $order['items'][0]['order_item_id'], 'note' => 'Refunded']);
        $this->ask(Tools\ReceiveOrder::class, ['order_id' => $order['id']]);
        $this->assertFalse(Order::query()->sole()->isOpen());
        $this->assertSame(0, $this->ask(Lookups\ListOrders::class, ['only_open' => true])['total']);
    }

    public function test_changing_an_order_item_keeps_the_order_lists_right(): void
    {
        [$screw, $nut] = Supply::factory()->count(2)->create();
        $project = Project::factory()->create(['name' => 'Lamp']);
        $this->ask(Tools\SetNeededSupply::class, ['project_id' => $project->id, 'supply_id' => $screw->id, 'quantity' => 8]);
        $this->assertSame('Lamp', $this->ask(Lookups\ShowOrderLists::class)[0]['list']);

        $order = $this->ask(Tools\SaveOrder::class, ['store' => 'Shop', 'items' => [['supply_id' => $screw->id, 'quantity' => 10]]]);
        $this->assertSame(['Lamp'], $order['items'][0]['for_projects']);
        $this->assertSame([], $this->ask(Lookups\ShowOrderLists::class));
        $id = $order['items'][0]['order_item_id'];

        $this->assertSame(['Lamp'], $this->ask(Tools\SaveOrderItem::class, ['id' => $id, 'cost' => 2])['items'][0]['for_projects']);
        $this->assertRefused('Ask whether it is still needed', Tools\CancelOrderItem::class, ['order_item_id' => $id]);
        $this->assertRefused('8 pcs on order already', Tools\SetNeededSupply::class, ['project_id' => $project->id, 'supply_id' => $screw->id, 'quantity' => 5]);

        $changed = $this->ask(Tools\SaveOrderItem::class, ['id' => $id, 'supply_id' => $nut->id])['items'][0];
        $this->assertSame([$nut->id, [], 2], [$changed['supply_id'], $changed['for_projects'], $changed['cost']]);
        $this->assertSame(8.0, $project->neededSupplies()->sole()->to_order);

        $this->assertCount(2, $this->ask(Tools\SaveOrderItem::class, ['order_id' => $order['id'], 'supply_id' => $screw->id, 'quantity' => 8])['items']);
    }

    public function test_stock_of_pieces(): void
    {
        [$drawer, $tote] = [$this->bin('Drawer'), $this->bin('Tote')];
        $supply = Supply::factory()->create();
        $supply->locations()->attach($drawer);
        $this->buy($supply, 10);

        $this->assertRefused('4 pcs less than recorded', Tools\CountStock::class, ['supply_id' => $supply->id, 'quantity' => 6]);
        $this->assertSame(['shrink' => 4], $this->ask(Tools\CountStock::class, ['supply_id' => $supply->id, 'quantity' => 6, 'reason' => 'Lost'])['changes']);
        $this->assertSame(['found' => 2], $this->ask(Tools\CountStock::class, ['supply_id' => $supply->id, 'quantity' => 8])['changes']);
        $this->assertRefused('whole pieces', Tools\CountStock::class, ['supply_id' => $supply->id, 'quantity' => 8.5]);

        $this->ask(Tools\MoveStock::class, ['supply_id' => $supply->id, 'quantity' => 3, 'to_location_id' => $tote->id]);
        $this->assertSame([5.0, 3.0], [$supply->fresh()->stockAt($drawer->id), $supply->fresh()->stockAt($tote->id)]);

        $this->assertRefused('Say which location_id', Tools\ShrinkStock::class, ['supply_id' => $supply->id, 'quantity' => 1, 'reason' => 'Broken']);
        $this->assertRefused('reason', Tools\ShrinkStock::class, ['supply_id' => $supply->id, 'quantity' => 1, 'location_id' => $tote->id]);
        $this->assertRefused('Only 3 available', Tools\ShrinkStock::class, ['supply_id' => $supply->id, 'quantity' => 4, 'location_id' => $tote->id, 'reason' => 'Broken']);
        $this->ask(Tools\ShrinkStock::class, ['supply_id' => $supply->id, 'quantity' => 3, 'location_id' => $tote->id, 'reason' => 'Broken']);

        // The tote is empty now, but it can be meant when counting.
        $this->assertRefused('Say which location_id', Tools\CountStock::class, ['supply_id' => $supply->id, 'quantity' => 4]);
        $this->assertSame(['Broken', 'Lost'], $this->ask(Lookups\ListChoices::class)['shrink_reasons']);
        $this->assertSame(2, $supply->stockChanges()->where('type', StockChangeType::Shrink)->distinct()->count('batch'));
    }

    public function test_stock_on_rolls(): void
    {
        $bin = $this->bin('Rolls');
        $wire = $this->wire();
        $this->buy($wire, 2, 10, 25);
        [$first, $second] = $wire->spools()->orderBy('id')->pluck('id');

        $this->assertRefused('Say which spool_id', Tools\ShrinkStock::class, ['supply_id' => $wire->id, 'quantity' => 1, 'reason' => 'Lost']);
        $this->ask(Tools\ShrinkStock::class, ['spool_id' => $first, 'quantity' => 1.5, 'reason' => 'Lost']);
        $this->assertSame(23, $this->ask(Tools\CountStock::class, ['spool_id' => $first, 'quantity' => 23, 'reason' => 'Lost'])['left']);
        $this->assertSame($bin->id, $this->ask(Tools\MoveStock::class, ['spool_id' => $second, 'to_location_id' => $bin->id])['location']['id']);
        $this->assertSame(48.0, $wire->fresh()->totalStock());
    }

    public function test_using_supplies_for_a_project(): void
    {
        $supply = Supply::factory()->create(['name' => 'Screw']);
        $this->buy($supply, 10, 2);
        [$lamp, $box] = [Project::factory()->create(['name' => 'Lamp']), Project::factory()->create(['name' => 'Box'])];

        $this->assertRefused('project id field is required', Tools\UseSupply::class, ['supply_id' => $supply->id, 'quantity' => 1]);
        $use = $this->ask(Tools\UseSupply::class, ['project_id' => $lamp->id, 'supply_id' => $supply->id, 'quantity' => 4, 'note' => 'Lid']);
        $this->assertSame(8, $use['project_cost']);

        $corrected = $this->ask(Tools\UseSupply::class, ['use_id' => $use['saved']['use_id'], 'quantity' => 3]);
        $this->assertSame([3, 'Lid', 6], [$corrected['saved']['quantity'], $corrected['saved']['note'], $corrected['project_cost']]);
        $this->assertSame('Base', $this->ask(Tools\UseSupply::class, ['use_id' => $corrected['saved']['use_id'], 'note' => 'Base'])['saved']['note']);
        $this->assertSame(7.0, $supply->fresh()->totalStock());

        $this->ask(Tools\SetNeededSupply::class, ['project_id' => $box->id, 'supply_id' => $supply->id, 'quantity' => 6]);
        $this->assertRefused('1 pc set aside for Box', Tools\UseSupply::class, ['project_id' => $lamp->id, 'supply_id' => $supply->id, 'quantity' => 2]);
        $this->assertSame('1 pc back on the order list of Box.', $this->ask(Tools\UseSupply::class, ['project_id' => $lamp->id, 'supply_id' => $supply->id, 'quantity' => 2, 'use_anyway' => true])['back_on_order_lists']);
        $this->assertRefused('Only 5 available', Tools\UseSupply::class, ['project_id' => $lamp->id, 'supply_id' => $supply->id, 'quantity' => 6]);
    }

    public function test_projects_hours_and_customers(): void
    {
        $customer = $this->ask(Tools\SaveCustomer::class, ['name' => 'Sam']);
        $project = $this->ask(Tools\SaveProject::class, ['name' => 'Lamp', 'customer_id' => $customer['id'], 'labor_rate' => 30]);
        $this->assertSame('Sam', $project['customer']);

        $hours = $this->ask(Tools\LogHours::class, ['project_id' => $project['id'], 'hours' => 1, 'minutes' => 30]);
        $this->assertSame(45, $hours['project_cost']);
        $this->assertSame(60, $this->ask(Tools\LogHours::class, ['hours_id' => $hours['saved']['hours_id'], 'hours' => 2])['project_cost']);

        $tool = Tool::factory()->create();
        $this->assertRefused('isn\'t a printer', Tools\LogHours::class, ['project_id' => $project['id'], 'printer_id' => $tool->id, 'hours' => 1]);
        $printer = $this->ask(Tools\SaveTool::class, ['name' => 'Printer', 'is_printer' => true, 'hourly_rate' => 2]);
        $this->assertSame(64, $this->ask(Tools\LogHours::class, ['project_id' => $project['id'], 'printer_id' => $printer['id'], 'hours' => 2])['project_cost']);
        $this->ask(Tools\AddProjectTools::class, ['project_id' => $project['id'], 'tool_ids' => [$tool->id]]);
        $this->assertSame([['type' => 'Labor', 'expected' => '5 h', 'logged' => '2 h']], $this->ask(Tools\SetExpectedHours::class, ['project_id' => $project['id'], 'hours' => 5])['expected_hours']);

        $shown = $this->ask(Lookups\ShowProject::class, ['id' => $project['id']]);
        $this->assertCount(2, $shown['tools']);
        $this->assertCount(2, $shown['hours']);

        $this->assertRefused('There is no status called Done', Tools\SaveProject::class, ['id' => $project['id'], 'status' => 'Done']);
        $this->assertTrue($this->ask(Tools\SaveProject::class, ['id' => $project['id'], 'status' => 'complete'])['is_complete']);

        Invoice::createFor(Project::query()->findOrFail($project['id']), today(), null);
        $this->assertSame(1, $this->ask(Lookups\ListInvoices::class)['total']);
        $this->assertSame(1001, $this->ask(Lookups\ShowProject::class, ['id' => $project['id']])['invoice']['number']);
        $this->assertRefused('has invoice 1001', Tools\SaveProject::class, ['id' => $project['id'], 'status' => 'In progress']);
    }

    public function test_nothing_changes_on_a_complete_project(): void
    {
        $project = $this->completeProject();
        $supply = Supply::factory()->create();
        $this->buy($supply, 10);

        foreach ([
            [Tools\UseSupply::class, ['supply_id' => $supply->id, 'quantity' => 1]],
            [Tools\SetNeededSupply::class, ['supply_id' => $supply->id, 'quantity' => 1]],
            [Tools\LogHours::class, ['hours' => 1]],
            [Tools\SetExpectedHours::class, ['hours' => 1]],
            [Tools\AddProjectTools::class, ['tool_ids' => [Tool::factory()->create()->id]]],
        ] as [$tool, $input]) {
            $this->assertRefused('is complete. Change its status first', $tool, ['project_id' => $project->id, ...$input]);
        }

        $this->assertRefused('is complete', Tools\SaveProject::class, ['id' => $project->id, 'labor_rate' => 5]);
    }

    public function test_purchases_can_change_but_not_the_ones_from_an_order(): void
    {
        $supply = Supply::factory()->create();
        $purchase = $this->ask(Tools\SavePurchase::class, ['supply_id' => $supply->id, 'quantity' => 5, 'store' => 'Shop', 'order_number' => '7', 'date' => null]);
        $this->assertNull($purchase['saved']['date']);
        $this->assertRefused('already a purchase', Tools\SavePurchase::class, ['supply_id' => $supply->id, 'quantity' => 5, 'order_number' => '7']);
        // Another item from the same receipt.
        $this->ask(Tools\SavePurchase::class, ['supply_id' => Supply::factory()->create()->id, 'quantity' => 5, 'order_number' => '7']);

        $this->assertSame(8, $this->ask(Tools\SavePurchase::class, ['id' => $purchase['saved']['purchase_id'], 'quantity' => 8])['supply']['in_stock']);

        $order = $this->ask(Tools\SaveOrder::class, ['store' => 'Shop', 'items' => [['supply_id' => $supply->id, 'quantity' => 1]]]);
        $this->ask(Tools\ReceiveOrder::class, ['order_id' => $order['id'], 'items' => [['order_item_id' => $order['items'][0]['order_item_id'], 'location_id' => null]]]);
        $this->assertRefused('This came from an order', Tools\SavePurchase::class, ['id' => $supply->purchases()->latest('id')->value('id'), 'quantity' => 2]);
    }

    public function test_the_lists_can_be_searched(): void
    {
        $bin = $this->bin('Drawer');
        $supply = Supply::factory()->create(['name' => 'Hex nut M3', 'minimum_stock' => 5]);
        $supply->locations()->attach($bin);
        Supply::factory()->create(['name' => 'Hex bolt']);
        $tool = Tool::factory()->create(['name' => 'Hex key']);
        $tool->locations()->attach($bin);
        Customer::factory()->create(['name' => 'Alex']);
        Project::factory()->create(['name' => 'Desk']);
        $this->completeProject();

        $this->assertSame($supply->id, $this->ask(Lookups\ListSupplies::class, ['search' => 'm3 hex'])['results'][0]['id']);
        $this->assertSame(1, $this->ask(Lookups\ListSupplies::class, ['location_id' => $bin->id])['total']);
        $this->assertSame(1, $this->ask(Lookups\ListSupplies::class, ['only_low' => true])['total']);
        $this->assertSame(0, $this->ask(Lookups\ListSupplies::class, ['only_on_order' => true])['total']);
        $this->assertSame(1, $this->ask(Lookups\ListTools::class, ['search' => 'key'])['total']);
        $this->assertSame($tool->id, $this->ask(Lookups\ShowTool::class, ['id' => $tool->id])['id']);
        $this->assertSame(1, $this->ask(Lookups\ListCustomers::class, ['search' => 'alex'])['total']);
        $this->assertSame(1, $this->ask(Lookups\ListProjects::class, ['only_open' => true])['total']);
        $this->assertRefused('Look it up first', Lookups\ShowSupply::class, ['id' => 999]);
    }
}
