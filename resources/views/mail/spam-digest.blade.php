<div style="font-family: Arial, Helvetica, sans-serif; font-size:14px; color:#101828; max-width:640px;">
    <p>Hello,</p>
    <p>These emails to <strong>{{ $mailbox->email }}</strong> were put in your <strong>Spam</strong> folder in the last 24 hours. Most are junk, but if one is genuine (a bank notice, a client, a supplier), tap <strong>Not spam</strong> and it goes back to your Inbox.</p>
    <table style="width:100%; border-collapse:collapse; margin:14px 0;">
        @foreach ($items as $item)
            <tr style="border-top:1px solid #eaecf0;">
                <td style="padding:10px 6px 10px 0; vertical-align:top;">
                    <div style="font-weight:700; color:#101828;">{{ $item['subject'] }}</div>
                    <div style="font-size:12px; color:#667085; margin-top:2px;">{{ $item['from'] }} · {{ $item['received'] }}</div>
                </td>
                <td style="padding:10px 0; vertical-align:top; text-align:right; white-space:nowrap;">
                    <a href="{{ $item['release'] }}" style="display:inline-block; padding:8px 12px; border-radius:8px; background:#101828; color:#ffffff; text-decoration:none; font-size:12px; font-weight:700;">Not spam</a>
                </td>
            </tr>
        @endforeach
    </table>
    <p style="font-size:12px; color:#667085;">If you did not expect an email, leave it: it stays in Spam and is deleted automatically later. Never open attachments or links in spam. The buttons work for 7 days.</p>
    <p style="font-size:12px; color:#667085;">{{ $company }} ICT · MailBosun</p>
</div>
