@php
    use App\Enums\LocationType;
    use App\Filament\Resources\Locations\LocationResource;
    use App\Filament\Resources\Supplies\SupplyResource;
    use App\Filament\Resources\Tools\ToolResource;
    use App\Models\Tool;

    $location = $this->getRecord();
@endphp

<x-filament-panels::page>
    @if ($location->hasGrid())
        <x-filament::section>
            <x-slot name="heading">{{ $location->type === LocationType::Board ? 'Map' : 'Compartments' }}</x-slot>
            <x-slot name="description">Click an empty space to add something, or an item on the map to open it.</x-slot>
            <x-grid-map :location="$location" :can-add="true" />
            <x-locations-without-position :location="$location" />
        </x-filament::section>
    @elseif ($location->type->canHaveGrid() && $location->children->isNotEmpty())
        <x-filament::section>
            <x-slot name="heading">{{ $location->type === LocationType::Board ? 'Drawers and hooks' : 'Compartments' }}</x-slot>
            <x-slot name="description">To give these a position, choose Edit and fill in how many columns and rows this {{ $location->type === LocationType::Board ? 'board' : 'drawer' }} has.</x-slot>
            <x-locations-without-position :location="$location" />
        </x-filament::section>
    @elseif ($location->type === LocationType::Drawer)
        <p class="app-note">This drawer has no compartments. To divide it, choose Edit and fill in how many columns and rows it has.</p>
    @elseif (LocationType::inside($location->type) !== [])
        <x-filament::section>
            <x-slot name="heading">{{ Str::plural(LocationType::inside($location->type)[0]->getLabel()) }}</x-slot>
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

    @php($items = $location->tools->concat($location->supplies->load('stockPerLocation'))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE))
    @if ($items->isNotEmpty())
        <x-filament::section>
            <x-slot name="heading">Tools and supplies</x-slot>
            <div class="app-places">
                @foreach ($items as $item)
                    <a class="app-place" href="{{ $item instanceof Tool ? ToolResource::getUrl('edit', ['record' => $item]) : SupplyResource::getUrl('edit', ['record' => $item]) }}">
                        @if ($item->image)
                            <img class="app-place-icon app-item-image" src="{{ $item->imageUrl() }}" alt="" loading="lazy">
                        @endif
                        <div>
                            <strong>{{ $item->name }}</strong>
                            <p class="app-note">{{ $item instanceof Tool ? 'Tool' : $item->unit->format($item->stockAt($location->id)) }}</p>
                        </div>
                    </a>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    <x-locations-on-map :locations="collect([$location])" />
</x-filament-panels::page>
