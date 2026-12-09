{{-- Top bar: install MailBosun as an app, and turn alert notifications on or off for this device. --}}
<div x-data="mgAppButtons()" style="position:relative; display:flex; align-items:center; gap:8px; margin-inline-end:8px;">
    <button type="button" x-show="!installed && (canInstall || ios)" x-cloak x-on:click="install()"
        style="display:inline-flex; flex-direction:row; align-items:center; white-space:nowrap; gap:6px; padding:6px 10px; border-radius:8px; border:1px solid rgba(56,189,248,.4); color:#7dd3fc; background:rgba(56,189,248,.08); font-size:12px; font-weight:600; cursor:pointer;"
        title="Install MailBosun as an app on this device">
        <x-filament::icon icon="heroicon-o-arrow-down-tray" style="width:16px; height:16px; flex-shrink:0;" /> <span class="mg-hide-sm">Install app</span>
    </button>
    <button type="button" x-show="pushSupported" x-cloak x-on:click="toggleNotifications()" :disabled="busy"
        :style="`display:inline-flex; flex-direction:row; align-items:center; white-space:nowrap; gap:6px; padding:6px 10px; border-radius:8px; font-size:12px; font-weight:600; cursor:pointer; border:1px solid ${subscribed ? 'rgba(52,211,153,.5)' : 'rgba(148,163,184,.35)'}; color:${subscribed ? '#6ee7b7' : '#94a3b8'}; background:${subscribed ? 'rgba(52,211,153,.1)' : 'transparent'};`"
        :title="subscribed ? 'Alert notifications are on for this device (click to turn off)' : 'Get a notification on this device when MailBosun raises an alert'">
        <x-filament::icon icon="heroicon-o-bell-alert" style="width:16px; height:16px; flex-shrink:0;" />
        <span class="mg-hide-sm" x-text="subscribed ? (localMode ? 'Alerts on (while open)' : 'Alerts on') : 'Turn on alerts'"></span>
    </button>
    <div x-show="note" x-cloak x-text="note" x-transition
        style="position:absolute; top:calc(100% + 10px); right:0; width:260px; padding:10px 12px; border-radius:10px; background:#0b1324; border:1px solid rgba(56,189,248,.35); color:#e2e8f0; font-size:12px; line-height:1.5; z-index:50; box-shadow:0 8px 24px rgba(0,0,0,.5);"></div>
</div>
<style>@media (max-width: 640px) { .mg-hide-sm { display: none; } }</style>
