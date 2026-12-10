{{-- Top bar: install MailBosun as an app, and turn alert notifications on or off for this device.
     Buttons the same height as everything else in the bar; the dot says whether alerts are on (green), only
     while MailBosun is open (amber, this browser's push service does not work) or off (grey). --}}
<div x-data="mgAppButtons()" class="mg-topbar-tools">
    <button type="button" class="mg-tool" x-show="!installed && (canInstall || ios)" x-cloak x-on:click="install()"
        title="Install MailBosun as an app on this device" aria-label="Install MailBosun as an app">
        <x-filament::icon icon="heroicon-o-arrow-down-tray" class="mg-tool-icon" />
    </button>
    <button type="button" class="mg-tool mg-tool-wide" x-show="pushSupported" x-cloak x-on:click="toggleNotifications()" :disabled="busy"
        :class="subscribed ? (localMode ? 'is-local' : 'is-on') : 'is-off'"
        :title="subscribed ? (localMode ? 'Alerts pop up while MailBosun is open (click to turn off)' : 'Alert notifications are on for this device (click to turn off)') : 'Get a notification on this device when MailBosun raises an alert'"
        :aria-label="subscribed ? 'Alerts are on: turn off' : 'Turn on alerts'">
        <x-filament::icon icon="heroicon-o-bell" class="mg-tool-icon" x-show="subscribed" />
        <x-filament::icon icon="heroicon-o-bell-slash" class="mg-tool-icon" x-show="!subscribed" />
        <span class="mg-tool-label" x-text="subscribed ? 'Alerts on' : 'Alerts off'"></span>
        <span class="mg-tool-dot"></span>
    </button>
    <div x-show="note" x-cloak x-text="note" x-transition class="mg-tool-note"></div>
</div>
