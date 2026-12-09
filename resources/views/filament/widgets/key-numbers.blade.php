<x-filament-widgets::widget>
    <div class="mg-kpis">
        @foreach ($tiles as $tile)
            @php($tag = isset($tile['extra']) ? 'div' : 'a')
            <{{ $tag }} @if ($tag === 'a') href="{{ $tile['url'] }}" @endif class="mg-card mg-kpi {{ $tile['frame'] ?? '' }}">
                <header>
                    <x-filament::icon :icon="$tile['icon']" />
                    @if ($tag === 'div')
                        <a href="{{ $tile['url'] }}" class="mg-eyebrow" style="text-decoration:none">{{ $tile['label'] }} →</a>
                    @else
                        <span class="mg-eyebrow">{{ $tile['label'] }}</span>
                    @endif
                </header>
                <div class="mg-value mg-num">{{ number_format($tile['value']) }}@isset($tile['suffix'])<small>{{ $tile['suffix'] }}</small>@endisset</div>
                <div class="mg-sub {{ $tile['tone'] }}">{{ $tile['sub'] }}</div>
                @isset($tile['trend'])
                    <x-spark :values="$tile['trend']['values']" :labels="$tile['trend']['labels']" :color="$tile['color']" :unit="$tile['unit']" />
                @endisset
                @isset($tile['extra'])
                    @foreach ($tile['extra'] as $line)
                        <a href="{{ $line['url'] }}" class="mg-sub {{ $line['tone'] }}" style="text-decoration:none; display:flex; align-items:center; gap:6px; margin-top:4px;">
                            <span class="mg-dot {{ $line['tone'] ?: 'off' }}"></span>{{ $line['text'] }}
                        </a>
                    @endforeach
                @endisset
            </{{ $tag }}>
        @endforeach
    </div>
</x-filament-widgets::widget>
