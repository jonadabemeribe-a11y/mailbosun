<x-filament-widgets::widget>
    <div class="mg-card mg-panel">
        <header>
            <h3>Defences</h3>
            <a href="{{ $settingsUrl }}" class="mg-link" style="font-size:13px">Settings →</a>
        </header>
        <ul class="mg-rows">
            @foreach ($switches as $switch)
                <li>
                    <span class="mg-dot {{ $switch['on'] ? 'good' : 'off' }}"></span>
                    <span class="grow">{{ $switch['label'] }}</span>
                    <span class="mg-tag {{ $switch['on'] ? 'on' : 'off' }}">{{ $switch['on'] ? 'On' : 'Off' }}</span>
                </li>
            @endforeach
        </ul>

        <div class="mg-sub-h" style="display:flex; justify-content:space-between; margin-top:18px;">
            <span>Server health</span>
            <a href="{{ $healthUrl }}" class="mg-link">{{ $checks->isEmpty() ? 'Not checked yet' : $passing.' of '.$checks->count().' pass' }} →</a>
        </div>
        @if ($checks->isNotEmpty())
            <div class="mg-bar" role="img" aria-label="{{ $passing }} of {{ $checks->count() }} health checks pass">
                <i style="width: {{ round($passing / $checks->count() * 100) }}%; background: {{ $passing === $checks->count() ? 'var(--mg-good)' : 'var(--mg-warn)' }}"></i>
            </div>
            <ul class="mg-rows" style="margin-top:6px">
                @foreach ($checks->whereIn('status', ['fail', 'warn'])->take(4) as $check)
                    <li>
                        <span class="mg-dot {{ $check->status === 'fail' ? 'bad' : 'warn' }}"></span>
                        <span class="grow" title="{{ $check->detail }}">{{ $check->check }}: {{ $check->detail }}</span>
                        <span class="mg-tag {{ $check->status === 'fail' ? 'bad' : 'warn' }}">{{ $check->status === 'fail' ? 'Failing' : 'Check' }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-filament-widgets::widget>
