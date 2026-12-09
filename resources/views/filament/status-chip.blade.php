{{-- Top bar, every page: the overall state and the watcher, one click from the alerts. --}}
@php
    $status = app(\App\Guard\Status::class);
    $alerts = $status->alerts();
    [$watcherState, $watcherText] = $status->watcher();
@endphp
<a href="{{ \App\Filament\Resources\AlertResource::getUrl('index') }}" class="mg-status-chip {{ $alerts['state'] }}"
    title="{{ $alerts['label'] }} · {{ $watcherText }}">
    <span class="mg-dot {{ $alerts['state'] }} {{ $alerts['state'] === 'good' ? '' : 'live' }}"></span>
    <span class="mg-status-text">{{ $alerts['label'] }}</span>
    @if ($watcherState !== 'good')
        <span class="mg-status-watch {{ $watcherState }}">
            <x-filament::icon icon="heroicon-m-exclamation-triangle" style="width:14px; height:14px;" />
            <span class="mg-status-text">{{ $watcherState === 'bad' ? 'Watcher stopped' : 'Watcher errors' }}</span>
        </span>
    @endif
</a>
