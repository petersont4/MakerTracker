<?php

namespace Tests\Feature;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\ProjectsRelationManager;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\ProjectStatuses\Pages\ManageProjectStatuses;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_a_project_needs_only_a_name_and_is_then_for_yourself(): void
    {
        Livewire::test(CreateProject::class)
            ->call('create')
            ->assertHasFormErrors(['name' => 'required'])
            ->fillForm(['name' => 'Desk lamp'])
            ->call('create')
            ->assertHasNoFormErrors();

        $project = Project::sole();
        $this->assertNull($project->customer);
        $this->assertSame('Planned', $project->status->name);
        $this->assertFalse($project->isComplete());

        Livewire::test(ListProjects::class)->assertCanSeeTableRecords([$project])->assertSee('Myself');
    }

    public function test_a_customer_can_be_added_while_adding_a_project(): void
    {
        Livewire::test(CreateProject::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('customer_id'), ['name' => 'Riley Sample', 'email' => 'riley@example.com'])
            ->assertHasNoFormErrors()
            ->fillForm(['name' => 'Desk lamp'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('riley@example.com', Project::sole()->customer->email);
    }

    public function test_adding_a_project_from_a_customer_fills_in_the_customer(): void
    {
        $customer = Customer::factory()->create();

        Livewire::withQueryParams(['customer' => $customer->id])
            ->test(CreateProject::class)
            ->assertSchemaStateSet(['customer_id' => $customer->id]);

        Livewire::withQueryParams(['customer' => $customer->id + 1])
            ->test(CreateProject::class)
            ->assertSchemaStateSet(['customer_id' => null]);
    }

    public function test_photos_are_added_and_deleted_with_the_project(): void
    {
        $disk = Storage::disk(Project::PHOTO_DISK);
        $project = Project::factory()->create();

        Livewire::test(EditProject::class, ['record' => $project->id])
            ->fillForm(['photos' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')]])
            ->call('save')
            ->assertHasNoFormErrors();
        [$first, $second] = $project->refresh()->photos;
        $disk->assertExists([$first, $second]);

        $project->update(['name' => 'Desk lamp']);
        $disk->assertExists([$first, $second]);

        Livewire::test(EditProject::class, ['record' => $project->id])
            ->set('data.photos', [$second])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([$second], $project->refresh()->photos);
        $disk->assertMissing($first)->assertExists($second);

        Livewire::test(EditProject::class, ['record' => $project->id])->callAction(DeleteAction::class);
        $this->assertSame(0, Project::count());
        $disk->assertMissing($second);
    }

    public function test_the_list_follows_the_order_of_the_statuses_and_can_be_filtered(): void
    {
        $customer = Customer::factory()->create(['name' => 'Riley Sample']);
        $done = Project::factory()->for($this->statusNamed('Complete'), 'status')->create();
        $planned = Project::factory()->for($this->statusNamed('Planned'), 'status')->for($customer)->create();
        $busy = Project::factory()->for($this->statusNamed('In progress'), 'status')->create();

        Livewire::test(ListProjects::class)
            ->assertCanSeeTableRecords([$planned, $busy, $done], inOrder: true)
            ->searchTable('riley')
            ->assertCanSeeTableRecords([$planned])
            ->assertCanNotSeeTableRecords([$busy, $done])
            ->searchTable('')
            ->filterTable('customer', $customer->id)
            ->assertCanSeeTableRecords([$planned])
            ->assertCanNotSeeTableRecords([$busy, $done])
            ->resetTableFilters()
            ->filterTable('customer', '__empty')
            ->assertCanSeeTableRecords([$busy, $done])
            ->assertCanNotSeeTableRecords([$planned])
            ->resetTableFilters()
            ->filterTable('status', [$this->statusNamed('Complete')->id])
            ->assertCanSeeTableRecords([$done])
            ->assertCanNotSeeTableRecords([$planned, $busy]);

        $this->assertSame([$planned->name], ProjectResource::getGlobalSearchResults('riley')->pluck('title')->all());
    }

    public function test_customers_keep_their_contact_details(): void
    {
        Livewire::test(CreateCustomer::class)
            ->fillForm(['name' => 'Riley Sample', 'email' => 'not an address'])
            ->call('create')
            ->assertHasFormErrors(['email' => 'email'])
            ->fillForm(['email' => 'riley@example.com', 'phone' => '(555) 0100 ext. 2', 'address' => "1 Sample Street\nSampletown"])
            ->call('create')
            ->assertHasNoFormErrors();

        $customer = Customer::sole();
        $this->assertSame('(555) 0100 ext. 2', $customer->phone);
        $this->assertSame("1 Sample Street\nSampletown", $customer->address);

        Livewire::test(ListCustomers::class)->searchTable('0100')->assertCanSeeTableRecords([$customer]);
        $this->assertCount(1, CustomerResource::getGlobalSearchResults('riley@example'));
    }

    public function test_a_customer_shows_their_projects_and_is_not_deleted_while_there_are_any(): void
    {
        $customer = Customer::factory()->create();
        $project = Project::factory()->for($customer)->create();
        $other = Project::factory()->create();

        Livewire::test(ProjectsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class])
            ->assertCanSeeTableRecords([$project])
            ->assertCanNotSeeTableRecords([$other]);

        Livewire::test(EditCustomer::class, ['record' => $customer->id])->assertActionDisabled(DeleteAction::class);

        $project->delete();
        Livewire::test(EditCustomer::class, ['record' => $customer->id])->callAction(DeleteAction::class);
        $this->assertSame(0, Customer::count());
    }

    public function test_statuses_are_managed_but_one_in_use_is_not_deleted(): void
    {
        $used = Project::factory()->create()->status;

        $page = Livewire::test(ManageProjectStatuses::class)
            ->callAction(CreateAction::class, ['name' => 'Delivered', 'is_complete' => true])
            ->assertHasNoFormErrors()
            ->assertActionDisabled(TestAction::make(DeleteAction::class)->table($used))
            ->callAction(TestAction::make(DeleteAction::class)->table($this->statusNamed('On hold')));

        $this->assertSame(['Planned', 'In progress', 'Complete', 'Delivered'], $this->statusNames());

        // New projects start with the first one that isn't complete.
        $page->call('reorderTable', collect(['Delivered', 'In progress', 'Planned', 'Complete'])->map(fn ($name) => (string) $this->statusNamed($name)->id)->all());
        $this->assertSame(['Delivered', 'In progress', 'Planned', 'Complete'], $this->statusNames());
        $this->assertSame('In progress', ProjectStatus::forNewProjects()->name);
    }

    public function test_the_complete_status_always_stays(): void
    {
        $complete = $this->statusNamed('Complete');
        ProjectStatus::factory()->complete()->create();

        Livewire::test(ManageProjectStatuses::class)
            ->assertActionHidden(TestAction::make(EditAction::class)->table($complete))
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($complete))
            ->assertActionVisible(TestAction::make(EditAction::class)->table($this->statusNamed('Planned')));
    }

    private function statusNamed(string $name): ProjectStatus
    {
        return ProjectStatus::query()->where('name', $name)->sole();
    }

    /** @return list<string> */
    private function statusNames(): array
    {
        return ProjectStatus::query()->orderBy('position')->pluck('name')->all();
    }
}
