{{-- The PDF of an estimate or invoice. The PDF maker knows tables, but no flex or grid. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice === null ? 'Estimate' : "Invoice {$invoice->number}" }}</title>
    <style>
        @page { margin: 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; line-height: 1.4; color: #18181b; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; }
        h1 { margin: 0 0 6px; font-size: 24px; line-height: 1.1; }
        .right { text-align: right; }
        .lines { white-space: pre-line; }
        .label { color: #52525b; }
        .name { font-size: 14px; font-weight: bold; }
        .logo { max-width: 220px; max-height: 80px; margin-bottom: 6px; }
        .details { margin: 28px 0 24px; }
        .app-lines th { padding: 6px 8px; border-bottom: 1px solid #18181b; }
        .app-lines td { padding: 6px 8px; border-bottom: 1px solid #d4d4d8; }
        .app-lines tr { page-break-inside: avoid; }
        .app-lines .app-amount, .app-totals .app-amount { text-align: right; white-space: nowrap; }
        .app-totals { width: 55%; margin: 12px 0 0 45%; page-break-inside: avoid; }
        .app-totals td { padding: 4px 8px; }
        .app-total td { font-size: 13px; font-weight: bold; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td>
                @if ($logo !== null)
                    <img class="logo" src="{{ $logo }}" alt="">
                @endif
                @if (filled($settings->business_name))
                    <div class="name">{{ $settings->business_name }}</div>
                @endif
                @foreach (['business_address', 'business_email', 'business_phone'] as $detail)
                    @if (filled($settings->$detail))
                        <div class="lines">{{ $settings->$detail }}</div>
                    @endif
                @endforeach
            </td>
            <td class="right">
                <h1>{{ $invoice === null ? 'Estimate' : 'Invoice' }}</h1>
                @if ($invoice !== null)
                    <div><span class="label">Number:</span> {{ $invoice->number }}</div>
                @endif
                <div><span class="label">Date:</span> {{ ($invoice?->issued_on ?? today())->format('M j, Y') }}</div>
                @if ($invoice?->due_on !== null)
                    <div><span class="label">Due date:</span> {{ $invoice->due_on->format('M j, Y') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="details">
        <tr>
            <td>
                @if ($project->customer !== null)
                    <div class="label">{{ $invoice === null ? 'For' : 'Bill to' }}</div>
                    <div class="name">{{ $project->customer->name }}</div>
                    @foreach (['address', 'email', 'phone'] as $detail)
                        @if (filled($project->customer->$detail))
                            <div class="lines">{{ $project->customer->$detail }}</div>
                        @endif
                    @endforeach
                @endif
            </td>
            <td class="right">
                <div class="label">Project</div>
                <div class="name">{{ $project->name }}</div>
            </td>
        </tr>
    </table>

    @include('documents.lines')
</body>
</html>
