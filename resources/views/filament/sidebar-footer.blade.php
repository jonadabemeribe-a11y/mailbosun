{{-- Bottom of the side menu: the security grade and whether the watcher is running. --}}
@php
    $score = cache()->remember('sidebar:security-score', 60, fn () => app(\App\Guard\SecurityScore::class)->calculate());
    [$watcherState, $watcherText] = app(\App\Guard\Status::class)->watcher();
    $color = \App\Guard\SecurityScore::color($score['grade']);
@endphp
<div class="mg-side-foot" x-show="$store.sidebar.isOpen" x-cloak>
    <a href="{{ \App\Filament\Pages\SecurityScorePage::getUrl() }}" class="mg-side-score">
        <b style="color: {{ $color }}; border-color: {{ $color }}">{{ $score['grade'] }}</b>
        <span>
            <span class="mg-eyebrow">Security score</span>
            <span class="mg-num" style="display:block; color:#fff; font-weight:600;">{{ $score['score'] }} / 100</span>
        </span>
    </a>
    <div class="mg-side-watch"><span class="mg-dot {{ $watcherState }} {{ $watcherState === 'good' ? 'live' : '' }}"></span>{{ $watcherText }}</div>
</div>
