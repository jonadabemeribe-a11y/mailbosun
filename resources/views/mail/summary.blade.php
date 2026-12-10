{{--
    The daily (weekly, monthly) security email. Straight to the point: the verdict in one line, what needs someone,
    four headline numbers against the period before, then the detail, each part with a link to the screen.
    Built from tables with inline styles, so Gmail, Outlook and phone mail apps all show it the same way.
    Lite leaves out what it cannot see (logins, blocks, mail in and out).
--}}
@use('App\Filament\Resources\AlertResource')
@use('App\Filament\Resources\IncomingMessageResource')
@use('App\Filament\Resources\LoginEventResource')
@use('App\Filament\Resources\MailboxResource')
@use('App\Filament\Resources\PhishingMessageResource')
@use('App\Filament\Resources\SentMessageResource')
@use('App\Guard\Countries')
@use('App\Guard\Edition')
@php
    $lite = Edition::lite();
    $period = $data['period'] ?? 'day';
    $p = $previous ?? null;
    $get = fn ($source, string $path) => (int) data_get($source, $path, 0);
    $n = fn (string $path) => number_format($get($data, $path));
    $during = ['day' => 'yesterday', 'week' => 'this week', 'month' => 'this month'][$period];
    $before = ['day' => 'the day before', 'week' => 'the week before', 'month' => 'the month before'][$period];
    $link = fn (string $resource) => rtrim((string) ($url ?? ''), '/') !== '' ? $resource::getUrl('index') : null;

    // ▲ / ▼ against the period before. For attacks and junk, more is bad (red); for ordinary mail it is neutral.
    $trend = function (string $path, bool $moreIsBad = true) use ($data, $p, $get, $before) {
        if (! $p) { return ''; }
        $now = $get($data, $path); $was = $get($p, $path);
        if ($now === $was) { return '<span style="color:#98a2b3;">no change</span>'; }
        $up = $now > $was;
        $color = $moreIsBad ? ($up ? '#d92d20' : '#039855') : '#667085';

        return '<span style="color:'.$color.'; white-space:nowrap;" title="against '.$before.'">'.($up ? '▲' : '▼').' '.number_format(abs($now - $was)).' (was '.number_format($was).')</span>';
    };

    // A short ranked list with a bar for each line (bars are table cells, which every mail app draws).
    $bars = function (array $items, string $color, string $unit = '') {
        if ($items === []) { return '<p style="margin:0; font-size:13px; color:#98a2b3;">None.</p>'; }
        $max = max(1, max($items));
        $rows = '';
        foreach ($items as $name => $value) {
            $width = max(2, (int) round($value / $max * 100));
            $rows .= '<tr><td style="padding:4px 10px 4px 0; font-size:13px; color:#344054; width:44%; word-break:break-all;">'.e($name).'</td>'
                .'<td style="padding:4px 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
                .'<td width="'.$width.'%" style="background:'.$color.'; height:8px; border-radius:4px; font-size:0; line-height:0;">&nbsp;</td>'
                .($width < 100 ? '<td style="font-size:0; line-height:0;">&nbsp;</td>' : '')
                .'</tr></table></td>'
                .'<td style="padding:4px 0 4px 10px; font-size:13px; font-weight:700; color:#101828; text-align:right; white-space:nowrap; width:1%;">'.number_format($value).$unit.'</td></tr>';
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">'.$rows.'</table>';
    };

    $pending = $data['pending'] ?? [];
    $open = (int) data_get($data, 'alerts.open_now', 0);
    $critical = collect($data['pending'] ?? [])->where('severity', 'critical')->count();
    [$verdictBg, $verdictInk, $verdictDot, $verdictTitle] = match (true) {
        $critical > 0 => ['#fef3f2', '#b42318', '#d92d20', $critical.' critical '.($critical === 1 ? 'alert needs' : 'alerts need').' you now'],
        $open > 0 => ['#fffaeb', '#b54708', '#f79009', $open.' '.($open === 1 ? 'thing' : 'things').' to check'],
        default => ['#ecfdf3', '#067647', '#12b76a', 'All clear: nothing needs you'],
    };
    $sentence = $lite
        ? $n('phishing.caught').' phishing '.($get($data, 'phishing.caught') === 1 ? 'email' : 'emails').' caught '.$during.', '.$n('alerts.critical').' critical and '.$n('alerts.warning').' warning alerts.'
        : $n('attacks.wrong_passwords').' wrong-password attempts from '.$n('attacks.attacking_addresses').' addresses '.$during
            .', '.number_format($get($data, 'blocks.automatic') + $get($data, 'blocks.by_hand')).' blocked; '
            .$n('phishing.caught').' phishing caught; '.$n('mail_in.delivered').' emails delivered to staff.';

    $homes = collect((array) app(\App\Guard\Settings::class)->get('home_countries'))->map(fn ($c) => Countries::name(strtoupper($c)))->all();
    $homeName = $homes === [] ? 'home' : implode(' or ', $homes);

    $tiles = $lite ? [
        ['Phishing caught', 'phishing.caught', true, $n('phishing.still_in_inboxes').' still in inboxes', $get($data, 'phishing.still_in_inboxes') > 0],
        ['Critical alerts', 'alerts.critical', true, $n('alerts.warning').' warnings', false],
        ['Passwords changed', 'accounts.passwords_changed', false, $n('accounts.locked_now').' accounts locked now', false],
        ['Senders blocked', 'protection.senders_blocked', false, $n('protection.senders_trusted').' trusted', false],
    ] : [
        ['Wrong passwords', 'attacks.wrong_passwords', true, 'on '.$n('attacks.accounts_targeted').' accounts', false],
        ['Addresses blocked', 'blocks.automatic', true, $n('blocks.blocked_now').' blocked right now', false],
        ['Phishing caught', 'phishing.caught', true, $n('phishing.still_in_inboxes').' still in inboxes', $get($data, 'phishing.still_in_inboxes') > 0],
        ['Emails in', 'mail_in.total', false, $n('mail_in.delivered').' delivered', false],
    ];

    $card = 'background:#ffffff; border:1px solid #eaecf0; border-radius:14px;';
    $h2 = 'margin:0; font-size:15px; font-weight:700; color:#101828;';
    $more = 'font-size:12.5px; font-weight:600; color:#0b6bcb; text-decoration:none; white-space:nowrap;';
    $sub = 'margin:14px 0 6px; font-size:11.5px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#667085;';
    $fact = fn (string $label, string $value, bool $bad = false) => '<tr><td style="padding:7px 0; border-top:1px solid #f2f4f7; font-size:13.5px; color:#475467;">'.$label.'</td><td style="padding:7px 0; border-top:1px solid #f2f4f7; font-size:13.5px; font-weight:700; text-align:right; color:'.($bad ? '#b42318' : '#101828').';">'.$value.'</td></tr>';
    $sectionHead = fn (string $title, ?string $href) => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td><h2 style="'.$h2.'">'.$title.'</h2></td>'.($href ? '<td style="text-align:right;"><a href="'.e($href).'" style="'.$more.'">Open →</a></td>' : '').'</tr></table>';
@endphp
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light">
<style>@media (max-width: 520px) { .mg-tile { width: 50% !important; } }</style><title>{{ $data['label'] ?? '' }}</title></head>
<body style="margin:0; padding:0; background:#f2f4f7;">
<div style="display:none; max-height:0; overflow:hidden; opacity:0;">{{ $verdictTitle }}. {{ $sentence }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f4f7; font-family:-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;">

    {{-- Header --}}
    <tr><td style="background:#0b1220; border-radius:14px 14px 0 0; padding:18px 22px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            <td style="font-size:13px; color:#94a3b8;"><b style="color:#ffffff; font-size:15px;">MailBosun</b>&nbsp; {{ $company }}</td>
            <td style="text-align:right; font-size:12px; color:#7dd3fc; text-transform:uppercase; letter-spacing:.08em;">{{ ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'][$period] }} summary</td>
        </tr></table>
        <div style="margin-top:10px; font-size:22px; font-weight:800; color:#ffffff;">{{ $data['label'] ?? '' }}</div>
    </td></tr>

    {{-- The verdict --}}
    <tr><td style="background:{{ $verdictBg }}; padding:18px 22px; border-left:1px solid #eaecf0; border-right:1px solid #eaecf0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            <td style="vertical-align:top;">
                <div style="font-size:18px; font-weight:800; color:{{ $verdictInk }};"><span style="display:inline-block; width:10px; height:10px; border-radius:10px; background:{{ $verdictDot }}; margin-right:8px;"></span>{{ $verdictTitle }}</div>
                <div style="margin-top:6px; font-size:14px; line-height:1.55; color:#344054;">{{ $sentence }}</div>
            </td>
            @if (! empty($score))
                <td style="vertical-align:top; text-align:right; padding-left:14px; white-space:nowrap;">
                    <div style="font-size:11px; color:#667085; text-transform:uppercase; letter-spacing:.06em;">Security score</div>
                    <div style="font-size:26px; font-weight:800; color:#101828;">{{ $score['score'] }}<span style="font-size:13px; color:#667085;">/100</span></div>
                    <div style="font-size:12px; font-weight:700; color:#344054;">Grade {{ $score['grade'] }}</div>
                </td>
            @endif
        </tr></table>
    </td></tr>

    <tr><td style="background:#ffffff; border:1px solid #eaecf0; border-top:0; border-radius:0 0 14px 14px; padding:6px 22px 20px;">

        {{-- What needs someone --}}
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:14px;"><tr>
            <td><h2 style="{{ $h2 }}">Needs you</h2></td>
            @if ($link(AlertResource::class)) <td style="text-align:right;"><a href="{{ AlertResource::getUrl('index') }}" style="{{ $more }}">All alerts →</a></td> @endif
        </tr></table>
        @forelse ($pending as $item)
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:8px; border:1px solid {{ $item['severity'] === 'critical' ? '#fecdca' : '#fedf89' }}; background:{{ $item['severity'] === 'critical' ? '#fffbfa' : '#fffcf5' }}; border-radius:10px;"><tr>
                <td style="padding:10px 12px; vertical-align:top; width:1%;"><span style="display:inline-block; font-size:10.5px; font-weight:800; letter-spacing:.04em; padding:3px 8px; border-radius:99px; color:#ffffff; background:{{ $item['severity'] === 'critical' ? '#d92d20' : '#dc6803' }};">{{ strtoupper($item['severity']) }}</span></td>
                <td style="padding:10px 4px; vertical-align:top;">
                    <div style="font-size:14px; color:#101828; line-height:1.4;">{{ $item['title'] }}</div>
                    <div style="margin-top:3px; font-size:12.5px; color:#667085;">{{ $item['when'] }}@if ($item['done']) · {{ $item['done'] }}@endif</div>
                </td>
                <td style="padding:10px 12px; vertical-align:top; text-align:right; width:1%;"><a href="{{ $item['url'] }}" style="display:inline-block; padding:6px 12px; border-radius:8px; background:#101828; color:#ffffff; font-size:12.5px; font-weight:700; text-decoration:none; white-space:nowrap;">Open</a></td>
            </tr></table>
        @empty
            <p style="margin:8px 0 0; font-size:14px; color:#067647;">Nothing is waiting: every alert has been dealt with.</p>
        @endforelse

        {{-- Headline numbers --}}
        {{-- Four in a row; two by two on a phone (mail apps that ignore the phone rule stack them, still readable). --}}
        <div style="margin:20px -4px 0; font-size:0;">
            @foreach ($tiles as $i => [$title, $path, $moreIsBad, $note, $noteBad])
                <div class="mg-tile" style="display:inline-block; width:25%; box-sizing:border-box; padding:0 4px 8px; vertical-align:top;">
                    <div style="{{ $card }} padding:12px 12px 11px;">
                        <div style="font-size:11.5px; color:#667085;">{{ $title }}</div>
                        <div style="margin-top:2px; font-size:24px; font-weight:800; color:#101828;">{{ $n($path) }}</div>
                        <div style="margin-top:2px; font-size:11.5px; line-height:1.4;">{!! $trend($path, $moreIsBad) !!}</div>
                        <div style="margin-top:4px; font-size:11.5px; line-height:1.4; color:{{ $noteBad ? '#b42318' : '#667085' }}; {{ $noteBad ? 'font-weight:700;' : '' }}">{{ $note }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        @unless ($lite)
            {{-- Attacks --}}
            <div style="margin-top:22px; padding-top:18px; border-top:1px solid #eaecf0;">
                {!! $sectionHead('Attacks on staff accounts', $link(LoginEventResource::class)) !!}
                @if ($get($data, 'attacks.wrong_passwords') === 0)
                    <p style="margin:6px 0 0; font-size:13.5px; color:#475467;">No wrong-password attempts {{ $during }}.{{ $get($data, 'blocks.blocked_now') ? ' '.$n('blocks.blocked_now').' addresses stay blocked from before.' : '' }}</p>
                @else
                <p style="margin:6px 0 0; font-size:13.5px; color:#475467; line-height:1.5;">
                    {{ $n('attacks.wrong_passwords') }} wrong passwords from {{ $n('attacks.attacking_addresses') }} addresses on {{ $n('attacks.accounts_targeted') }} accounts.
                    {{ $n('blocks.automatic') }} addresses were blocked automatically{{ $get($data, 'blocks.by_hand') ? ' and '.$n('blocks.by_hand').' by hand' : '' }}{{ $get($data, 'blocks.permanent') ? ', '.$n('blocks.permanent').' of them for good (third offence)' : '' }}.
                </p>
                <div style="{{ $sub }}">Most targeted accounts</div>
                {!! $bars((array) data_get($data, 'attacks.top_targets', []), '#f97066', ' tries') !!}
                <div style="{{ $sub }}">Where the attacks came from</div>
                {!! $bars((array) data_get($data, 'attacks.top_countries', []), '#fdb022') !!}
                @endif
            </div>

            {{-- Mail in --}}
            @php
                $in = max(1, $get($data, 'mail_in.total'));
                $parts = [['Delivered', 'mail_in.delivered', '#12b76a'], ['To Spam', 'mail_in.spam', '#f79009'], ['Refused', 'mail_in.refused', '#f04438'], ['Delayed', 'mail_in.delayed', '#98a2b3']];
            @endphp
            <div style="margin-top:22px; padding-top:18px; border-top:1px solid #eaecf0;">
                {!! $sectionHead('Mail coming in', $link(IncomingMessageResource::class)) !!}
                @if ($get($data, 'mail_in.total') === 0)
                    <p style="margin:6px 0 0; font-size:13.5px; color:#475467;">No mail arrived {{ $during }}.</p>
                @else
                <p style="margin:6px 0 10px; font-size:13.5px; color:#475467;">{{ $n('mail_in.total') }} emails arrived {{ $during }} {!! $p ? '('.$trend('mail_in.total', false).')' : '' !!}.</p>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-radius:6px; overflow:hidden;"><tr>
                    @foreach ($parts as [$label, $path, $color])
                        @if ($get($data, $path) > 0)
                            <td width="{{ max(1, round($get($data, $path) / $in * 100)) }}%" style="background:{{ $color }}; height:12px; font-size:0; line-height:0;">&nbsp;</td>
                        @endif
                    @endforeach
                    @if ($get($data, 'mail_in.total') === 0) <td style="background:#eaecf0; height:12px; font-size:0; line-height:0;">&nbsp;</td> @endif
                </tr></table>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:8px;"><tr>
                    @foreach ($parts as [$label, $path, $color])
                        <td style="font-size:12.5px; color:#475467; padding-right:8px;"><span style="display:inline-block; width:8px; height:8px; border-radius:2px; background:{{ $color }}; margin-right:5px;"></span>{{ $label }} <b style="color:#101828;">{{ $n($path) }}</b></td>
                    @endforeach
                </tr></table>
                @if ($get($data, 'mail_in.delayed') > 0)
                    <p style="margin:6px 0 0; font-size:12.5px; color:#667085;">Of the delayed senders, {{ $n('mail_in.delayed_came_back') }} came back and were let in (real mail servers retry; junk senders rarely do).</p>
                @endif
                @if (data_get($data, 'mail_in.refused_why'))
                    <div style="{{ $sub }}">Why mail was refused</div>
                    {!! $bars((array) data_get($data, 'mail_in.refused_why', []), '#f04438') !!}
                @endif
                @if (data_get($data, 'mail_in.top_junk_domains'))
                    <div style="{{ $sub }}">Most junk from</div>
                    {!! $bars((array) data_get($data, 'mail_in.top_junk_domains', []), '#f79009') !!}
                @endif
                @endif
            </div>
        @endunless

        {{-- Phishing --}}
        <div style="margin-top:22px; padding-top:18px; border-top:1px solid #eaecf0;">
            {!! $sectionHead('Phishing', $link(PhishingMessageResource::class)) !!}
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:6px;">
                {!! $fact('Phishing emails caught', $n('phishing.caught')) !!}
                {!! $fact('Moved to Spam', $n('phishing.moved_to_spam')) !!}
                {!! $fact('Deleted by staff', $n('phishing.deleted_by_staff')) !!}
                {!! $fact('Still in inboxes now', $n('phishing.still_in_inboxes'), $get($data, 'phishing.still_in_inboxes') > 0) !!}
            </table>
        </div>

        @unless ($lite)
            {{-- Mail out --}}
            <div style="margin-top:22px; padding-top:18px; border-top:1px solid #eaecf0;">
                {!! $sectionHead('Mail going out', $link(SentMessageResource::class)) !!}
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:6px;">
                    {!! $fact('Emails sent by staff', $n('mail_out.sent')) !!}
                    {!! $fact('Outside recipients', $n('mail_out.outside_recipients')) !!}
                    @if (data_get($data, 'mail_out.bounced') !== null)
                        {!! $fact('Delivered to outside servers', $n('mail_out.delivered')) !!}
                        {!! $fact('Bounced', $n('mail_out.bounced'), $get($data, 'mail_out.bounced') > 0) !!}
                    @endif
                    {!! $fact('Mass-sending alarms', $n('mail_out.mass_sending_alerts'), $get($data, 'mail_out.mass_sending_alerts') > 0) !!}
                </table>
                @if (data_get($data, 'mail_out.top_senders'))
                    <div style="{{ $sub }}">Who sent the most</div>
                    {!! $bars((array) data_get($data, 'mail_out.top_senders', []), '#2e90fa') !!}
                @endif
            </div>
        @endunless

        {{-- Accounts --}}
        <div style="margin-top:22px; padding-top:18px; border-top:1px solid #eaecf0;">
            {!! $sectionHead('Staff accounts', $link(MailboxResource::class)) !!}
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:6px;">
                @unless ($lite)
                    {!! $fact('Accounts that logged in', $n('accounts.logged_in')) !!}
                    {!! $fact('Logged in from outside '.e($homeName), $n('accounts.from_abroad'), $get($data, 'accounts.from_abroad') > 0) !!}
                    {!! $fact('First login from a new country', $n('accounts.new_countries'), $get($data, 'accounts.new_countries') > 0) !!}
                @endunless
                {!! $fact('Accounts locked', $n('accounts.locked_by_guard')) !!}
                {!! $fact('Passwords changed', $n('accounts.passwords_changed')) !!}
                {!! $fact('Locked right now', $n('accounts.locked_now')) !!}
            </table>
            @if ($get($data, 'accounts.unused') > 0)
                <p style="margin:10px 0 0; padding:10px 12px; border-radius:10px; background:#fffaeb; font-size:13px; color:#93370d;">
                    {{ $n('accounts.unused') }} {{ $get($data, 'accounts.unused') === 1 ? 'account looks' : 'accounts look' }} unused (mail left unopened for months): an easy way in for attackers.
                    @if (! empty($data['accounts']['unused_url'])) <a href="{{ $data['accounts']['unused_url'] }}" style="color:#93370d; font-weight:700;">See them</a> and suspend the ones no longer needed. @endif
                </p>
            @endif
        </div>

        {{-- Protection and health --}}
        <div style="margin-top:22px; padding-top:18px; border-top:1px solid #eaecf0;">
            <h2 style="{{ $h2 }}">Protection and server health</h2>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:6px;">
                {!! $fact('Senders blocked / trusted', $n('protection.senders_blocked').' / '.$n('protection.senders_trusted')) !!}
                {!! $fact('New forwarders', $n('protection.forwarders_added'), $get($data, 'protection.forwarders_added') > 0) !!}
                @unless ($lite) {!! $fact('Countries refused', $n('protection.countries_refused')) !!} @endunless
                @php
                    $failing = (array) data_get($data, 'health.failing', []);
                    $warnings = (array) data_get($data, 'health.warnings', []);
                    $health = $failing ? count($failing).' failing: '.e(implode(', ', $failing)) : ($get($data, 'health.checks') ? 'All '.$n('health.checks').' checks pass'.($warnings ? ' ('.count($warnings).' to watch)' : '') : 'Not checked yet');
                @endphp
                {!! $fact('Server health', $health, $failing !== []) !!}
                {!! $fact('Alerts raised', $n('alerts.critical').' critical · '.$n('alerts.warning').' warning · '.$n('alerts.info').' info', $get($data, 'alerts.critical') > 0) !!}
            </table>
        </div>

        @if (! empty($url))
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:24px;"><tr><td style="background:#0b6bcb; border-radius:10px;">
                <a href="{{ $url }}" style="display:inline-block; padding:12px 20px; color:#ffffff; font-size:14px; font-weight:700; text-decoration:none;">Open MailBosun</a>
            </td></tr></table>
        @endif
    </td></tr>

    <tr><td style="padding:14px 8px 0; font-size:12px; line-height:1.5; color:#98a2b3; text-align:center;">
        Sent by {{ $company }} MailBosun to the alert addresses in Settings. Change who gets it, or the hour it is sent, under Settings.
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
