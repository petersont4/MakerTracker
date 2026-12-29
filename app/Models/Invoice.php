<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Exceptions\CannotInvoice;
use App\Support\PriceLine;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * What a customer has to pay for a complete project. Make one with createFor. Its lines never change, so to
 * correct one, it is deleted and a new one is created. The payments belong to the project, so they stay.
 */
#[Fillable(['number', 'project_id', 'issued_on', 'due_on'])]
class Invoice extends Model
{
    /** What the list needs to show the total and what was paid. */
    public const TOTAL_RELATIONS = ['lines', 'project.payments'];

    /** How many days after the date it is due, unless another date is chosen. */
    public const DAYS_TO_PAY = 30;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'issued_on' => 'date',
            'due_on' => 'date',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('id');
    }

    public static function createFor(Project $project, CarbonInterface|string $issuedOn, CarbonInterface|string|null $dueOn): self
    {
        return DB::transaction(function () use ($project, $issuedOn, $dueOn) {
            // Two people creating one at the same time wait for each other.
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);

            if ($project->whyNoInvoice() !== null) {
                throw new CannotInvoice($project->whyNoInvoice());
            }

            $settings = SiteSetting::query()->lockForUpdate()->first() ?? new SiteSetting;
            $invoice = self::query()->create([
                'number' => $settings->next_invoice_number,
                'project_id' => $project->id,
                'issued_on' => $issuedOn,
                'due_on' => $dueOn,
            ]);
            $settings->forceFill(['next_invoice_number' => $invoice->number + 1])->save();

            $invoice->lines()->createMany($project->priceLines()->map(fn (PriceLine $line) => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'amount' => $line->amount,
            ])->all());

            return $invoice;
        });
    }

    public function total(): float
    {
        return round($this->lines->sum('amount'), 2);
    }

    /** What still has to be paid. Below 0 when too much was paid. */
    public function balance(): float
    {
        return round($this->total() - $this->project->paid(), 2);
    }

    public function status(): InvoiceStatus
    {
        return match (true) {
            $this->balance() <= 0 => InvoiceStatus::Paid,
            $this->due_on !== null && $this->due_on->lt(today()) => InvoiceStatus::Overdue,
            $this->project->paid() > 0 => InvoiceStatus::PartlyPaid,
            default => InvoiceStatus::Unpaid,
        };
    }
}
