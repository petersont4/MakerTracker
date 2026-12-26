{{-- Points out a place on the grids it is on, and shows its photo. --}}
@props(['location'])

@php
    use App\Enums\LocationType;

    // A shelf without a photo of its own shows the one of its shelving.
    $withPhoto = collect([$location])->concat($location->ancestors())->first(fn ($place) => $place->photo !== null);
    $inside = $location;
@endphp

{{-- From the inside out: a compartment in its drawer, then the drawer on the wall. --}}
@foreach ($location->ancestors() as $ancestor)
    @if ($ancestor->hasGrid())
        <x-filament::section wire:key="where-{{ $location->id }}-{{ $ancestor->id }}">
            <x-slot name="heading">Location {{ $ancestor->type === LocationType::Board ? 'on' : 'in' }} {{ $ancestor->label() }}</x-slot>
            <x-grid-map :location="$ancestor" :highlighted="[$inside->id]" />
        </x-filament::section>
    @endif
    @php($inside = $ancestor)
@endforeach

@if ($withPhoto)
    <x-filament::section wire:key="photo-{{ $withPhoto->id }}">
        <x-slot name="heading">Photo{{ $withPhoto->is($location) ? '' : " of {$withPhoto->label()}" }}</x-slot>
        <img class="app-photo" src="{{ $withPhoto->photoUrl() }}" alt="{{ $withPhoto->label() }}">
    </x-filament::section>
@endif
