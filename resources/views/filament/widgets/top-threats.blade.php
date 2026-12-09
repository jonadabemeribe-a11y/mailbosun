<x-filament-widgets::widget>
    <div class="mg-card mg-panel">
        <header>
            <h3>Top threats, last 24 hours</h3>
            <a href="{{ $listUrl }}" class="mg-link" style="font-size:13px">All wrong passwords →</a>
        </header>
        @if (empty($threats))
            <p style="margin:6px 0 0; font-size:13.5px; color:var(--mg-muted)">No wrong-password attempts in the last 24 hours.</p>
        @else
            <ul class="mg-rows">
                @foreach ($threats as $threat)
                    <li>
                        @if ($threat['country'] && strlen($threat['country']) === 2)
                            <img class="mg-flag" src="/flags/{{ strtolower($threat['country']) }}.svg" alt="" loading="lazy">
                        @else
                            <span class="mg-flag" style="background:rgba(148,163,184,.2)"></span>
                        @endif
                        <a href="{{ $threat['url'] }}" class="grow" style="color:inherit; text-decoration:none">
                            <span class="mg-num" style="font-weight:600; color:#fff">{{ $threat['ip'] }}</span>
                            <span style="color:var(--mg-muted)"> · {{ $threat['place'] }}</span>
                        </a>
                        <span class="end" style="width:min(160px, 26vw); display:none" data-wide>
                            <span class="mg-bar"><i style="width:{{ $threat['share'] }}%; background:#fb923c"></i></span>
                        </span>
                        <span class="end mg-num" title="{{ $threat['accounts'] }} {{ str('account')->plural($threat['accounts']) }} tried, last {{ $threat['ago'] }} ago">
                            <b style="color:var(--mg-text)">{{ number_format($threat['tries']) }}</b> tries · {{ $threat['accounts'] }} acc.
                        </span>
                        <span class="mg-tag {{ $threat['blocked'] ? 'on' : 'warn' }}">{{ $threat['blocked'] ? 'Blocked' : 'Watching' }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
    <style>@media (min-width: 900px) { [data-wide] { display: inline-block !important; } }</style>
</x-filament-widgets::widget>
