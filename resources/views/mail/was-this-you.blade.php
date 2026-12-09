<div style="font-family: Arial, Helvetica, sans-serif; font-size:14px; color:#101828; max-width:600px;">
    <p>Hello,</p>
    <p>Someone signed in to your email account <strong>{{ $mailbox->email }}</strong>:</p>
    <table style="border-collapse:collapse; margin:10px 0 16px;">
        <tr><td style="padding:4px 14px 4px 0; color:#667085;">From</td><td style="padding:4px 0; font-weight:700;">{{ $place }}</td></tr>
        <tr><td style="padding:4px 14px 4px 0; color:#667085;">When</td><td style="padding:4px 0;">{{ $when }}</td></tr>
        <tr><td style="padding:4px 14px 4px 0; color:#667085;">How</td><td style="padding:4px 0;">{{ $how }}</td></tr>
    </table>
    <p style="font-weight:700; font-size:16px;">Was this you?</p>
    <p>
        <a href="{{ $yes }}" style="display:inline-block; padding:10px 18px; border-radius:8px; background:#101828; color:#ffffff; text-decoration:none; font-weight:700; margin:0 8px 8px 0;">Yes, it was me</a>
        <a href="{{ $no }}" style="display:inline-block; padding:10px 18px; border-radius:8px; background:#d92d20; color:#ffffff; text-decoration:none; font-weight:700; margin:0 0 8px;">No, it wasn't me</a>
    </p>
    <p>If you are travelling or using a VPN, tap <strong>Yes</strong>. If you don't recognise it, tap <strong>No</strong> and the ICT team will secure your account straight away.</p>
    <p style="font-size:12px; color:#667085;">This email never asks for your password, and the buttons do not ask you to sign in. They work for {{ \App\Guard\LoginCheck::LINK_DAYS }} days. Not sure? Call the ICT team instead.</p>
    <p style="font-size:12px; color:#667085;">{{ $company }} ICT · MailBosun</p>
</div>
