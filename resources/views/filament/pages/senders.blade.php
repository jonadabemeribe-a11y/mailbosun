<x-filament-panels::page>
    {{ $this->table }}

    <x-filament::section>
        <x-slot name="heading">Reputation, last 30 days</x-slot>
        <x-slot name="description">Every domain that sent mail to the company. MailBosun blocks domains whose mail is nearly all junk, and trusts regular senders with none. Gmail, Yahoo and similar are never blocked or trusted as a whole.</x-slot>
        <div style="overflow-x:auto;">
            <table class="mg-cards" style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="text-align:left; color:#8b98ad; font-size:11px; text-transform:uppercase; letter-spacing:.08em;">
                        <th style="padding:8px 6px;">Domain</th>
                        <th style="padding:8px 6px; text-align:right;">Delivered</th>
                        <th style="padding:8px 6px; text-align:right;">Spam</th>
                        <th style="padding:8px 6px; text-align:right;">Refused</th>
                        <th style="padding:8px 6px; text-align:right;">Phishing</th>
                        <th style="padding:8px 6px;">Junk</th>
                        <th style="padding:8px 6px; text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($domains as $d)
                        @php($share = (int) round($d['junk_share'] * 100))
                        <tr style="border-top:1px solid rgba(255,255,255,.06);">
                            <td style="padding:8px 6px;">{{ $d['domain'] }}
                                @if ($d['rule'] === 'block') <span style="margin-left:6px; font-size:10px; padding:1px 6px; border-radius:99px; background:rgba(239,68,68,.15); color:#f87171;">BLOCKED</span> @endif
                                @if ($d['rule'] === 'trust') <span style="margin-left:6px; font-size:10px; padding:1px 6px; border-radius:99px; background:rgba(16,185,129,.15); color:#34d399;">TRUSTED</span> @endif
                            </td>
                            <td data-label="Delivered" style="padding:8px 6px; text-align:right; color:#34d399;">{{ $d['inbox'] ?: '' }}</td>
                            <td data-label="Spam" style="padding:8px 6px; text-align:right; color:#fbbf24;">{{ $d['spam'] ?: '' }}</td>
                            <td data-label="Refused" style="padding:8px 6px; text-align:right; color:#f87171;">{{ $d['rejected'] ?: '' }}</td>
                            <td data-label="Phishing" style="padding:8px 6px; text-align:right; color:#f87171;">{{ $d['phishing'] ?: '' }}</td>
                            <td data-label="Junk" style="padding:8px 6px; min-width:110px;">
                                <div style="height:6px; border-radius:6px; background:rgba(255,255,255,.08); overflow:hidden;"><div style="height:100%; width:{{ $share }}%; background:{{ $share >= 90 ? '#ef4444' : ($share >= 50 ? '#f59e0b' : '#10b981') }};"></div></div>
                                <span style="font-size:11px; color:#8b98ad;">{{ $share }}%</span>
                            </td>
                            <td style="padding:8px 6px; white-space:nowrap; text-align:right;">
                                @unless (in_array($d['domain'], $shared, true))
                                    @if ($d['rule'])
                                        <x-filament::button wire:click="domainRule('{{ $d['domain'] }}', 'clear')" color="gray" size="sm" outlined>Clear</x-filament::button>
                                    @else
                                        <x-filament::button wire:click="domainRule('{{ $d['domain'] }}', 'block')" color="danger" size="sm" outlined>Block</x-filament::button>
                                        &nbsp;
                                        <x-filament::button wire:click="domainRule('{{ $d['domain'] }}', 'trust')" color="success" size="sm" outlined>Trust</x-filament::button>
                                    @endif
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="padding:14px 6px; color:#8b98ad;">No incoming mail recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
