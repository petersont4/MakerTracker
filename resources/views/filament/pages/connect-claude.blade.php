<x-filament-panels::page>
    <style>
        .app-steps { list-style: decimal; padding-left: 1.25rem; display: grid; gap: .5rem; font-size: .875rem; }
        .app-token { font-family: monospace; }
    </style>

    @if ($token !== null)
        <x-filament::section heading="Token" description="Copy it now. It isn't shown again.">
            <x-filament::input.wrapper>
                <x-filament::input class="app-token" type="text" readonly :value="$token" x-on:focus="$el.select()" aria-label="Token" autocomplete="off" />
            </x-filament::input.wrapper>
        </x-filament::section>
    @endif

    <x-filament::section heading="Connect Claude on a computer">
        <x-slot name="afterHeader">
            <x-filament::badge :color="$this->isOn() ? 'success' : 'gray'">{{ $this->isOn() ? 'On' : 'Off' }}</x-filament::badge>
        </x-slot>

        <ol class="app-steps">
            <li>Click <strong>{{ $this->isOn() ? 'New token' : 'Create token' }}</strong> and copy the token.</li>
            <li>Click <strong>Download extension</strong> and open the file. It opens in the Claude app.</li>
            <li>Click <strong>Install</strong> and paste the token.</li>
            <li>Ask Claude something, such as "What is low in MakerTracker?"</li>
        </ol>
    </x-filament::section>

    <x-filament::section heading="What Claude can do">
        <ul class="app-steps" style="list-style: disc">
            <li>Look up everything.</li>
            <li>Add and change supplies, tools, locations, purchases, orders, stock, customers and projects.</li>
            <li>It can't delete anything, create invoices, record payments or change settings.</li>
            <li>It only works on your own network.</li>
        </ul>
    </x-filament::section>
</x-filament-panels::page>
