{{--
    Links to what is inside a board or a drawer, but not on its map yet.

    location: the board or the drawer
    highlighted: ids of the places to point out. Only those are shown when there are any
--}}
@props(['location', 'highlighted' => null])

@php
    use App\Filament\Resources\Locations\LocationResource;

    $places = $location->childrenWithoutPosition();
    $shown = $highlighted === null ? $places : $places->whereIn('id', $highlighted);
@endphp

@if ($shown->isNotEmpty())
    <div class="app-without-position">
        <strong>No position</strong>
        <p class="app-links">
            @foreach ($shown as $place)
                <a href="{{ LocationResource::getUrl('view', ['record' => $place]) }}" wire:key="without-position-{{ $place->id }}">{{ $place->label() }}</a>
            @endforeach
        </p>
    </div>
@endif
