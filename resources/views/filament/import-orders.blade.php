{{-- In the preview of receipts: the orders that will be added, to compare with the receipts. --}}
@if ($orders->isNotEmpty())
    <x-filament::section>
        <x-slot name="heading">{{ $orders->count() === 1 ? 'New order' : "New orders ({$orders->count()})" }}</x-slot>
        <div class="app-places">
            @foreach ($orders as $order)
                <div class="app-place">
                    <div>
                        <strong>{{ $order['name'] }}</strong>
                        <p class="app-note">{{ $order['date'] }}</p>
                        <p class="app-note">{{ $order['items'] }} {{ Str::plural('item', $order['items']) }}</p>
                        <p class="app-note">Shipping: {{ $order['shipping'] === null ? 'None' : Number::currency($order['shipping']) }}</p>
                        <p class="app-note">Tax: {{ $order['tax'] === null ? 'None' : Number::currency($order['tax']) }}</p>
                        <p class="app-note">Total: {{ Number::currency($order['total']) }}{{ $order['has_unknown_cost'] ? ' (a cost is unknown)' : '' }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>
@endif
