<div style="font-family: Arial, sans-serif; font-size: 15px; color: #1a1a2e; max-width: 560px;">
    <p>Hello {{ $user->name }},</p>
    <p>A login has been made for you on <strong>{{ $company }} MailBosun</strong>, the email security screen.</p>
    <p><a href="{{ $link }}" style="background:#1d4ed8; color:#fff; padding:10px 16px; text-decoration:none; border-radius:6px;">Choose your password</a></p>
    <p>The link works once and expires in 24 hours. After setting the password you will log in and scan a QR code with an authenticator app (Google Authenticator or Microsoft Authenticator); from then on each login asks for the 6-digit code from that app.</p>
    <p style="color:#666; font-size: 12px;">If you did not expect this, ignore it.</p>
</div>
