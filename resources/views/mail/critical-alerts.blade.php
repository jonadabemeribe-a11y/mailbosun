<div style="font-family: Arial, sans-serif; font-size: 14px; color: #1a1a2e; max-width: 640px;">
    <h2 style="color:#b42318; margin: 0 0 12px;">{{ $alerts->count() === 1 ? 'Critical alert' : $alerts->count().' critical alerts' }}</h2>
    @foreach ($alerts as $alert)
        <div style="border-left: 4px solid #b42318; padding: 8px 12px; margin-bottom: 12px; background: #fef3f2;">
            <strong>{{ $alert->title }}</strong><br>
            <span style="color:#555;">{{ $alert->created_at->timezone(config('guard.timezone'))->format('j M Y, g:i a') }} ({{ \App\Guard\Company::zoneLabel() }} time)
                @if ($alert->ip) &middot; from {{ $alert->ip }} @endif
                @if ($alert->country) ({{ $alert->country }}) @endif
            </span><br>
            @if ($alert->action_taken)
                <span><strong>Done:</strong> {{ $alert->action_taken }}</span>
            @endif
        </div>
    @endforeach
    <p><a href="{{ $url }}" style="background:#1d4ed8; color:#fff; padding:10px 16px; text-decoration:none; border-radius:6px;">Open MailBosun</a></p>
    <p style="color:#666; font-size: 12px;">{{ $company }} MailBosun. A locked account still receives its mail. To unlock it, set a new password in cPanel → Email Accounts; MailBosun unlocks it within a few minutes.</p>
</div>
