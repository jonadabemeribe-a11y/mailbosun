<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Live mail map</x-slot>
        <x-slot name="description">Email arriving and leaving as it happens. Arriving: green delivered, amber to Spam, red refused, grey delayed. Leaving: blue sent, violet retrying, pink bounced.</x-slot>

        @include('map.live-map', ['initial' => $initial, 'page' => false])
    </x-filament::section>
</x-filament-widgets::widget>
