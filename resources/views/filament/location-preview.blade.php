{{-- Under the Locations field. --}}
<div class="app-stack">
    <p class="app-note app-links">
        @foreach ($locations as $location)
            <a href="{{ App\Filament\Resources\Locations\LocationResource::getUrl('view', ['record' => $location]) }}">Open {{ $location->label() }}</a>
        @endforeach
    </p>
    <div class="app-map-preview">
        <x-locations-on-map :locations="$locations" />
    </div>
</div>
