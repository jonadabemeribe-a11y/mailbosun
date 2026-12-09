<x-filament-panels::page>
    {{-- The Save bar stays at the bottom of the screen and says when something has changed but is not saved yet. --}}
    <form wire:submit="save" class="mg-settings space-y-6" x-data="{ changed: false }" x-init="$nextTick(() => $el.querySelector('.fi-tabs-item.fi-active')?.scrollIntoView({ block: 'nearest', inline: 'center' }))" x-on:input="changed = true" x-on:change="changed = true">
        {{ $this->form }}

        <div class="mg-save-bar" x-on:settings-saved.window="changed = false">
            <span x-show="changed" x-cloak class="dirty">You have changes that are not saved yet</span>
            <span x-show="!changed">Changes apply within a minute of saving</span>
            <x-filament::button type="submit" icon="heroicon-m-check">Save settings</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
