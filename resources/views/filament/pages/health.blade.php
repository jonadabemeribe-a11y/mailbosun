<x-filament-panels::page>
    @php
        $company = config('guard.company');
        $about = [
            'Reputation' => "Is the server on a spam blocklist? Being listed makes other companies refuse {$company}'s mail.",
            'Records' => "The DNS records that prove {$company}'s mail is genuine.",
            'Certificates' => 'The padlocks for mail, MailBosun and the website.',
            'Server' => 'Room on the server and mail waiting to go out.',
        ];
        $icons = ['Reputation' => 'heroicon-o-shield-check', 'Records' => 'heroicon-o-document-check', 'Certificates' => 'heroicon-o-lock-closed', 'Server' => 'heroicon-o-server-stack'];
        $all = $groups->flatten();
        $failing = $all->where('status', 'fail')->count();
        $warning = $all->where('status', 'warn')->count();
        $tone = $failing ? 'bad' : ($warning ? 'warn' : 'good');
    @endphp
    <div wire:poll.15s style="display:grid; gap:1rem;">
        <div class="mg-card mg-head {{ $all->isEmpty() ? '' : $tone }}" style="grid-template-columns: minmax(0, 1fr) auto;">
            <section>
                <span class="mg-pill"><span class="mg-dot {{ $all->isEmpty() ? 'off' : $tone }}"></span>
                    {{ $all->isEmpty() ? 'Not checked yet' : ($failing ? $failing.' failing' : ($warning ? $warning.' to look at' : 'Everything passes')) }}
                </span>
                <h2>{{ $all->isEmpty() ? 'No results yet' : ($failing ? 'The server needs attention' : ($warning ? 'Healthy, with things to improve' : 'The server is healthy')) }}</h2>
                <div class="mg-meta">
                    <span>
                        @if ($checkedAt)
                            Last checked {{ \Illuminate\Support\Carbon::parse($checkedAt)->diffForHumans() }} · checked every day; anything failing raises a warning alert
                        @else
                            Runs within a day, or press "Check now"
                        @endif
                    </span>
                    @if ($pending) <span style="color: var(--mg-warn)"><span class="mg-dot warn live"></span>Checking now…</span> @endif
                </div>
            </section>
            @if ($all->isNotEmpty())
                <section style="display:flex; gap:22px; align-items:center;">
                    @foreach (['ok' => ['Pass', 'var(--mg-good)'], 'warn' => ['Look at', 'var(--mg-warn)'], 'fail' => ['Failing', 'var(--mg-bad)']] as $status => [$label, $color])
                        <div>
                            <div class="mg-num" style="font-size:28px; font-weight:700; color: {{ $all->where('status', $status)->count() ? $color : 'var(--mg-muted)' }}">{{ $all->where('status', $status)->count() }}</div>
                            <div class="mg-eyebrow">{{ $label }}</div>
                        </div>
                    @endforeach
                </section>
            @endif
        </div>

        <div style="display:grid; gap:1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 460px), 1fr));">
            @foreach ($about as $group => $text)
                @if (isset($groups[$group]))
                    @php($bad = $groups[$group]->whereIn('status', ['fail', 'warn'])->count())
                    <div class="mg-card mg-panel">
                        <header>
                            <h3 style="display:flex; align-items:center; gap:8px;"><x-filament::icon :icon="$icons[$group]" style="width:18px; height:18px; color: var(--mg-muted)" />{{ $group }}</h3>
                            <span class="mg-tag {{ $bad ? 'warn' : 'on' }}">{{ $groups[$group]->where('status', 'ok')->count() }} / {{ $groups[$group]->count() }} pass</span>
                        </header>
                        <p class="mg-eyebrow" style="margin:-4px 0 8px">{{ $text }}</p>
                        <ul class="mg-rows">
                            @foreach ($groups[$group]->sortBy(fn ($c) => ['fail' => 0, 'warn' => 1][$c->status] ?? 2) as $check)
                                @php($state = ['ok' => 'good', 'warn' => 'warn', 'fail' => 'bad'][$check->status] ?? 'off')
                                <li style="align-items:flex-start;">
                                    <span class="mg-dot {{ $state }}" style="margin-top:6px"></span>
                                    <span style="flex:1; min-width:0;">
                                        <span style="display:block; font-weight:600;">{{ $check->check }}</span>
                                        <span style="display:block; font-size:12.5px; color: {{ $check->status === 'ok' ? 'var(--mg-muted)' : ($check->status === 'fail' ? 'var(--mg-bad)' : 'var(--mg-warn)') }}; overflow-wrap:anywhere;">{{ $check->detail }}</span>
                                    </span>
                                    <span class="mg-tag {{ ['ok' => 'on', 'warn' => 'warn', 'fail' => 'bad'][$check->status] ?? 'off' }}">{{ ['ok' => 'Pass', 'warn' => 'Look at', 'fail' => 'Failing'][$check->status] ?? $check->status }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
