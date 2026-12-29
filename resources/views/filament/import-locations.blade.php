{{-- In the preview of an inventory: the full name of each location that will be made. --}}
@if ($locations->isNotEmpty())
    <details>
        <summary class="app-summary">Show {{ $locations->count() === 1 ? 'it' : 'all' }}</summary>
        <div class="app-matches">
            @foreach ($locations as $location)
                <span>{{ $location }}</span>
            @endforeach
        </div>
    </details>
@endif
