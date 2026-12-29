<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\Unit;
use App\Exceptions\CannotInvoice;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\PaymentMethods\Pages\ManagePaymentMethods;
use App\Filament\Resources\Projects\ChargesRelationManager;
use App\Filament\Resources\Projects\ExpectedHoursRelationManager;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ViewEstimate;
use App\Filament\Resources\Projects\PaymentsRelationManager;
use App\Models\Customer;
use App\Models\ExpectedHours;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Project;
use App\Models\ProjectCharge;
use App\Models\ProjectStatus;
use App\Models\Purchase;
use App\Models\SiteSetting;
use App\Models\Supply;
use App\Models\TimeEntry;
use App\Models\Tool;
use App\Models\User;
use App\Support\Pdf;
use App\Support\PriceLine;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class InvoicesTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        SiteSetting::current()->fill(['labor_rate' => 20, 'markup' => 10])->save();
        $this->project = Project::factory()->for(Customer::factory()->create(['name' => 'Riley <Sample>']))->create(['name' => 'Desk lamp']);
    }

    private function supply(string $name, float $cost, int $packages = 10): Supply
    {
        $supply = Supply::factory()->create(['name' => $name, 'unit' => Unit::Pieces]);
        Purchase::factory()->for($supply)->create(['packages' => $packages, 'package_size' => 1, 'package_cost' => $cost]);

        return $supply->fresh();
    }

    private function setStatus(string $name): void
    {
        $this->project->fresh()->update(['project_status_id' => ProjectStatus::query()->where('name', $name)->sole()->id]);
        $this->project = $this->project->fresh();
    }

    private function tab(string $manager): Testable
    {
        return Livewire::test($manager, ['ownerRecord' => $this->project->fresh(), 'pageClass' => EditProject::class]);
    }

    /** @return list<array{string, ?string, float}> */
    private function lines(): array
    {
        return $this->project->fresh()->priceLines()->map(fn (PriceLine $line) => [$line->description, $line->quantity, $line->amount])->all();
    }

    /** A complete project that costs its customer $30. */
    private function invoice(?string $dueOn = null): Invoice
    {
        TimeEntry::factory()->for($this->project)->create(['minutes' => 90]);
        $this->setStatus('Complete');

        return Invoice::createFor($this->project, today(), $dueOn);
    }

    public function test_an_estimate_has_what_was_used_and_what_is_still_needed(): void
    {
        $board = $this->supply('Board', 5);
        $board->useStock(2, null, $this->project);
        $board->useStock(1, null, $this->project);
        $board->addNeeded($this->project, 4);
        $this->supply('Antenna', 0.333)->addNeeded($this->project, 3);

        $printer = Tool::factory()->create(['name' => 'Printer', 'is_printer' => true, 'hourly_rate' => 1.5]);
        TimeEntry::factory()->for($this->project)->create(['minutes' => 30]);
        TimeEntry::factory()->for($this->project)->create(['minutes' => 45]);
        ExpectedHours::factory()->for($this->project)->create(['minutes' => 180]);
        ExpectedHours::factory()->for($this->project)->create(['tool_id' => $printer->id, 'minutes' => 60]);
        ProjectCharge::factory()->for($this->project)->create(['description' => 'Discount', 'amount' => -2.5]);

        $this->assertSame([
            ['Antenna', '3 pcs', 1.1],
            ['Board', '7 pcs', 38.5],
            ['Labor', '3 h at $20.00 per hour', 60.0],
            ['Printer', '1 h at $1.50 per hour', 1.5],
            ['Discount', null, -2.5],
        ], $this->lines());

        // Once it is complete, only what was really used counts.
        $this->setStatus('Complete');
        $this->assertSame([
            ['Board', '3 pcs', 16.5],
            ['Labor', '1 h 15 min at $20.00 per hour', 25.0],
            ['Discount', null, -2.5],
        ], $this->lines());
    }

    public function test_hours_over_the_expected_ones_all_count(): void
    {
        ExpectedHours::factory()->for($this->project)->create(['minutes' => 60]);
        TimeEntry::factory()->for($this->project)->create(['minutes' => 150]);

        $this->assertSame([['Labor', '2 h 30 min at $20.00 per hour', 50.0]], $this->lines());
    }

    public function test_a_printer_with_two_rates_is_one_line(): void
    {
        $printer = Tool::factory()->create(['name' => 'Printer', 'is_printer' => true, 'hourly_rate' => 1]);
        TimeEntry::factory()->for($this->project)->forPrinter($printer)->create(['minutes' => 60]);
        $printer->update(['hourly_rate' => 2]);
        TimeEntry::factory()->for($this->project)->forPrinter($printer)->create(['minutes' => 60]);

        $this->assertSame([['Printer', '2 h', 3.0]], $this->lines());
    }

    public function test_the_highest_cost_in_stock_is_used_for_what_is_needed(): void
    {
        $board = $this->supply('Board', 9, packages: 1);
        Purchase::factory()->for($board)->create(['packages' => 5, 'package_size' => 1, 'package_cost' => 4]);
        $this->assertSame(9.0, $board->fresh()->nextUnitCost());

        $board->fresh()->shrink(1, null, 'Lost');
        $this->assertSame(4.0, $board->fresh()->nextUnitCost());

        $board->fresh()->shrink(5, null, 'Lost');
        $this->assertSame(9.0, $board->fresh()->nextUnitCost());

        $filament = Supply::factory()->filament('Blue')->create();
        Purchase::factory()->for($filament)->create(['packages' => 1, 'package_size' => 1000, 'package_cost' => 20]);
        $this->assertSame(0.02, $filament->fresh()->nextUnitCost());
    }

    public function test_an_unknown_cost_is_marked_on_the_page_and_not_in_the_pdf(): void
    {
        $supply = Supply::factory()->create(['name' => 'Mystery part', 'unit' => Unit::Pieces]);
        $supply->addNeeded($this->project, 2);

        Livewire::test(ViewEstimate::class, ['record' => $this->project->id])->assertOk()->assertSee(['Mystery part', 'Unknown cost']);
        $this->assertStringNotContainsString('Unknown', Pdf::estimateHtml($this->project));
    }

    public function test_the_estimate_page_and_its_pdf(): void
    {
        $this->supply('Board', 5)->addNeeded($this->project, 2);
        SiteSetting::sole()->update(['business_name' => 'Sample Makerspace']);

        $this->get("/projects/{$this->project->id}/estimate")->assertOk()->assertSee(['Desk lamp', '$11.00', 'Create invoice']);
        Livewire::test(ViewEstimate::class, ['record' => $this->project->id])
            ->assertActionDisabled('createInvoice')
            ->callAction('pdf')
            ->assertFileDownloaded('estimate-desk-lamp.pdf');

        $html = Pdf::estimateHtml($this->project);
        $this->assertStringContainsString('Estimate', $html);
        $this->assertStringContainsString(today()->format('M j, Y'), $html);
        $this->assertStringContainsString('Sample Makerspace', $html);
        $this->assertStringContainsString('Riley &lt;Sample&gt;', $html);
        // The markup is a secret.
        $this->assertStringNotContainsStringIgnoringCase('markup', $html);
    }

    public function test_an_invoice_needs_a_complete_project_with_a_customer_and_a_price(): void
    {
        $this->assertSame('Complete the project first.', $this->project->whyNoInvoice());
        $this->setStatus('Complete');
        $this->assertSame('There is nothing to invoice.', $this->project->whyNoInvoice());
        $charge = ProjectCharge::factory()->for($this->project)->create(['amount' => -1]);
        $this->assertSame('The total is below $0.', $this->project->whyNoInvoice());
        $charge->update(['amount' => 5]);
        $this->assertNull($this->project->whyNoInvoice());

        $this->project->update(['customer_id' => null]);
        $this->expectException(CannotInvoice::class);
        $this->expectExceptionMessage('Choose a customer first.');
        Invoice::createFor($this->project, today(), null);
    }

    public function test_an_invoice_is_created_from_the_project_and_keeps_its_prices(): void
    {
        $board = $this->supply('Board', 5);
        $board->useStock(2, null, $this->project);
        $this->setStatus('Complete');

        Livewire::test(EditProject::class, ['record' => $this->project->id])
            ->mountAction('createInvoice')
            ->assertMountedActionModalSee('Total: $11.00.')
            ->assertSchemaStateSet(['issued_on' => today()->toDateString(), 'due_on' => today()->addDays(30)->toDateString()])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Invoice 1001 created')
            ->assertRedirect('/invoices/'.Invoice::sole()->id);

        $board->purchases()->sole()->update(['package_cost' => 50]);
        $board->update(['name' => 'Renamed']);
        $this->assertSame(11.0, Invoice::sole()->total());

        $invoice = Invoice::sole();
        $this->get("/invoices/{$invoice->id}")->assertOk()->assertSee(['Invoice 1001', 'Board', '2 pcs', '$11.00', 'Balance due'])->assertDontSee('Renamed');
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('pdf')->assertFileDownloaded('invoice-1001.pdf');
        Livewire::test(EditProject::class, ['record' => $this->project->id])
            ->assertActionHidden('createInvoice')
            ->assertActionHidden('estimate')
            ->assertActionVisible('invoice')
            ->assertActionDisabled(DeleteAction::class);
    }

    public function test_the_due_date_can_be_left_out_but_not_be_too_early(): void
    {
        TimeEntry::factory()->for($this->project)->create(['minutes' => 60]);
        $this->setStatus('Complete');

        Livewire::test(EditProject::class, ['record' => $this->project->id])
            ->callAction('createInvoice', ['due_on' => today()->subDay()])
            ->assertHasFormErrors(['due_on']);
        Livewire::test(EditProject::class, ['record' => $this->project->id])
            ->callAction('createInvoice', ['due_on' => null])
            ->assertHasNoFormErrors();

        $this->assertNull(Invoice::sole()->due_on);
        $this->assertStringNotContainsString('Due date', Pdf::invoiceHtml(Invoice::sole()));
    }

    public function test_an_invoiced_project_stays_complete_until_the_invoice_is_deleted(): void
    {
        $invoice = $this->invoice();
        Payment::factory()->for($this->project)->create(['amount' => 10]);
        $planned = ProjectStatus::query()->where('name', 'Planned')->sole()->id;

        Livewire::test(EditProject::class, ['record' => $this->project->id])
            ->assertFormFieldDisabled('customer_id')
            ->fillForm(['project_status_id' => $planned])
            ->call('save')
            ->assertHasFormErrors(['project_status_id'])
            ->assertSee('Delete invoice 1001 first.');
        $this->tab(ChargesRelationManager::class)->assertActionHidden(TestAction::make('create')->table());

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->callAction(DeleteAction::class)
            ->assertRedirect("/projects/{$this->project->id}/edit");
        $this->assertSame(10.0, $this->project->fresh()->paid());

        Livewire::test(EditProject::class, ['record' => $this->project->id])
            ->fillForm(['project_status_id' => $planned])
            ->call('save')
            ->assertHasNoFormErrors();

        // The number isn't used again.
        $this->setStatus('Complete');
        $this->assertSame(1002, Invoice::createFor($this->project, today(), null)->number);
    }

    public function test_payments_count_before_and_after_the_invoice(): void
    {
        $method = PaymentMethod::query()->where('name', 'Venmo')->sole();
        $this->tab(PaymentsRelationManager::class)
            ->callAction(TestAction::make('create')->table(), ['amount' => 10, 'payment_method_id' => $method->id, 'note' => 'Deposit'])
            ->assertHasNoFormErrors()
            ->assertSee(['$10.00', 'Venmo', 'Deposit']);
        $this->tab(PaymentsRelationManager::class)
            ->callAction(TestAction::make('create')->table(), ['amount' => 0, 'payment_method_id' => $method->id])
            ->assertHasFormErrors(['amount']);

        $invoice = $this->invoice();
        $this->assertSame([20.0, InvoiceStatus::PartlyPaid], [$invoice->balance(), $invoice->status()]);
        $this->assertStringContainsString('Venmo', Pdf::invoiceHtml($invoice));

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->assertSee('$20.00')
            ->callAction('addPayment', ['amount' => 20, 'payment_method_id' => $method->id])
            ->assertHasNoFormErrors()
            ->assertNotified('Payment added')
            ->assertSee('$0.00');
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status());
    }

    public function test_an_invoice_is_overdue_after_its_due_date(): void
    {
        $invoice = $this->invoice(today()->toDateString());
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->fresh()->status());

        $this->travel(1)->days();
        $this->assertSame(InvoiceStatus::Overdue, $invoice->fresh()->status());
        $this->get('/invoices')->assertOk();
        Livewire::test(ListInvoices::class)->assertCanSeeTableRecords([$invoice])->assertSee(['Overdue', '$30.00', 'Desk lamp']);
    }

    public function test_expected_hours_are_added_once_for_labor_and_each_printer(): void
    {
        $printer = Tool::factory()->create(['name' => 'Printer', 'is_printer' => true]);

        $this->tab(ExpectedHoursRelationManager::class)
            ->callAction(TestAction::make('create')->table(), ['tool_id' => 'labor', 'hours' => 2, 'minutes' => 15])
            ->assertHasNoFormErrors()
            ->assertSee(['Labor', '2 h 15 min']);
        $labor = ExpectedHours::sole();
        $this->assertSame([null, 135], [$labor->tool_id, $labor->minutes]);

        $this->tab(ExpectedHoursRelationManager::class)
            ->callAction(TestAction::make('create')->table(), ['tool_id' => 'labor', 'hours' => 1])
            ->assertHasFormErrors(['tool_id']);
        $this->tab(ExpectedHoursRelationManager::class)
            ->mountAction(TestAction::make('edit')->table($labor))
            ->assertSchemaStateSet(['tool_id' => 'labor', 'hours' => 2, 'minutes' => 15])
            ->fillForm(['tool_id' => $printer->id, 'hours' => 3, 'minutes' => null])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame([$printer->id, 180], [$labor->fresh()->tool_id, $labor->fresh()->minutes]);
    }

    public function test_charges_can_be_below_zero_but_not_zero(): void
    {
        $this->setStatus('Complete');
        $this->tab(ChargesRelationManager::class)
            ->callAction(TestAction::make('create')->table(), ['description' => 'Discount', 'amount' => -10])
            ->assertHasNoFormErrors()
            ->assertSee('-$10.00');
        $this->tab(ChargesRelationManager::class)
            ->callAction(TestAction::make('create')->table(), ['description' => 'Nothing', 'amount' => 0])
            ->assertHasFormErrors(['amount']);
    }

    public function test_a_new_default_markup_is_only_for_new_projects(): void
    {
        Livewire::test(SiteSettings::class)->fillForm(['markup' => 25])->call('save')->assertHasNoFormErrors();
        $this->assertSame(10.0, $this->project->fresh()->markup());

        Livewire::test(CreateProject::class)
            ->assertFormSet(['markup' => 25])
            ->fillForm(['name' => 'Sign', 'markup' => 0])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(0.0, Project::query()->where('name', 'Sign')->sole()->markup());
    }

    public function test_a_logo_is_in_the_pdf_and_the_old_one_is_deleted(): void
    {
        $upload = function (): string {
            Livewire::test(SiteSettings::class)
                ->fillForm(['logo' => UploadedFile::fake()->image('logo.png', 40, 20)])
                ->call('save')
                ->assertHasNoFormErrors();

            return SiteSetting::sole()->logo;
        };
        $first = $upload();
        $this->assertStringContainsString('data:image/png;base64,', Pdf::estimateHtml($this->project));

        SiteSetting::sole()->update(['logo' => null]);
        $second = $upload();
        Storage::disk(SiteSetting::LOGO_DISK)->assertMissing($first);
        Storage::disk(SiteSetting::LOGO_DISK)->assertExists($second);
    }

    public function test_payment_methods_in_use_stay(): void
    {
        $method = PaymentMethod::factory()->create(['name' => 'Zelle']);
        Payment::factory()->for($this->project)->create(['payment_method_id' => $method->id]);

        $this->get('/payment-methods')->assertOk();
        Livewire::test(ManagePaymentMethods::class)
            ->assertSee(['Cash', 'Check', 'Card', 'Venmo', 'Zelle'])
            ->assertActionDisabled(TestAction::make(DeleteAction::class)->table($method));
    }
}
