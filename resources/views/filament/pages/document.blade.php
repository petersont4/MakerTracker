{{-- An estimate or invoice on its page. The PDF has documents/pdf.blade.php instead. --}}
<x-filament-panels::page>
    <style>
        .app-document table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .app-document th, .app-document td { padding: .6rem .75rem; text-align: left; vertical-align: top; }
        .app-document .app-lines th { font-weight: 600; border-bottom: 1px solid var(--gray-300); }
        .app-document .app-lines td { border-bottom: 1px solid var(--gray-200); }
        .dark .app-document .app-lines th, .dark .app-document .app-lines td { border-color: var(--gray-700); }
        .app-document .app-amount { text-align: right; white-space: nowrap; }
        .app-document .app-totals { width: auto; margin: .5rem 0 0 auto; }
        .app-document .app-totals td { padding-block: .3rem; }
        .app-document .app-total td { font-size: 1rem; font-weight: 600; }
        .app-document .app-unknown { display: block; color: var(--danger-600); font-size: .8rem; }
        .dark .app-document .app-unknown { color: var(--danger-400); }
        .app-details { display: flex; flex-wrap: wrap; gap: 1rem 2.5rem; margin: 0 .75rem 1.25rem; font-size: .875rem; }
        .app-details dt { color: var(--gray-600); }
        .dark .app-details dt { color: var(--gray-400); }
        .app-details a { text-decoration: underline; }
    </style>

    <x-filament::section class="app-document">
        <dl class="app-details">
            @foreach ($details as $label => $detail)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd>
                        @if (is_array($detail))
                            <a href="{{ $detail['url'] }}">{{ $detail['text'] }}</a>
                        @else
                            {{ $detail }}
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>

        @if ($lines->isEmpty())
            <p>Nothing to charge yet</p>
        @else
            @include('documents.lines', ['showUnknown' => true])
        @endif
    </x-filament::section>
</x-filament-panels::page>
