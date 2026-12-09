<x-filament-panels::page>
    @php
        $tone = $offline || $critical ? 'bad' : ($warnings ? 'warn' : 'good');
        $colour = fn (?string $grade) => \App\Guard\SecurityScore::color($grade ?? 'F');
    @endphp
    <div wire:poll.30s style="display:grid; gap:1rem;">
        <div class="mg-card mg-head {{ $servers->isEmpty() ? '' : $tone }}" style="grid-template-columns: minmax(0, 1fr);">
            <section>
            <span class="mg-pill"><span class="mg-dot {{ $servers->isEmpty() ? 'off' : $tone }} {{ $tone === 'bad' ? 'live' : '' }}"></span>
                {{ $servers->count() }} {{ \Illuminate\Support\Str::plural('server', $servers->count()) }}
                @if ($offline) · {{ $offline }} not reporting @endif
                @if ($critical) · {{ $critical }} critical @endif
                @if ($warnings) · {{ $warnings }} to check @endif
            </span>
            <h2 style="margin:12px 0 4px; font-size:20px; font-weight:700;">
                @if ($servers->isEmpty()) No servers yet
                @elseif ($tone === 'bad') Some servers need attention now
                @elseif ($tone === 'warn') All reporting, a few things to look at
                @else Every server is reporting and calm
                @endif
            </h2>
            <div class="mg-meta"><span>Each server reports every 5 minutes; one silent for {{ \App\Models\HubServer::OFFLINE_AFTER_MINUTES }} minutes raises a critical alert here, and so does any new critical alert on a server.</span></div>
            </section>
        </div>

        @if ($servers->isEmpty())
            <div class="mg-card" style="padding:22px;">
                <p style="margin:0 0 8px;"><strong>Add a server</strong> (button at the top) to get its key. Then on that server open <strong>Settings → Central dashboard</strong>, enter this dashboard's address and the key, and save. It appears here within 5 minutes.</p>
                <p class="mg-meta" style="margin:0;">Servers send only their grade, counts and the titles of open alerts, never email contents or passwords. This dashboard gets no access to them.</p>
            </div>
        @endif

        <div style="display:grid; gap:1rem; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));">
            @foreach ($servers as $server)
                @php
                    $r = (array) $server->report;
                    $down = $server->isOffline();
                    $state = match (true) {
                        $server->reported_at === null => 'off',
                        $down || ($r['alerts']['critical'] ?? 0) > 0 => 'bad',
                        ($r['alerts']['warnings'] ?? 0) > 0 || ! empty($r['health_failing']) => 'warn',
                        default => 'good',
                    };
                @endphp
                <div class="mg-card" style="padding:18px 18px 14px; display:flex; flex-direction:column; gap:12px;" wire:key="server-{{ $server->id }}">
                    <div style="display:flex; gap:14px; align-items:flex-start;">
                        <div style="flex:none; width:52px; height:52px; border-radius:14px; display:grid; place-items:center; font-size:26px; font-weight:800; color:#04101f; background: {{ $server->reported_at ? $colour($r['grade'] ?? null) : '#475569' }};">
                            {{ $server->reported_at ? ($r['grade'] ?? '?') : '–' }}
                        </div>
                        <div style="min-width:0; flex:1;">
                            <div style="font-weight:700; font-size:15.5px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">{{ $server->name }}</div>
                            <div style="margin-top:2px; font-size:13px; color:var(--mg-muted); overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">{{ $r['company'] ?? 'Waiting for its first report' }}@if (! empty($r['domain'])) · {{ $r['domain'] }}@endif</div>
                            <div style="margin-top:6px; font-size:12.5px; display:flex; align-items:center; gap:6px; color: {{ $down ? 'var(--mg-bad)' : 'var(--mg-muted)' }};">
                                <span class="mg-dot {{ $state }} {{ $state === 'bad' ? 'live' : '' }}"></span>
                                @if ($server->reported_at === null) Never reported
                                @elseif ($down) Silent since {{ $server->reported_at->diffForHumans() }}
                                @else Reported {{ $server->reported_at->diffForHumans() }}
                                @endif
                            </div>
                        </div>
                    </div>

                    @if ($server->reported_at)
                        <div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:6px; text-align:center;">
                            @foreach ([
                                ['Critical', $r['alerts']['critical'] ?? 0, 'var(--mg-bad)'],
                                ['To check', $r['alerts']['warnings'] ?? 0, 'var(--mg-warn)'],
                                ['Locked', $r['locked'] ?? 0, 'var(--mg-warn)'],
                                ['Blocked IPs', $r['blocked_ips'] ?? 0, null],
                            ] as [$label, $value, $hot])
                                <div style="padding:8px 4px; border-radius:10px; background:rgba(2,6,16,.35); border:1px solid var(--mg-line);">
                                    <div class="mg-num" style="font-size:18px; font-weight:700; color: {{ $value && $hot ? $hot : 'inherit' }}">{{ number_format($value) }}</div>
                                    <div class="mg-eyebrow" style="font-size:10.5px;">{{ $label }}</div>
                                </div>
                            @endforeach
                        </div>

                        @if (! empty($r['alerts']['open']))
                            <ul style="margin:0; padding:0; list-style:none; display:grid; gap:6px;">
                                @foreach ($r['alerts']['open'] as $alert)
                                    <li style="font-size:12.5px; display:flex; gap:8px; align-items:baseline;">
                                        <span class="mg-dot {{ $alert['severity'] === 'critical' ? 'bad' : 'warn' }}" style="flex:none; transform:translateY(-1px);"></span>
                                        <span style="min-width:0;">{{ $alert['title'] }} <span class="mg-meta">· {{ \Illuminate\Support\Carbon::parse($alert['at'])->diffForHumans() }}</span></span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if (! empty($r['health_failing']))
                            <div style="font-size:12.5px; color:var(--mg-warn);">Health failing: {{ implode(', ', $r['health_failing']) }}</div>
                        @endif

                        <div class="mg-meta" style="font-size:12px;">
                            Today: {{ number_format($r['today']['mail_in'] ?? 0) }} emails in · {{ number_format($r['today']['failed_logins'] ?? 0) }} wrong passwords · {{ number_format($r['today']['phishing'] ?? 0) }} phishing · {{ number_format($r['mailboxes'] ?? 0) }} accounts · {{ $r['watcher'] ?? '' }} · v{{ $r['version'] ?? '?' }}
                        </div>
                    @endif

                    <div style="display:flex; gap:14px; align-items:center; margin-top:auto; padding-top:4px; font-size:13px; flex-wrap:wrap;">
                        @if (! empty($r['url']))
                            <a href="{{ $r['url'] }}" target="_blank" rel="noopener noreferrer" class="mg-link" style="font-weight:600;">Open its MailBosun ↗</a>
                        @endif
                        @if ($isAdmin)
                            <button type="button" wire:click="newKey({{ $server->id }})" wire:confirm="Make a new key for {{ $server->name }}? The old key stops working straight away, so the server stops reporting until the new key is entered there." class="mg-link" style="margin-left:auto; color:var(--mg-muted);">New key</button>
                            <button type="button" wire:click="remove({{ $server->id }})" wire:confirm="Remove {{ $server->name }} from this dashboard? Its key stops working." style="color:var(--mg-bad);">Remove</button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
