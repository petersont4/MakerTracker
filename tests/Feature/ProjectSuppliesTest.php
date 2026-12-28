<?php

namespace Tests\Feature;

use App\Enums\StockChangeType;
use App\Enums\Unit;
use App\Exceptions\NotEnoughStock;
use App\Exceptions\ProjectIsComplete;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\SuppliesRelationManager;
use App\Filament\Resources\Projects\ToolsRelationManager;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Resources\Tools\Pages\EditTool;
use App\Filament\Resources\Tools\ProjectsRelationManager;
use App\Filament\Resources\Tools\ToolResource;
use App\Filament\Stock\StockHistoryRelationManager;
use App\Filament\Stock\StockRelationManager;
use App\Models\Location;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Purchase;
use App\Models\Spool;
use App\Models\StockChange;
use App\Models\Supply;
use App\Models\Tool;
use App\Models\User;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectSuppliesTest extends TestCase
{
    use RefreshDatabase;

    private Location $drawer;

    private Location $tote;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->drawer = Location::factory()->bin()->create(['name' => 'Drawer']);
        $this->tote = Location::factory()->bin()->create(['name' => 'Tote']);
        $this->project = Project::factory()->for(ProjectStatus::query()->where('name', 'In progress')->sole(), 'status')->create();
    }

    /** Pieces in the drawer: each purchase is how many and what one cost. */
    private function pieces(array ...$purchases): Supply
    {
        $supply = Supply::factory()->create();
        $supply->locations()->attach($this->drawer);

        foreach ($purchases as [$quantity, $cost]) {
            Purchase::factory()->for($supply)->create(['packages' => $quantity, 'package_cost' => $cost]);
        }

        return $supply;
    }

    /** Wire in the drawer: each purchase is one roll of 100 ft, and this is what it cost. */
    private function wire(?float ...$costs): Supply
    {
        $supply = Supply::factory()->create(['unit' => Unit::Feet, 'usual_location_id' => $this->drawer->id]);

        foreach ($costs as $cost) {
            Purchase::factory()->for($supply)->create(['packages' => 1, 'package_size' => 100, 'package_cost' => $cost]);
        }

        return $supply;
    }

    private function tab(string $manager = SuppliesRelationManager::class): Testable
    {
        return Livewire::test($manager, ['ownerRecord' => $this->project->fresh(), 'pageClass' => EditProject::class]);
    }

    /** @param  array<string, mixed>  $data */
    private function add(Supply $supply, array $data): Testable
    {
        return $this->tab()
            ->mountAction(TestAction::make('addSupply')->table())
            ->fillForm(['supply_id' => $supply->id])
            ->fillForm($data)
            ->callMountedAction();
    }

    private function use(): StockChange
    {
        return $this->project->uses()->sole();
    }

    private function complete(): void
    {
        $this->project->update(['project_status_id' => ProjectStatus::query()->where('name', 'Complete')->sole()->id]);
    }

    private function assertCost(float $expected): void
    {
        $this->assertEqualsWithDelta($expected, $this->project->fresh()->cost(), 0.0001);
    }

    public function test_adding_a_supply_takes_it_out_of_stock_at_the_highest_cost(): void
    {
        $supply = $this->pieces([10, 2], [3, 5]);

        // The only location is filled in.
        $this->add($supply, ['quantity' => 4, 'reason' => 'Lid'])->assertHasNoFormErrors()->assertNotified('Supply added');

        $this->assertSame(9.0, $supply->fresh()->stockAt($this->drawer->id));
        $this->assertSame([4.0, 'Lid', $this->drawer->id], [$this->use()->batchQuantity(), $this->use()->reason, $this->use()->location_id]);
        // The last one comes from the cheaper purchase.
        $this->assertCost(17);

        Livewire::test(EditProject::class, ['record' => $this->project->id])->assertSee('Cost: $17.00');
        Livewire::test(ListProjects::class)->assertSee('$17.00');
        $this->tab()->assertCanSeeTableRecords([$this->use()])->assertCountTableRecords(1)->assertSee('4 pcs')->assertSee('$17.00')->assertSee('Different costs');
    }

    public function test_the_cost_of_another_purchase_can_be_chosen(): void
    {
        $supply = $this->pieces([10, 2], [3, 5]);
        $cheap = $supply->purchases()->where('package_cost', 2)->sole();

        $this->add($supply, ['quantity' => 11, 'cost_purchase_id' => $cheap->id])->assertHasNoFormErrors();
        $this->assertCost(22);

        // The chosen one went first, so what is left are the expensive ones.
        $supply->useStock(2, $this->drawer->id, $this->project);
        $this->assertCost(32);
    }

    public function test_the_cost_is_only_asked_when_there_is_a_choice(): void
    {
        $page = $this->tab()->mountAction(TestAction::make('addSupply')->table());

        $page->fillForm(['supply_id' => $this->pieces([10, 2], [5, 2])->id])->assertFormFieldHidden('cost_purchase_id');
        $page->fillForm(['supply_id' => $this->pieces([10, 2], [5, 3])->id])->assertFormFieldVisible('cost_purchase_id')
            ->assertFormFieldHidden('spool_id')->assertFormFieldVisible('location');
        $page->fillForm(['supply_id' => $this->wire(10)->id])->assertFormFieldVisible('spool_id')->assertFormFieldHidden('location');
    }

    public function test_a_roll_is_used_from_the_project(): void
    {
        $supply = $this->wire(10, 30);
        [$first, $second] = $supply->spools()->orderBy('id')->get()->all();
        $supply->shrinkSpool($second, 60);

        // Only the amount is asked. The open roll is filled in, and another one can be chosen.
        $this->add($supply, ['quantity' => null])->assertHasFormErrors(['quantity' => 'required']);
        $this->add($supply, ['quantity' => 5])->assertHasNoFormErrors();
        $this->assertSame([100.0, 35.0], [$first->left(), $second->left()]);
        $supply->undoStockChange($this->use());

        $this->add($supply, ['spool_id' => $first->id, 'quantity' => 12.5])->assertHasNoFormErrors();
        $this->assertSame(87.5, $first->left());
        $this->assertCost(3.75);

        $this->tab()
            ->callAction(TestAction::make('edit')->table($this->use()), ['quantity' => 12.5, 'cost_purchase_id' => $first->purchase_id, 'reason' => 'Lamp'])
            ->assertHasNoFormErrors();
        $this->assertCost(1.25);
        $this->assertSame([87.5, 'Lamp'], [$first->left(), $this->use()->reason]);

        // Back to the highest.
        $this->tab()->callAction(TestAction::make('edit')->table($this->use()), ['cost_purchase_id' => null])->assertHasNoFormErrors();
        $this->assertCost(3.75);
    }

    public function test_no_more_is_used_than_there_is(): void
    {
        $supply = $this->pieces([3, 1]);

        $this->add($supply, ['quantity' => 1.5])->assertHasFormErrors(['quantity' => 'integer']);
        $this->add($supply, ['quantity' => 0])->assertHasFormErrors(['quantity' => 'gt']);
        $this->add($supply, ['quantity' => 4])->assertNotified('Not saved');
        $this->assertSame(0, $this->project->uses()->count());

        $this->add($supply, ['quantity' => 2]);
        $this->tab()->callAction(TestAction::make('edit')->table($this->use()), ['quantity' => 4])->assertNotified('Not saved');
        $this->assertSame([2.0, 1.0], [$this->use()->batchQuantity(), $supply->fresh()->totalStock()]);
    }

    public function test_the_message_says_how_much_is_available(): void
    {
        $messages = [[2.0, Unit::Pieces, 'Only 2 available.'], [1.0, Unit::Pieces, 'Only 1 available.'], [0.0, Unit::Pieces, 'None available.'], [25.0, Unit::Grams, 'Only 25 g available.'], [0.0, Unit::Feet, 'None available.']];

        foreach ($messages as [$quantity, $unit, $message]) {
            $this->assertSame($message, NotEnoughStock::onlyAvailable($quantity, $unit)->getMessage());
        }
    }

    public function test_an_edit_or_removal_puts_the_difference_back(): void
    {
        $supply = $this->pieces([10, 2], [3, 5]);
        $supply->useStock(4, $this->drawer->id, $this->project);
        $this->project->stockChanges()->update(['created_at' => now()->subDays(3)->startOfDay()]);

        $this->tab()->callAction(TestAction::make('edit')->table($this->use()), ['quantity' => 2])->assertHasNoFormErrors()->assertNotified('Saved');
        $this->assertSame([2.0, 11.0], [$this->use()->batchQuantity(), $supply->fresh()->totalStock()]);
        $this->assertCost(10);
        $this->assertEquals(now()->subDays(3)->startOfDay(), $this->use()->created_at);

        $this->tab()->callAction(TestAction::make('edit')->table($this->use()), ['quantity' => 13])->assertHasNoFormErrors();
        $this->assertCost(35);

        $this->tab()->callAction(TestAction::make('remove')->table($this->use()));
        $this->assertSame([0, 13.0], [$this->project->uses()->count(), $supply->fresh()->stockAt($this->drawer->id)]);
        $this->assertCost(0);
    }

    public function test_a_new_note_does_not_change_the_cost(): void
    {
        $supply = $this->pieces([10, 2]);
        $supply->useStock(4, $this->drawer->id, $this->project);
        Purchase::factory()->for($supply)->create(['packages' => 5, 'package_cost' => 9]);

        $this->tab()->callAction(TestAction::make('edit')->table($this->use()), ['reason' => 'Lid'])->assertHasNoFormErrors();
        $this->assertSame('Lid', $this->use()->reason);
        $this->assertCost(8);
    }

    public function test_what_was_used_from_a_roll_can_be_corrected_until_it_is_counted(): void
    {
        $supply = $this->wire(10);
        $roll = $supply->spools()->sole();
        $supply->useFromSpool($roll, 30, project: $this->project);
        $supply->moveSpool($roll, $this->tote->id);
        $supply->useFromSpool($roll->fresh(), 20, project: Project::factory()->create());

        // It was moved and used since. All of it is in the new location.
        $this->tab()->callAction(TestAction::make('edit')->table($this->use()), ['quantity' => 10])->assertHasNoFormErrors()->assertNotified('Saved');
        $this->assertSame([70.0, 0.0, 70.0], [$roll->left(), $supply->fresh()->stockAt($this->drawer->id), $supply->fresh()->stockAt($this->tote->id)]);

        $supply->countSpool($roll->fresh(), 65, 'Lost');
        foreach (['edit' => ['quantity' => 5], 'remove' => []] as $action => $data) {
            $this->tab()->callAction(TestAction::make($action)->table($this->use()), $data)->assertNotified('Not saved');
        }
        $this->assertSame([65.0, 10.0], [$roll->left(), $this->use()->batchQuantity()]);

        // The note still can, because that doesn't change how much there is.
        $this->tab()->callAction(TestAction::make('edit')->table($this->use()), ['reason' => 'Lamp'])->assertHasNoFormErrors();
        $this->assertSame('Lamp', $this->use()->reason);
    }

    public function test_an_unknown_cost_counts_as_nothing_and_is_marked(): void
    {
        $this->pieces([5, null])->useStock(2, $this->drawer->id, $this->project);
        $this->pieces([5, 1.5])->useStock(2, $this->drawer->id, $this->project);

        Livewire::test(EditProject::class, ['record' => $this->project->id])->assertSee('Cost: $3.00');
        $this->tab()->assertSee('Unknown');
    }

    public function test_a_complete_project_does_not_change(): void
    {
        $supply = $this->pieces([5, 2]);
        $supply->useStock(2, $this->drawer->id, $this->project);
        $tool = Tool::factory()->create();
        $this->project->tools()->attach($tool);
        $this->complete();

        $this->tab()
            ->assertActionHidden(TestAction::make('addSupply')->table())
            ->assertActionHidden(TestAction::make('edit')->table($this->use()))
            ->assertActionHidden(TestAction::make('remove')->table($this->use()))
            ->assertSee(SuppliesRelationManager::COMPLETE);
        $this->tab(ToolsRelationManager::class)
            ->assertActionHidden(TestAction::make(AttachAction::class)->table())
            ->assertActionHidden(TestAction::make(DetachAction::class)->table($tool));

        // Not from the supply either.
        Livewire::test(StockHistoryRelationManager::class, ['ownerRecord' => $supply->fresh(), 'pageClass' => EditSupply::class])
            ->callAction(TestAction::make('undo')->table($this->use()))
            ->assertNotified('Not saved');
        $this->assertSame(3.0, $supply->fresh()->totalStock());

        $this->expectException(ProjectIsComplete::class);
        $supply->useStock(1, $this->drawer->id, $this->project);
    }

    public function test_pieces_are_used_from_the_page_of_the_supply_too(): void
    {
        $supply = $this->pieces([5, 2]);
        $tab = fn () => Livewire::test(StockRelationManager::class, ['ownerRecord' => $supply->fresh(), 'pageClass' => EditSupply::class]);
        $use = TestAction::make('use')->table((string) $this->drawer->id);

        $tab()->callAction($use, ['quantity' => 2])->assertHasFormErrors(['project_id' => 'required']);
        $tab()->callAction($use, ['quantity' => 6, 'project_id' => $this->project->id])->assertNotified('Not saved');
        $tab()->callAction($use, ['quantity' => 2, 'project_id' => $this->project->id])->assertHasNoFormErrors()->assertNotified('Use saved');

        $this->assertSame([2.0, StockChangeType::Used], [$this->use()->batchQuantity(), $this->use()->type]);
        Livewire::test(StockHistoryRelationManager::class, ['ownerRecord' => $supply->fresh(), 'pageClass' => EditSupply::class])->assertSee($this->project->name);
    }

    public function test_tools_are_added_and_show_their_projects(): void
    {
        [$iron, $cutters] = Tool::factory()->count(2)->create()->all();

        $this->tab(ToolsRelationManager::class)
            ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => [$iron->id, $cutters->id]])
            ->assertHasNoFormErrors()
            ->assertCanSeeTableRecords([$iron, $cutters])
            ->callAction(TestAction::make(DetachAction::class)->table($cutters));
        $this->assertSame([$iron->id], $this->project->tools()->pluck('tools.id')->all());

        $projects = fn (Tool $tool) => Livewire::test(ProjectsRelationManager::class, ['ownerRecord' => $tool, 'pageClass' => EditTool::class]);
        $projects($iron)->assertCanSeeTableRecords([$this->project]);
        $projects($cutters)->assertCanNotSeeTableRecords([$this->project]);

        // Only the link goes with either of them.
        $iron->delete();
        $this->assertModelExists($this->project);
        $this->assertSame(0, $this->project->tools()->count());
    }

    public function test_the_pages_open(): void
    {
        $tool = Tool::factory()->create();
        $this->project->tools()->attach($tool);
        $this->wire(10)->useFromSpool(Spool::query()->sole(), 5, project: $this->project);

        $this->get(ProjectResource::getUrl('edit', ['record' => $this->project]))->assertOk();
        $this->get(ToolResource::getUrl('edit', ['record' => $tool]))->assertOk();
    }
}
