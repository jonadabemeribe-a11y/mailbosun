{{-- The security summary of a day, a week or a month. Used in the emails, the Reports page and the PDF; inline styles so email apps show it the same. --}}
@php
    $period = $data['period'] ?? 'day';
    $before = ['day' => 'day before', 'week' => 'week before', 'month' => 'month before'][$period];
    $during = ['day' => 'yesterday', 'week' => 'this week', 'month' => 'this month'][$period];
    $p = $previous ?? null;
    $get = fn ($data, string $path) => data_get($data, $path, 0);
    // ▲/▼ against the day before. For attacks and junk "more" is bad (red); for delivered mail it is neutral.
    $trend = function (string $path, bool $moreIsBad = true) use ($data, $p, $get) {
        if (! $p) { return ''; }
        $now = (int) $get($data, $path); $before = (int) $get($p, $path);
        if ($now === $before) { return '<span style="color:#9aa3ad; font-size:11px;"> = same as '.$before.'</span>'; }
        $up = $now > $before;
        $color = $moreIsBad ? ($up ? '#d92d20' : '#039855') : '#667085';
        return '<span style="color:'.$color.'; font-size:11px; white-space:nowrap;"> '.($up ? '▲' : '▼').' '.abs($now - $before).' vs '.$before.'</span>';
    };
    $card = 'background:#ffffff; border:1px solid #e4e7ec; border-radius:12px; padding:16px 18px; margin:0 0 14px;';
    $h = 'margin:0 0 10px; font-size:13px; letter-spacing:.08em; text-transform:uppercase; color:#344054;';
    $num = 'font-size:22px; font-weight:800; color:#101828;';
    $label = 'font-size:12px; color:#667085;';
    $cell = 'display:inline-block; vertical-align:top; width:132px; margin:0 12px 12px 0; font-size:13px;';
    $list = function (array $items, string $unit = '') { if (! $items) { return '<span style="color:#98a2b3;">none</span>'; } return collect($items)->map(fn ($n, $k) => e($k).' <b>'.$n.'</b>'.$unit)->implode(' &middot; '); };
    $verdict = $data['alerts']['critical'] > 0 ? ['#fef3f2', '#b42318', '🔴 '.$data['alerts']['critical'].' critical alert(s) '.$during]
        : ($data['alerts']['warning'] > 0 ? ['#fffaeb', '#b54708', '🟠 '.$data['alerts']['warning'].' warning(s) to look at']
        : ['#ecfdf3', '#027a48', '🟢 '.['day' => 'A quiet day', 'week' => 'A quiet week', 'month' => 'A quiet month'][$period].': nothing serious happened']);
@endphp
<div style="font-family: Arial, Helvetica, sans-serif; color:#101828; max-width:720px; background:#f2f4f7; padding:18px; border-radius:14px;">
    <div style="margin-bottom:14px;">
        <div style="font-size:12px; letter-spacing:.12em; color:#667085; text-transform:uppercase;">{{ $company }} MailBosun · {{ ['day' => 'daily', 'week' => 'weekly', 'month' => 'monthly'][$period] }} security summary</div>
        <div style="font-size:22px; font-weight:800; margin-top:2px;">{{ $data['label'] ?? \Illuminate\Support\Carbon::parse($data['day'])->format('l j F Y') }}</div>
    </div>

    <div style="{{ $card }} background:{{ $verdict[0] }}; border-color:transparent; color:{{ $verdict[1] }}; font-weight:700; font-size:15px;">{{ $verdict[2] }}
        @if ($data['alerts']['open_now']) <a href="#still-open" style="font-weight:400; color:inherit;"> · {{ $data['alerts']['open_now'] }} still open (see below)</a> @endif
    </div>

    @php($pending = $data['pending'] ?? [])
    <div id="still-open" style="{{ $card }} border-color:{{ $pending ? '#fda29b' : '#abefc6' }};">
        <h3 style="{{ $h }}">Still open: needs your attention</h3>
        @forelse ($pending as $item)
            <div style="display:flex; gap:10px; align-items:flex-start; padding:9px 0; border-top:1px solid #f2f4f7; font-size:13px;">
                <span style="flex-shrink:0; margin-top:2px; font-size:10px; font-weight:700; padding:2px 7px; border-radius:99px; color:#fff; background:{{ $item['severity'] === 'critical' ? '#d92d20' : '#dc6803' }};">{{ strtoupper($item['severity']) }}</span>
                <div style="flex:1;">
                    <div style="color:#101828;">{{ $item['title'] }}</div>
                    <div style="color:#667085; font-size:12px; margin-top:2px;">{{ $item['when'] }}@if ($item['done']) · {{ $item['done'] }}@endif</div>
                </div>
                <a href="{{ $item['url'] }}" style="flex-shrink:0; font-size:12px; font-weight:700; color:#1d4ed8; text-decoration:none; white-space:nowrap;">Open →</a>
            </div>
        @empty
            <p style="margin:0; font-size:13px; color:#027a48;">Nothing is waiting: every alert has been dealt with.</p>
        @endforelse
        @if ($pending)
            <p style="margin:8px 0 0; font-size:12px; color:#667085;">Deal with each one on the Alerts page: lock the account, block the address, or mark it done if it was nothing.</p>
        @endif
    </div>

    <div style="{{ $card }}">
        <h3 style="{{ $h }}">Attacks on staff accounts</h3>
        <div style="font-size:0;">
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['attacks']['wrong_passwords'] }}</div><div style="{{ $label }}">wrong-password attempts {!! $trend('attacks.wrong_passwords') !!}</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['attacks']['attacking_addresses'] }}</div><div style="{{ $label }}">addresses trying {!! $trend('attacks.attacking_addresses') !!}</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['attacks']['accounts_targeted'] }}</div><div style="{{ $label }}">accounts targeted</div></div>
        </div>
        <p style="margin:8px 0 0; font-size:13px;"><b>Most targeted:</b> {!! $list($data['attacks']['top_targets'], ' tries') !!}</p>
        <p style="margin:4px 0 0; font-size:13px;"><b>Attacks came from:</b> {!! $list($data['attacks']['top_countries']) !!}</p>
    </div>

    <div style="{{ $card }}">
        <h3 style="{{ $h }}">Blocks</h3>
        <div style="font-size:0;">
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['blocks']['automatic'] }}</div><div style="{{ $label }}">addresses blocked automatically {!! $trend('blocks.automatic') !!}</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['blocks']['by_hand'] }}</div><div style="{{ $label }}">blocked by hand</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['blocks']['permanent'] }}</div><div style="{{ $label }}">made permanent (third offence)</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['blocks']['blocked_now'] }}</div><div style="{{ $label }}">blocked right now</div></div>
        </div>
    </div>

    <div style="{{ $card }}">
        <h3 style="{{ $h }}">Mail coming in</h3>
        <div style="font-size:0;">
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['mail_in']['total'] }}</div><div style="{{ $label }}">emails tried {!! $trend('mail_in.total', false) !!}</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }} color:#039855;">{{ $data['mail_in']['delivered'] }}</div><div style="{{ $label }}">delivered</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }} color:#b54708;">{{ $data['mail_in']['spam'] }}</div><div style="{{ $label }}">to Spam {!! $trend('mail_in.spam') !!}</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }} color:#b42318;">{{ $data['mail_in']['refused'] }}</div><div style="{{ $label }}">refused at the door {!! $trend('mail_in.refused') !!}</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }} color:#667085;">{{ $data['mail_in']['delayed'] }}</div><div style="{{ $label }}">delayed (greylisting), {{ $data['mail_in']['delayed_came_back'] }} came back</div></div>
        </div>
        <p style="margin:8px 0 0; font-size:13px;"><b>Why refused:</b> {!! $list($data['mail_in']['refused_why']) !!}</p>
        <p style="margin:4px 0 0; font-size:13px;"><b>Most junk from:</b> {!! $list($data['mail_in']['top_junk_domains']) !!}</p>
        <p style="margin:4px 0 0; font-size:13px;"><b>Mail came from:</b> {!! $list($data['mail_in']['top_countries']) !!}</p>
    </div>

    <div style="{{ $card }}">
        <h3 style="{{ $h }}">Phishing</h3>
        <div style="font-size:0;">
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['phishing']['caught'] }}</div><div style="{{ $label }}">phishing emails caught {!! $trend('phishing.caught') !!}</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['phishing']['moved_to_spam'] }}</div><div style="{{ $label }}">moved to Spam</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['phishing']['deleted_by_staff'] }}</div><div style="{{ $label }}">deleted by staff</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }} {{ $data['phishing']['still_in_inboxes'] ? 'color:#b42318;' : '' }}">{{ $data['phishing']['still_in_inboxes'] }}</div><div style="{{ $label }}">still in inboxes now</div></div>
        </div>
    </div>

    <div style="{{ $card }}">
        <h3 style="{{ $h }}">Mail going out</h3>
        <div style="font-size:0;">
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['mail_out']['sent'] }}</div><div style="{{ $label }}">emails sent by staff {!! $trend('mail_out.sent', false) !!}</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['mail_out']['outside_recipients'] }}</div><div style="{{ $label }}">outside recipients</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }} {{ $data['mail_out']['mass_sending_alerts'] ? 'color:#b42318;' : '' }}">{{ $data['mail_out']['mass_sending_alerts'] }}</div><div style="{{ $label }}">mass-sending alarms</div></div>
            @isset($data['mail_out']['bounced'])
                <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['mail_out']['delivered'] }}</div><div style="{{ $label }}">delivered to outside servers</div></div>
                <div style="{{ $cell }}"><div style="{{ $num }} {{ $data['mail_out']['bounced'] ? 'color:#b42318;' : '' }}">{{ $data['mail_out']['bounced'] }}</div><div style="{{ $label }}">bounced {!! $trend('mail_out.bounced') !!}</div></div>
            @endisset
        </div>
        <p style="margin:8px 0 0; font-size:13px;"><b>Most sent by:</b> {!! $list($data['mail_out']['top_senders']) !!}</p>
    </div>

    <div style="{{ $card }}">
        <h3 style="{{ $h }}">Accounts</h3>
        <div style="font-size:0;">
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['accounts']['logged_in'] }}</div><div style="{{ $label }}">accounts logged in</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }} {{ $data['accounts']['from_abroad'] ? 'color:#b54708;' : '' }}">{{ $data['accounts']['from_abroad'] }}</div><div style="{{ $label }}">from outside Nigeria</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['accounts']['new_countries'] }}</div><div style="{{ $label }}">first logins from a new country</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['accounts']['locked_by_guard'] }}</div><div style="{{ $label }}">accounts locked</div></div>
            <div style="{{ $cell }}"><div style="{{ $num }}">{{ $data['accounts']['passwords_changed'] }}</div><div style="{{ $label }}">passwords changed</div></div>
        </div>
        <p style="margin:8px 0 0; font-size:12px; color:#667085;">{{ $data['accounts']['locked_now'] }} accounts are locked right now (including the old hacked ones).</p>
        @if (($data['accounts']['unused'] ?? 0) > 0)
            <p style="margin:6px 0 0; font-size:12px; color:#b54708;">{{ $data['accounts']['unused'] }} {{ $data['accounts']['unused'] === 1 ? 'account looks' : 'accounts look' }} unused (mail left unopened for months). <a href="{{ $data['accounts']['unused_url'] }}" style="color:#b54708;">See them</a> and suspend the ones no longer needed.</p>
        @endif
    </div>

    <div style="{{ $card }}">
        <h3 style="{{ $h }}">Protection changes and health</h3>
        <p style="margin:0; font-size:13px;">
            Senders blocked <b>{{ $data['protection']['senders_blocked'] }}</b> &middot; senders trusted <b>{{ $data['protection']['senders_trusted'] }}</b>
            &middot; new forwarders <b style="{{ $data['protection']['forwarders_added'] ? 'color:#b42318;' : '' }}">{{ $data['protection']['forwarders_added'] }}</b>
            &middot; countries refused <b>{{ $data['protection']['countries_refused'] }}</b>
        </p>
        <p style="margin:6px 0 0; font-size:13px;">
            Server health:
            @if ($data['health']['failing'])
                <b style="color:#b42318;">{{ count($data['health']['failing']) }} problem(s): {{ implode(', ', $data['health']['failing']) }}</b>
            @elseif ($data['health']['checks'])
                <b style="color:#039855;">all {{ $data['health']['checks'] }} checks pass</b>{{ $data['health']['warnings'] ? ' ('.count($data['health']['warnings']).' to watch: '.implode(', ', $data['health']['warnings']).')' : '' }}
            @else
                not checked yet
            @endif
        </p>
        <p style="margin:6px 0 0; font-size:13px;">Alerts: <b>{{ $data['alerts']['critical'] }}</b> critical &middot; <b>{{ $data['alerts']['warning'] }}</b> warning &middot; <b>{{ $data['alerts']['info'] }}</b> info</p>
    </div>

    @isset($url)
        <p style="margin:6px 0 0;"><a href="{{ $url }}" style="display:inline-block; background:#101828; color:#ffffff; padding:10px 16px; text-decoration:none; border-radius:8px; font-weight:700;">Open MailBosun</a></p>
    @endisset
</div>
