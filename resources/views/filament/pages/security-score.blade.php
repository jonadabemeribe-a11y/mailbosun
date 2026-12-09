<x-filament-panels::page>
    @php
        $circumference = 2 * pi() * 44;
        $lost = collect($items)->groupBy('area')->map(fn ($group) => $group->sum('points'))->sortDesc();
        $bands = [['F', 0, $grades['D']], ['D', $grades['D'], $grades['C']], ['C', $grades['C'], $grades['B']], ['B', $grades['B'], $grades['A']], ['A', $grades['A'], 101]];
        // The bands are drawn the same width; the marker sits inside its own band by how far the score is through it.
        $band = collect($bands)->search(fn ($b) => $score >= $b[1] && $score < $b[2]);
        $through = ($score - $bands[$band][1]) / max(1, min(100, $bands[$band][2]) - $bands[$band][1]);
        $marker = round(($band + $through) / count($bands) * 100, 1);
    @endphp

    <div class="mg-card mg-head" style="grid-template-columns: auto minmax(0, 1fr);">
        <section style="display:flex; align-items:center; gap:20px;">
            <span class="mg-ring" style="width:120px; height:120px;">
                <svg viewBox="0 0 100 100" aria-hidden="true">
                    <circle cx="50" cy="50" r="44" fill="none" stroke="rgba(148,163,184,.16)" stroke-width="8" />
                    <circle cx="50" cy="50" r="44" fill="none" stroke="{{ $color }}" stroke-width="8" stroke-linecap="round"
                        stroke-dasharray="{{ round($circumference, 2) }}" stroke-dashoffset="{{ round($circumference * (1 - $score / 100), 2) }}" />
                </svg>
                <b style="color: {{ $color }}; font-size:46px;">{{ $grade }}</b>
            </span>
            <div>
                <div class="mg-eyebrow">Security score</div>
                <div class="mg-num" style="font-size:36px; font-weight:700; color:#fff; line-height:1.1;">{{ $score }}<span style="font-size:16px; font-weight:500; color: var(--mg-muted)"> / 100</span></div>
                <div class="mg-eyebrow" style="margin-top:2px;">{{ count($items) ? count($items).' '.str('thing')->plural(count($items)).' cost points' : 'Nothing costs points' }}</div>
            </div>
        </section>
        <section>
            {{-- Where the score sits on the A–F scale. --}}
            <div class="mg-eyebrow" style="margin-bottom:10px;">How the grade is worked out: 100 points, less for each thing below. Worked out again every time this page opens; one score a day is kept for the trend.</div>
            <div style="position:relative; display:flex; gap:3px; height:10px; margin:22px 0 6px;">
                @foreach ($bands as [$letter, $from, $to])
                    <span style="flex: 1; border-radius:99px; background: {{ \App\Guard\SecurityScore::color($letter) }}; opacity: {{ $letter === $grade ? 1 : .28 }};"></span>
                @endforeach
                <span style="position:absolute; left: calc({{ $marker }}% - 6px); top:-18px; font-size:11px; color:#fff;">▼</span>
            </div>
            <div style="display:flex; gap:3px; font-size:11.5px; color: var(--mg-muted);">
                @foreach ($bands as [$letter, $from, $to])
                    <span style="flex: 1; text-align:center;">{{ $letter }} · {{ $from }}{{ $to > 100 ? '+' : '–'.($to - 1) }}</span>
                @endforeach
            </div>
            @if ($lost->isNotEmpty())
                <div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:16px;">
                    @foreach ($lost as $area => $points)
                        <span class="mg-pill" style="padding:4px 10px;">{{ $area }} <b style="color:#fecaca">−{{ $points }}</b></span>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <div class="mg-card mg-panel">
        <header><h3>What costs points, biggest first</h3></header>
        @forelse ($items as $item)
            <div style="display:flex; gap:14px; align-items:flex-start; padding:12px 0; border-top: {{ $loop->first ? '0' : '1px solid var(--mg-line)' }};">
                <span class="mg-num" style="flex:none; min-width:46px; padding:3px 0; border-radius:8px; text-align:center; font-size:14px; font-weight:700; color:#fecaca; background:rgba(248,113,113,.14);">−{{ $item['points'] }}</span>
                <div style="flex:1; min-width:0;">
                    <div class="mg-eyebrow">{{ $item['area'] }}</div>
                    <div style="font-size:14px; font-weight:600; color:#fff; overflow-wrap:anywhere;">{{ $item['problem'] }}</div>
                    <div style="font-size:13px; color: var(--mg-muted);">{{ $item['fix'] }}</div>
                </div>
                @if ($item['url'])
                    <x-filament::button tag="a" :href="$item['url']" size="sm" color="gray" outlined>Open</x-filament::button>
                @endif
            </div>
        @empty
            <p style="font-size:14px; color: var(--mg-muted);">Nothing costs points right now: every protection is on, the server is healthy and no alert is waiting.</p>
        @endforelse
    </div>

    @if (count($history) > 1)
        @php
            $days = collect($history);
            $width = 760;
            $height = 150;
            $y = fn ($s) => round($height - 6 - $s / 100 * ($height - 12), 1);
            $step = $width / max(1, $days->count() - 1);
            $points = $days->values()->map(fn ($s, $i) => round($i * $step, 1).','.$y($s));
            $labels = $days->keys()->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('j M'))->values();
            $tips = $days->values()->map(fn ($s, $i) => $labels[$i].': '.$s.' ('.\App\Guard\SecurityScore::grade((int) $s).')');
        @endphp
        <div class="mg-card mg-panel">
            <header><h3>The last {{ count($history) }} days</h3></header>
            <div style="position:relative;"
                x-data="{ i: null, tips: @js($tips), at(e) { const r = this.$el.getBoundingClientRect(); const x = ((e.touches ? e.touches[0].clientX : e.clientX) - r.left) / r.width; this.i = Math.max(0, Math.min(this.tips.length - 1, Math.round(x * (this.tips.length - 1)))); } }"
                x-on:mousemove="at($event)" x-on:touchstart.passive="at($event)" x-on:mouseleave="i = null">
                <svg viewBox="0 0 {{ $width }} {{ $height }}" preserveAspectRatio="none" style="display:block; width:100%; height:170px;" role="img" aria-label="Security score day by day, from {{ $tips->first() }} to {{ $tips->last() }}">
                    @foreach ($grades as $letter => $line)
                        <line x1="0" x2="{{ $width }}" y1="{{ $y($line) }}" y2="{{ $y($line) }}" stroke="rgba(148,163,184,.12)" vector-effect="non-scaling-stroke" />
                    @endforeach
                    <polygon points="0,{{ $height }} {{ $points->implode(' ') }} {{ $width }},{{ $height }}" fill="{{ $color }}" opacity=".12" />
                    <polyline points="{{ $points->implode(' ') }}" fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                    <line x-show="i !== null" :x1="(i ?? 0) * {{ $step }}" :x2="(i ?? 0) * {{ $step }}" y1="0" y2="{{ $height }}" stroke="rgba(226,232,240,.35)" vector-effect="non-scaling-stroke" />
                </svg>
                @foreach ($grades as $letter => $line)
                    <span style="position:absolute; right:4px; top: calc({{ $y($line) / $height * 170 }}px - 16px); font-size:10.5px; color: var(--mg-muted);">{{ $letter }} {{ $line }}</span>
                @endforeach
                <span class="mg-spark" style="position:absolute; inset:0; height:auto; pointer-events:none;"><span class="tip" x-cloak x-show="i !== null" x-text="i !== null ? tips[i] : ''" :style="`left: ${i / (tips.length - 1) * 100}%; top: -8px`"></span></span>
            </div>
            <div style="display:flex; justify-content:space-between; font-size:11.5px; color: var(--mg-muted); margin-top:6px;"><span>{{ $labels->first() }}</span><span>{{ $labels->last() }}</span></div>
        </div>
    @endif
</x-filament-panels::page>
