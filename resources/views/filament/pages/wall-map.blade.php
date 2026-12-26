@php
    use App\Filament\Resources\Locations\LocationResource;
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
            <x-filament::input type="search" wire:model.live.debounce.300ms="find" placeholder="Find a drawer, compartment, shelf or bin" aria-label="Find a place" autocomplete="off" />
        </x-filament::input.wrapper>

        @if (trim($find) !== '')
            <div class="app-matches" aria-live="polite">
                @forelse ($matches->take(12) as $match)
                    <div wire:key="match-{{ $match->id }}">
                        <a href="{{ LocationResource::getUrl('view', ['record' => $match]) }}">{{ $match->fullName() }}</a>
                        <span class="app-note">{{ $match->position() }}</span>
                    </div>
                @empty
                    <p class="app-note">No place has this in its label.</p>
                @endforelse
                @if ($matches->count() > 12)
                    <p class="app-note">And {{ $matches->count() - 12 }} more. Type more of the label to find fewer.</p>
                @endif
            </div>
        @endif
    </x-filament::section>

    @forelse ($boards as $board)
        <x-filament::section wire:key="board-{{ $board->id }}-{{ implode('-', $highlighted) }}">
            <x-slot name="heading">
                <a href="{{ LocationResource::getUrl('view', ['record' => $board]) }}">{{ $board->label() }}</a>
            </x-slot>
            <x-grid-map :location="$board" :highlighted="$highlighted" />
        </x-filament::section>
    @empty
        <p class="app-note">There are no wall boards yet. Add one under <a href="{{ LocationResource::getUrl() }}" style="text-decoration: underline">Locations</a>.</p>
    @endforelse
</x-filament-panels::page>
