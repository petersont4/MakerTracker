{{-- The stores to choose from, when an item has more than one purchase link. --}}
<div class="app-choices">
    @foreach ($links as $link)
        <a href="{{ $link->url }}" target="_blank" rel="noopener">
            <strong>{{ $link->label() }}</strong>
            <span class="app-note">{{ Str::limit($link->url, 70) }}</span>
        </a>
    @endforeach
</div>
