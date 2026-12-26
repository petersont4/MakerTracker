{{-- Under the Location field. --}}
<div class="app-stack">
    <p class="app-note">
        <a href="{{ App\Filament\Resources\Locations\LocationResource::getUrl('view', ['record' => $location]) }}" style="text-decoration: underline">Open {{ $location->label() }}</a>
    </p>
    <div class="app-map-preview">
        <x-location-on-map :location="$location" />
    </div>
</div>
