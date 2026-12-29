{{--
    Draws what is on the grid of a board or a drawer.

    location: the board or the drawer
    highlighted: ids of the places to point out. The others are dimmed
    can-add: whether clicking an empty space opens the page's "create" form
--}}
@props(['location', 'highlighted' => [], 'canAdd' => false])

@php
    use App\Filament\Resources\Locations\LocationResource;

    // Number every column and row of a small grid, and every fifth of a large one.
    $numbers = fn (int $count) => array_filter(range(1, $count), fn (int $number) => $count <= 12 || $number === 1 || $number % 5 === 0);
    $isDimming = $location->children->filter->isPlaced()->whereIn('id', $highlighted)->isNotEmpty();
@endphp

<div
    class="app-map-scroll"
    x-data="{ column: null, row: null }"
    x-init="$nextTick(() => {
        const spot = $el.querySelector('.app-map-spot-highlighted')
        if (spot) $el.scrollLeft = spot.offsetLeft - ($el.clientWidth - spot.offsetWidth) / 2
    })"
>
    <div
        @class(['app-map', "app-map-{$location->type->value}", 'app-map-dimming' => $isDimming])
        style="--columns: {{ $location->grid_columns }}; --rows: {{ $location->grid_rows }};@if ($location->color) --map-color: {{ $location->color }};@endif"
    >
        <div class="app-map-columns" aria-hidden="true">
            @foreach ($numbers($location->grid_columns) as $number)
                <span style="left: calc({{ $number - 0.5 }} / var(--columns) * 100%)">{{ $number }}</span>
            @endforeach
        </div>
        <div class="app-map-rows" aria-hidden="true">
            @foreach ($numbers($location->grid_rows) as $number)
                <span style="top: calc({{ $number - 0.5 }} / var(--rows) * 100%)">{{ $number }}</span>
            @endforeach
        </div>

        <div
            class="app-map-grid"
            @if ($canAdd)
                x-on:mousemove="
                    const box = $el.getBoundingClientRect()
                    column = $event.target.closest('a') ? null : Math.min({{ $location->grid_columns }}, Math.floor(($event.clientX - box.left) / box.width * {{ $location->grid_columns }}) + 1)
                    row = Math.min({{ $location->grid_rows }}, Math.floor(($event.clientY - box.top) / box.height * {{ $location->grid_rows }}) + 1)
                "
                x-on:mouseleave="column = null"
                x-on:click="
                    if ($event.target.closest('a')) return
                    const box = $el.getBoundingClientRect()
                    $wire.mountAction('create', {
                        column: Math.min({{ $location->grid_columns }}, Math.floor(($event.clientX - box.left) / box.width * {{ $location->grid_columns }}) + 1),
                        row: Math.min({{ $location->grid_rows }}, Math.floor(($event.clientY - box.top) / box.height * {{ $location->grid_rows }}) + 1),
                    })
                "
            @endif
        >
            @foreach ($location->sortedChildren()->filter->isPlaced() as $child)
                <a
                    href="{{ LocationResource::getUrl('view', ['record' => $child]) }}"
                    wire:key="spot-{{ $child->id }}"
                    title="{{ $child->name === null ? '' : "{$child->name}, " }}{{ $child->position() }}"
                    @class([
                        'app-map-spot',
                        "app-map-spot-{$child->type->value}",
                        'app-map-spot-highlighted' => in_array($child->id, $highlighted, true),
                    ])
                    style="left: calc({{ $child->column - 1 }} / var(--columns) * 100%); top: calc({{ $child->row - 1 }} / var(--rows) * 100%); width: calc({{ $child->width }} / var(--columns) * 100%); height: calc({{ $child->height }} / var(--rows) * 100%);@if ($child->color) --spot-color: {{ $child->color }}; --spot-text: {{ $child->textColor() }};@endif"
                ><span>{{ $child->name }}</span></a>
            @endforeach

            @if ($canAdd)
                <div
                    class="app-map-pointer"
                    x-cloak
                    x-show="column !== null"
                    x-bind:style="{ left: `${(column - 1) / {{ $location->grid_columns }} * 100}%`, top: `${(row - 1) / {{ $location->grid_rows }} * 100}%` }"
                ><span x-text="`Row ${row}, Column ${column}`"></span></div>
            @endif
        </div>
    </div>
</div>
