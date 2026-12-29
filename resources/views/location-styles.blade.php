{{-- Styles for the location pages, the location map, the images of items and imports. --}}
<style>
    .app-map-scroll { position: relative; overflow-x: auto; padding: .5rem; }

    /* --cell-min keeps a big board readable on a phone, where it scrolls sideways. */
    .app-map {
        --cell-min: 1rem;
        --cell-max: 2.25rem;
        --ruler: 1.5rem;
        display: grid;
        grid-template: var(--ruler) auto / var(--ruler) minmax(calc(var(--columns) * var(--cell-min)), calc(var(--columns) * var(--cell-max)));
        font-size: .7rem;
        line-height: 1.15;
    }

    .app-map-drawer { --cell-min: 4.5rem; --cell-max: 9rem; font-size: .8rem; }

    /* Small maps next to each other, in the form of a tool or supply. */
    .app-map-preview { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: 1rem; align-items: start; }
    .app-map-preview .app-map { --cell-min: 0rem; --cell-max: 1.1rem; font-size: .5rem; }
    .app-map-preview .app-map-drawer { --cell-max: 5rem; font-size: .65rem; }
    .app-map-preview .app-map-spot-highlighted { font-size: .75rem; }
    .app-map-preview .app-photo { max-height: 18rem; }

    .app-map-columns { grid-area: 1 / 2; position: relative; }
    .app-map-rows { grid-area: 2 / 1; position: relative; }
    .app-map-columns span, .app-map-rows span { position: absolute; color: var(--gray-500); font-size: .7rem; }
    .app-map-columns span { bottom: .25rem; transform: translateX(-50%); }
    .app-map-rows span { right: .35rem; transform: translateY(-50%); }
    .dark .app-map-columns span, .dark .app-map-rows span { color: var(--gray-400); }

    .app-map-grid {
        grid-area: 2 / 2;
        position: relative;
        aspect-ratio: var(--columns) / var(--rows);
        border-radius: .25rem;
        outline: 1px solid var(--gray-400);
        background-color: var(--map-color, var(--gray-200));
        background-image: linear-gradient(to right, rgb(128 128 128 / .35) 1px, transparent 1px), linear-gradient(to bottom, rgb(128 128 128 / .35) 1px, transparent 1px);
        background-size: calc(100% / var(--columns)) calc(100% / var(--rows));
    }
    .dark .app-map-grid { background-color: var(--map-color, var(--gray-800)); }

    .app-map-spot {
        position: absolute;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        padding: 1px 2px;
        border: 1px solid rgb(0 0 0 / .55);
        border-radius: .2rem;
        background-color: var(--spot-color, #e4e4e7);
        color: var(--spot-text, #000);
        text-align: center;
        overflow-wrap: anywhere;
    }
    .app-map-spot span { max-height: 100%; overflow: hidden; }
    .app-map-spot-hook { border-radius: 9999px; }
    .app-map-spot:hover, .app-map-spot:focus-visible { z-index: 2; outline: 2px solid #fff; box-shadow: 0 0 0 4px #000; }

    .app-map-dimming .app-map-spot:not(.app-map-spot-highlighted, :hover, :focus-visible) { opacity: .3; }
    .app-map-spot-highlighted { z-index: 1; outline: 3px solid #fff; box-shadow: 0 0 0 6px #000; font-weight: 700; }

    @media (prefers-reduced-motion: no-preference) {
        .app-map-spot-highlighted { animation: app-map-blink 1s ease-in-out 3; }
        @keyframes app-map-blink { 50% { box-shadow: 0 0 0 14px rgb(0 0 0 / .4); } }
    }

    .app-map-pointer {
        position: absolute;
        z-index: 3;
        width: calc(100% / var(--columns));
        height: calc(100% / var(--rows));
        border: 2px solid #fff;
        outline: 1px solid #000;
        pointer-events: none;
    }
    .app-map-pointer span { position: absolute; bottom: calc(100% + .3rem); left: 50%; transform: translateX(-50%); padding: .15rem .4rem; border-radius: .25rem; background: #000; color: #fff; white-space: nowrap; }

    .app-swatches { display: flex; flex-wrap: wrap; gap: .4rem; }
    .app-swatch { width: 1.6rem; height: 1.6rem; border-radius: 9999px; border: 1px solid rgb(128 128 128 / .7); cursor: pointer; }

    .app-places { display: grid; grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr)); gap: .75rem; }
    .app-place { overflow: hidden; border: 1px solid var(--gray-300); border-radius: .5rem; }
    .app-place:hover { border-color: var(--gray-500); }
    .dark .app-place { border-color: var(--gray-700); }
    .app-place img { width: 100%; height: 8rem; object-fit: cover; }
    .app-place img.app-place-icon { height: 4rem; padding: .5rem .5rem 0; }
    /* The whole item, not only the middle of it. */
    img.app-item-image { object-fit: contain; }
    .app-place div { padding: .6rem .75rem; }
    .app-place strong { font-weight: 600; overflow-wrap: anywhere; }
    .app-photo { max-width: 100%; max-height: 32rem; border-radius: .5rem; }

    .app-note { color: var(--gray-600); font-size: .875rem; }
    .dark .app-note { color: var(--gray-400); }
    .app-stack { display: grid; gap: 1.5rem; }
    .app-matches { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr)); gap: .35rem 1rem; margin-top: 1rem; font-size: .875rem; }
    .app-matches a, .app-links a { text-decoration: underline; }
    .app-summary { cursor: pointer; font-size: .875rem; text-decoration: underline; }
    .app-without-position { display: grid; gap: .35rem; font-size: .875rem; }
    .app-map-scroll + .app-without-position, .app-note + .app-without-position { margin-top: 1rem; }
    .app-choices { display: grid; gap: .5rem; }
    .app-choices a { display: grid; padding: .6rem .75rem; border: 1px solid var(--gray-300); border-radius: .5rem; overflow-wrap: anywhere; }
    .app-choices a:hover, .app-choices a:focus-visible { border-color: var(--gray-500); }
    .dark .app-choices a { border-color: var(--gray-700); }
    .app-choices strong { font-weight: 600; }
    .app-progress { display: grid; gap: .75rem; }
    .app-progress strong, .app-failed strong { font-weight: 600; }
    .app-progress progress { appearance: none; width: 100%; height: .75rem; overflow: hidden; border: 0; border-radius: 9999px; background: var(--gray-200); }
    .app-progress progress::-webkit-progress-bar { background: transparent; }
    .app-progress progress::-webkit-progress-value { background: var(--primary-600); }
    .app-progress progress::-moz-progress-bar { background: var(--primary-600); }
    .dark .app-progress progress { background: var(--gray-700); }
    .app-failed { display: grid; gap: 1rem; font-size: .875rem; overflow-wrap: anywhere; }
    .app-failed a { text-decoration: underline; }
    .app-links { display: flex; flex-wrap: wrap; gap: .25rem 1rem; }
</style>
