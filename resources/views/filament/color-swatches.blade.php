{{-- Buttons under the color field that fill it in. --}}
<div class="app-swatches">
    @foreach ($colors as $color)
        <button
            type="button"
            class="app-swatch"
            style="background: {{ $color }}"
            title="{{ $color }}"
            aria-label="Use the color {{ $color }}"
            x-on:click="$wire.$set(@js($statePath), @js($color), false)"
        ></button>
    @endforeach
</div>
