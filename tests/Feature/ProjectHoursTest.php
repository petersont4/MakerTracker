<?php

namespace Tests\Feature;

use App\Exceptions\ProjectIsComplete;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\Projects\LaborRelationManager;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\PrinterHoursRelationManager;
use App\Filament\Resources\Tools\Pages\CreateTool;
use App\Filament\Resources\Tools\Pages\EditTool;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\SiteSetting;
use App\Models\TimeEntry;
use App\Models\Tool;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProjectHoursTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        SiteSetting::current()->fill(['labor_rate' => 20])->save();
        $this->project = Project::factory()->create();
    }

    private function tab(string $manager): Testable
    {
        return Livewire::test($manager, ['ownerRecord' => $this->project->fresh(), 'pageClass' => EditProject::class]);
    }

    /** @param  array<string, mixed>  $data */
    private function add(string $manager, array $data): Testable
    {
        return $this->tab($manager)
            ->mountAction(TestAction::make('addTime')->table())
            ->fillForm($data)
            ->callMountedAction();
    }

    private function printer(?float $rate = 1.5): Tool
    {
        return Tool::factory()->create(['is_printer' => true, 'hourly_rate' => $rate]);
    }

    private function complete(): void
    {
        $this->project->update(['project_status_id' => ProjectStatus::query()->where('name', 'Complete')->sole()->id]);
    }

    public function test_labor_costs_the_rate_of_the_project(): void
    {
        $this->add(LaborRelationManager::class, ['hours' => 1, 'minutes' => 45, 'note' => 'Sanding'])
            ->assertHasNoFormErrors()
            ->assertNotified('Labor added');

        $this->tab(LaborRelationManager::class)->assertSee(['1 h 45 min', '$35.00', '$20.00 per hour', 'Sanding']);
        $this->tab(PrinterHoursRelationManager::class)->assertCountTableRecords(0)->assertSee('No printer hours yet');
        Livewire::test(EditProject::class, ['record' => $this->project->id])
            ->assertSee('Cost: $35.00')
            ->fillForm(['labor_rate' => 30])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(52.5, $this->project->fresh()->cost());
    }

    public function test_a_new_default_rate_is_only_for_new_projects(): void
    {
        Livewire::test(SiteSettings::class)->fillForm(['labor_rate' => 40])->call('save')->assertHasNoFormErrors();
        $this->assertSame(20.0, $this->project->fresh()->laborRate());

        Livewire::test(CreateProject::class)
            ->assertFormSet(['labor_rate' => 40])
            ->fillForm(['name' => 'Lamp'])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(40.0, Project::query()->where('name', 'Lamp')->sole()->labor_rate);
    }

    public function test_labor_without_a_rate_has_an_unknown_cost_until_there_is_one(): void
    {
        SiteSetting::sole()->update(['labor_rate' => null]);
        $this->project->update(['labor_rate' => null]);
        TimeEntry::factory()->for($this->project)->create(['minutes' => 60]);

        $this->tab(LaborRelationManager::class)->assertSee('Unknown');
        $this->assertSame(0.0, $this->project->fresh()->cost());

        SiteSetting::sole()->update(['labor_rate' => 10]);
        $this->assertSame(10.0, $this->project->fresh()->cost());
    }

    public function test_printer_hours_cost_the_rate_they_were_saved_with(): void
    {
        $printer = $this->printer();
        Tool::factory()->create(['name' => 'Not a printer']);

        // The only printer is filled in, with its rate.
        $this->tab(PrinterHoursRelationManager::class)
            ->mountAction(TestAction::make('addTime')->table())
            ->assertSchemaStateSet(['tool_id' => $printer->id, 'hourly_rate' => 1.5])
            ->assertDontSee('Not a printer')
            ->fillForm(['hours' => 7, 'minutes' => 20])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Printer hours added');

        $printer->update(['hourly_rate' => 9]);
        $this->assertSame(11.0, $this->project->fresh()->cost());
        $this->assertTrue($this->project->tools->contains($printer));
        $this->tab(LaborRelationManager::class)->assertCountTableRecords(0);
    }

    public function test_choosing_a_printer_fills_in_its_rate(): void
    {
        $this->printer();
        $other = $this->printer(0.75);

        $this->tab(PrinterHoursRelationManager::class)
            ->mountAction(TestAction::make('addTime')->table())
            ->assertSchemaStateSet(['tool_id' => null])
            ->fillForm(['tool_id' => $other->id])
            ->assertSchemaStateSet(['hourly_rate' => 0.75]);
    }

    public function test_hours_are_edited_and_removed(): void
    {
        $entry = TimeEntry::factory()->for($this->project)->forPrinter($this->printer(2))->create(['minutes' => 90]);

        $this->tab(PrinterHoursRelationManager::class)
            ->mountAction(TestAction::make('edit')->table($entry))
            ->assertSchemaStateSet(['tool_id' => $entry->tool_id, 'hours' => 1, 'minutes' => 30, 'hourly_rate' => 2])
            ->fillForm(['hours' => 2, 'minutes' => null])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertSee('2 h');
        $this->assertSame(4.0, $this->project->fresh()->cost());

        $this->tab(PrinterHoursRelationManager::class)
            ->callAction(TestAction::make('remove')->table($entry))
            ->assertNotified('Printer hours removed');
        $this->assertSame(0.0, $this->project->fresh()->cost());
    }

    /** @return array<string, array{array<string, mixed>, list<string>}> */
    public static function wrongTimes(): array
    {
        return [
            'nothing' => [['hours' => null, 'minutes' => null], ['hours']],
            'zero hours' => [['hours' => 0, 'minutes' => null], ['hours']],
            'zero minutes' => [['hours' => null, 'minutes' => 0], ['minutes']],
            'too many minutes' => [['hours' => 1, 'minutes' => 60], ['minutes']],
            'a decimal' => [['hours' => 1.5, 'minutes' => null], ['hours']],
            'tomorrow' => [['hours' => 1, 'worked_on' => '2999-01-01'], ['worked_on']],
        ];
    }

    #[DataProvider('wrongTimes')]
    public function test_a_wrong_time_is_refused(array $data, array $errors): void
    {
        $this->add(LaborRelationManager::class, $data)->assertHasFormErrors($errors);
        $this->assertSame(0, TimeEntry::count());
    }

    public function test_only_minutes_are_enough(): void
    {
        $this->add(LaborRelationManager::class, ['minutes' => 15])->assertHasNoFormErrors();
        $this->assertSame(5.0, $this->project->fresh()->cost());
    }

    public function test_a_complete_project_keeps_its_hours_and_rate(): void
    {
        $entry = TimeEntry::factory()->for($this->project)->create();
        $this->complete();

        $this->tab(LaborRelationManager::class)
            ->assertActionHidden(TestAction::make('addTime')->table())
            ->assertActionHidden(TestAction::make('edit')->table($entry))
            ->assertActionHidden(TestAction::make('remove')->table($entry));
        Livewire::test(EditProject::class, ['record' => $this->project->id])->assertFormFieldDisabled('labor_rate');

        $this->expectException(ProjectIsComplete::class);
        $entry->fresh()->delete();
    }

    public function test_a_printer_has_a_rate_and_its_total_hours(): void
    {
        Livewire::test(CreateTool::class)
            ->assertFormFieldHidden('hourly_rate')
            ->fillForm(['name' => 'Resin printer', 'is_printer' => true, 'has_purchase' => false])
            ->fillForm(['hourly_rate' => 1.25])
            ->call('create')
            ->assertHasNoFormErrors();
        $printer = Tool::query()->sole();
        $this->assertSame([true, 1.25], [$printer->is_printer, $printer->hourly_rate]);

        TimeEntry::factory()->for($this->project)->forPrinter($printer)->create(['minutes' => 100]);
        TimeEntry::factory()->forPrinter($printer)->create(['minutes' => 50]);

        Livewire::test(EditTool::class, ['record' => $printer->id])
            ->assertSee('Printer hours: 2 h 30 min')
            ->assertActionDisabled(DeleteAction::class);
        Livewire::test(EditProject::class, ['record' => $this->project->id])->assertActionDisabled(DeleteAction::class);
    }

    public function test_times_are_written_out(): void
    {
        $this->assertSame(['45 min', '2 h', '1,200 h 5 min'], array_map(TimeEntry::format(...), [45, 120, 72005]));
    }
}
