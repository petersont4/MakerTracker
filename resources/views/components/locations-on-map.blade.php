{{-- Points out locations on the grids they are on, and shows their photos. --}}
@props(['locations'])

@php
    use App\Enums\LocationType;

    // Each grid is shown once, with everything to point out on it.
    $grids = [];

    foreach ($locations as $location) {
        $inside = $location;

        foreach ($location->ancestors() as $ancestor) {
            if ($ancestor->hasGrid() && $inside->isPlaced()) {
                $grids[$ancestor->id]['location'] = $ancestor;
                $grids[$ancestor->id]['highlighted'][] = $inside->id;
            }

            $inside = $ancestor;
        }
    }

    // From the inside out: compartments in their drawers, then the drawers on the wall.
    $grids = collect($grids)->sortBy(fn (array $grid) => $grid['location']->type === LocationType::Board);

    // A shelf without a photo of its own shows the one of its shelving.
    $photos = $locations
        ->map(fn ($location) => collect([$location])->concat($location->ancestors())->first(fn ($place) => $place->photo !== null))
        ->filter()
        ->unique('id');
@endphp

@foreach ($grids as $grid)
    <x-filament::section wire:key="map-{{ $grid['location']->id }}-{{ implode('-', $grid['highlighted']) }}">
        <x-slot name="heading">Location {{ $grid['location']->type === LocationType::Board ? 'on' : 'in' }} {{ $grid['location']->label() }}</x-slot>
        <x-grid-map :location="$grid['location']" :highlighted="$grid['highlighted']" />
    </x-filament::section>
@endforeach

@foreach ($photos as $photo)
    <x-filament::section wire:key="photo-{{ $photo->id }}">
        <x-slot name="heading">Photo{{ $locations->count() === 1 && $locations->contains($photo) ? '' : " of {$photo->label()}" }}</x-slot>
        <img class="app-photo" src="{{ $photo->photoUrl() }}" alt="{{ $photo->label() }}">
    </x-filament::section>
@endforeach
