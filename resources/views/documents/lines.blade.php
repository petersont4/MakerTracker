{{-- What an estimate or invoice charges, on the page and in the PDF. $invoice is null for an estimate. --}}
@php
    use App\Support\PriceLine;
    use Illuminate\Support\Number;

    $total = round($lines->sum('amount'), 2);
    $payments = $invoice?->project->payments->sortBy(['paid_on', 'id']) ?? collect();
@endphp

<table class="app-lines">
    <thead>
        <tr>
            <th>Description</th>
            <th>Quantity</th>
            <th class="app-amount">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            <tr>
                <td>
                    {{ $line->description }}
                    @if (($showUnknown ?? false) && $line instanceof PriceLine && $line->isUnknown)
                        <span class="app-unknown">Unknown cost</span>
                    @endif
                </td>
                <td>{{ $line->quantity }}</td>
                <td class="app-amount">{{ Number::currency($line->amount) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="app-totals">
    <tr class="app-total">
        <td>Total</td>
        <td class="app-amount">{{ Number::currency($total) }}</td>
    </tr>
    @if ($invoice !== null)
        @foreach ($payments as $payment)
            <tr>
                <td>Paid {{ $payment->paid_on->format('M j, Y') }}, {{ $payment->method->name }}</td>
                <td class="app-amount">{{ Number::currency(-$payment->amount) }}</td>
            </tr>
        @endforeach
        <tr class="app-total">
            <td>Balance due</td>
            <td class="app-amount">{{ Number::currency($invoice->balance()) }}</td>
        </tr>
    @endif
</table>
