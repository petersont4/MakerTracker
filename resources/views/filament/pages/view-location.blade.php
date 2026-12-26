@php
    use App\Enums\LocationType;
    use App\Filament\Resources\Locations\LocationResource;

    $location = $this->getRecord();

    // A shelf without a photo of its own shows the one of its shelving.
    $withPhoto = collect([$location])->concat($location->ancestors())->first(fn ($place) => $place->photo !== null);
@endphp

<x-filament-panels::page>
    @if ($location->hasGrid())
        <x-filament::section>
            <x-slot name="heading">{{ $location->type === LocationType::Board ? 'Map' : 'Compartments' }}</x-slot>
            <x-slot name="description">Click an empty space to add something there, or something on the map to open it.</x-slot>
            <x-grid-map :location="$location" :can-add="true" />
        </x-filament::section>
    @elseif ($location->type === LocationType::Drawer)
        <p class="app-note">This drawer has no compartments. To divide it, choose Edit and fill in how many columns and rows it has.</p>
    @elseif (LocationType::inside($location->type) !== [])
        <x-filament::section>
            <x-slot name="heading">What is inside</x-slot>
            <div class="app-places">
                @forelse ($location->sortedChildren() as $child)
                    <a class="app-place" href="{{ LocationResource::getUrl('view', ['record' => $child]) }}" wire:key="place-{{ $child->id }}">
                        @if ($child->photo)
                            <img src="{{ $child->photoUrl() }}" alt="">
                        @endif
                        <div>
                            <strong>{{ $child->label() }}</strong>
                            @if ($child->type === LocationType::Shelf)
                                <p class="app-note">{{ $child->children->count() }} {{ Str::plural('bin', $child->children->count()) }}</p>
                            @endif
                        </div>
                    </a>
                @empty
                    <p class="app-note">Nothing yet.</p>
                @endforelse
            </div>
        </x-filament::section>
    @endif

    {{-- From the inside out: a compartment in its drawer, then the drawer on the wall. --}}
    @php($inside = $location)
    @foreach ($location->ancestors() as $ancestor)
        @if ($ancestor->hasGrid())
            <x-filament::section>
                <x-slot name="heading">Where it is {{ $ancestor->type === LocationType::Board ? 'on' : 'in' }} {{ $ancestor->label() }}</x-slot>
                <x-grid-map :location="$ancestor" :highlighted="[$inside->id]" />
            </x-filament::section>
        @endif
        @php($inside = $ancestor)
    @endforeach

    @if ($withPhoto)
        <x-filament::section>
            <x-slot name="heading">Photo{{ $withPhoto->is($location) ? '' : " of {$withPhoto->label()}" }}</x-slot>
            <img class="app-photo" src="{{ $withPhoto->photoUrl() }}" alt="{{ $withPhoto->label() }}">
        </x-filament::section>
    @endif
</x-filament-panels::page>
