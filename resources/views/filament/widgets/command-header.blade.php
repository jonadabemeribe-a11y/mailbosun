<x-filament-widgets::widget>
    <div class="mg-card mg-head {{ $state }}">
        <section>
            <a href="{{ $alertsUrl }}" class="mg-pill" style="text-decoration:none; color:inherit;">
                <span class="mg-dot {{ $state }} live" style="color: {{ ['good' => 'rgba(52,211,153,.5)', 'warn' => 'rgba(251,191,36,.5)', 'bad' => 'rgba(248,113,113,.6)'][$state] }}"></span>
                {{ $label }}
            </a>
            <h2>{{ $headline }}</h2>
            <div class="mg-meta">
                <span><span class="mg-dot {{ $watcher[0] }}"></span>{{ $watcher[1] }}</span>
                <span>{{ $domains }} {{ str('domain')->plural($domains) }} · {{ $accounts }} email {{ str('account')->plural($accounts) }} watched</span>
                <span>{{ now(config('guard.timezone'))->format('D j M, g:i a') }}</span>
            </div>
            @if (\App\Guard\Edition::lite())
                <div x-data="{ open: false }" class="mg-meta" style="margin-top:10px; display:block;">
                    <span class="mg-pill" style="padding:2px 9px; font-size:11.5px;">Lite</span>
                    Watching this hosting account's mailboxes.
                    <button type="button" class="mg-link" x-on:click="open = ! open" x-text="open ? 'Hide' : 'What is left out?'" style="font-size:inherit;"></button>
                    <ul x-show="open" x-collapse style="margin:8px 0 0; padding-left:18px; list-style:disc; display:grid; gap:3px;">
                        @foreach (\App\Guard\Edition::LITE_MISSING as $missing)
                            <li>{{ $missing }}</li>
                        @endforeach
                        <li style="list-style:none; margin-left:-18px; margin-top:4px;">These need the server's own logs and firewall: install the full MailBosun as root on a VPS or dedicated server, or ask your host to.</li>
                    </ul>
                </div>
            @endif
        </section>

        <section>
            <a href="{{ $scoreUrl }}" class="mg-score" title="How the grade is worked out">
                @php($circumference = 2 * pi() * 44)
                <span class="mg-ring">
                    <svg viewBox="0 0 100 100" aria-hidden="true">
                        <circle cx="50" cy="50" r="44" fill="none" stroke="rgba(148,163,184,.16)" stroke-width="8" />
                        <circle cx="50" cy="50" r="44" fill="none" stroke="{{ $color }}" stroke-width="8" stroke-linecap="round"
                            stroke-dasharray="{{ round($circumference, 2) }}" stroke-dashoffset="{{ round($circumference * (1 - $score / 100), 2) }}" />
                    </svg>
                    <b style="color: {{ $color }}">{{ $grade }}</b>
                </span>
                <span>
                    <span class="mg-eyebrow">Security score</span>
                    <span class="mg-big mg-num" style="display:block">{{ $score }}<small> / 100</small></span>
                    @if ($change !== null)
                        <span class="mg-trend" style="color: {{ $change > 0 ? 'var(--mg-good)' : ($change < 0 ? 'var(--mg-bad)' : 'var(--mg-muted)') }}">
                            {{ $change > 0 ? '▲ +'.$change : ($change < 0 ? '▼ '.$change : 'No change') }}
                        </span>
                        <span class="mg-eyebrow"> {{ $changeLabel }}</span>
                    @endif
                    @if (count($history) > 1)
                        <span style="display:block; width:120px; margin-top:4px;">
                            <x-spark :values="$history" :labels="$historyLabels" :color="$color" fit />
                        </span>
                    @endif
                </span>
            </a>
        </section>

        <section>
            <div class="mg-eyebrow">What would raise the score most</div>
            <ul class="mg-fix">
                @forelse ($top as $item)
                    <li>
                        @if ($item['url'])
                            <a href="{{ $item['url'] }}"><span class="pts">−{{ $item['points'] }}</span><span>{{ $item['problem'] }}</span></a>
                        @else
                            <span><span class="pts">−{{ $item['points'] }}</span><span>{{ $item['problem'] }}</span></span>
                        @endif
                    </li>
                @empty
                    <li><span style="color: var(--mg-muted)">Nothing to fix: every protection is on and nothing is waiting.</span></li>
                @endforelse
            </ul>
            @if (count($items) > 3)
                <a href="{{ $scoreUrl }}" class="mg-link" style="display:inline-block; margin-top:10px; font-size:13px;">See all {{ count($items) }} →</a>
            @endif
        </section>
    </div>
</x-filament-widgets::widget>
