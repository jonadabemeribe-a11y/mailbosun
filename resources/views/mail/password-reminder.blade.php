@php
    $urgent = $daysLeft <= 2;
    $accent = $urgent ? '#b42318' : '#b54708';
    $accentSoft = $urgent ? '#fef3f2' : '#fffaeb';
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f2f4f7; padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; background:#ffffff; border:1px solid #eaecf0; border-radius:12px; overflow:hidden; font-family:Arial, Helvetica, sans-serif; color:#101828;">
                {{-- Header: company name in text, no images (remote images are blocked and look like tracking) --}}
                <tr>
                    <td style="background:#101828; padding:20px 28px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td style="font-size:18px; font-weight:700; color:#ffffff; letter-spacing:0.2px;">{{ $company }}</td>
                                <td align="right" style="font-size:12px; color:#98a2b3;">ICT &middot; MailBosun</td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- Deadline --}}
                <tr>
                    <td style="padding:28px 28px 8px;">
                        <div style="font-size:13px; color:#475467;">Password change needed for</div>
                        <div style="font-size:17px; font-weight:700; margin-top:4px; word-break:break-all;">{{ $mailbox->email }}</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:12px 28px 4px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:{{ $accentSoft }}; border-left:4px solid {{ $accent }}; border-radius:8px;">
                            <tr>
                                <td style="padding:16px 18px;">
                                    <div style="font-size:12px; font-weight:700; color:{{ $accent }}; text-transform:uppercase; letter-spacing:0.6px;">Change it by</div>
                                    <div style="font-size:22px; font-weight:700; margin-top:4px;">{{ $deadline->format('l j F Y') }}</div>
                                    <div style="font-size:14px; color:#475467; margin-top:4px;">{{ $daysLeft === 1 ? 'That is tomorrow.' : "That is in {$daysLeft} days." }} After that the account is locked and ICT has to unlock it.</div>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 28px 0; font-size:14px; line-height:1.55; color:#344054;">
                        Hello,<br>
                        For security, {{ $company }} email passwords are changed every {{ $days }} days.
                        @if ($mailbox->password_changed_on)
                            Yours was last changed on <strong>{{ $mailbox->password_changed_on->format('j F Y') }}</strong>.
                        @endif
                    </td>
                </tr>

                {{-- Steps --}}
                <tr>
                    <td style="padding:22px 28px 0;">
                        <div style="font-size:15px; font-weight:700; margin-bottom:10px;">How to change it (2 minutes)</div>
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:14px; line-height:1.5; color:#344054;">
                            @foreach ([
                                'Open your browser and <strong>type</strong> <span style="font-family:Consolas, Menlo, monospace; background:#f2f4f7; padding:1px 6px; border-radius:4px; color:#101828;">webmail.'.e($mailbox->domain).'</span> yourself, then log in as usual.',
                                'Click your email address at the top right, then <strong>Password &amp; Security</strong>.',
                                'Type a new password twice and click <strong>Change Password</strong>.',
                                'On your phone and in Outlook, enter the new password when they ask for it.',
                            ] as $number => $step)
                                <tr>
                                    <td width="34" valign="top" style="padding:0 0 10px;">
                                        <div style="width:24px; height:24px; line-height:24px; border-radius:12px; background:#101828; color:#ffffff; font-size:12px; font-weight:700; text-align:center;">{{ $number + 1 }}</div>
                                    </td>
                                    <td valign="top" style="padding:2px 0 10px;">{!! $step !!}</td>
                                </tr>
                            @endforeach
                        </table>
                        <div style="font-size:13px; line-height:1.5; color:#475467; margin-top:2px;">
                            <strong style="color:#101828;">A good password</strong> is at least 12 characters, mixes letters, numbers and symbols, and is not used anywhere else.
                        </div>
                    </td>
                </tr>

                {{-- How to know it is genuine --}}
                <tr>
                    <td style="padding:24px 28px 4px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#ecfdf3; border:1px solid #abefc6; border-radius:8px;">
                            <tr>
                                <td style="padding:16px 18px; font-size:13px; line-height:1.55; color:#344054;">
                                    <div style="font-size:14px; font-weight:700; color:#067647; margin-bottom:6px;">&#10003; How to tell this email is really from {{ $company }} ICT</div>
                                    &#10003; It comes from <strong>{{ $from }}</strong>, nothing else.<br>
                                    &#10003; It is addressed to your own address and names your exact deadline.<br>
                                    @if ($mailbox->password_changed_on)
                                        &#10003; It knows when you last changed your password ({{ $mailbox->password_changed_on->format('j F Y') }}).<br>
                                    @endif
                                    &#10003; It has <strong>no buttons, no links to click and no attachments</strong>.<br>
                                    &#10003; It never asks you to reply with your password.
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:12px 28px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#fef3f2; border:1px solid #fecdca; border-radius:8px;">
                            <tr>
                                <td style="padding:14px 18px; font-size:13px; line-height:1.55; color:#344054;">
                                    <strong style="color:#b42318;">Fake emails also say "your password is expiring".</strong>
                                    If one has a link or button to "keep your password", asks for your password, or comes from any other address, do not click anything: forward it to ICT and delete it. ICT will never ask you for your password.
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- Footer --}}
                <tr>
                    <td style="padding:24px 28px 26px; font-size:12px; line-height:1.5; color:#667085;">
                        Not sure about this email? Ask ICT in person or by phone before doing anything.<br>
                        {{ $company }} ICT &middot; MailBosun &middot; automatic reminder, please do not reply.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
