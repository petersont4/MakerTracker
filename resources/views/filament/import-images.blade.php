{{-- The images of an import: how far the downloads are, and which ones failed. --}}
<div class="app-stack">
    @if ($waiting > 0)
        <x-filament::section>
            <div class="app-progress" wire:poll.1s.keep-alive="downloadImages">
                <strong>Downloading images: {{ Number::format($total - $waiting) }} of {{ Number::format($total) }}</strong>
                <progress max="{{ $total }}" value="{{ $total - $waiting }}" aria-label="Downloaded images"></progress>
                <p class="app-note">Keep this page open. If you leave, open Import to continue.</p>
            </div>
        </x-filament::section>
    @endif

    @if ($failed->isNotEmpty())
        <x-filament::section>
            <x-slot name="heading">{{ $failed->count() === 1 ? '1 image wasn\'t downloaded' : Number::format($failed->count()).' images weren\'t downloaded' }}</x-slot>
            <x-slot name="description">{{ $failed->count() === 1 ? 'The item was imported without it.' : 'The items were imported without them.' }}</x-slot>
            <div class="app-failed">
                @foreach ($failed as $image)
                    <div>
                        <a href="{{ $image['item'] }}" target="_blank"><strong>{{ $image['name'] }}</strong></a>
                        <p>{{ $image['error'] }}</p>
                        <a href="{{ $image['url'] }}" target="_blank" rel="noopener noreferrer" class="app-note">{{ Str::limit($image['url'], 100) }}</a>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
</div>
