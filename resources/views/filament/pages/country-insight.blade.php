<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Mail by country, last 30 days</x-slot>
        <x-slot name="description">"Suggested" means nearly all mail from there was junk, nobody from the company logs in from there, and it has sent enough mail to judge. Refusing a country stops its mail at the door (the sender gets a bounce). Nigeria and the home countries can never be refused.</x-slot>
        <div style="overflow-x:auto;">
            <table class="mg-cards" style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="text-align:left; color:#8b98ad; font-size:11px; text-transform:uppercase; letter-spacing:.08em;">
                        <th style="padding:8px 6px;">Country</th>
                        <th style="padding:8px 6px; text-align:right;">Delivered</th>
                        <th style="padding:8px 6px; text-align:right;">Spam</th>
                        <th style="padding:8px 6px; text-align:right;">Refused</th>
                        <th style="padding:8px 6px; text-align:right;">Delayed</th>
                        <th style="padding:8px 6px;">Junk</th>
                        <th style="padding:8px 6px; text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr style="border-top:1px solid rgba(255,255,255,.06);">
                            <td style="padding:8px 6px;">
                                <span style="font-size:10px; font-weight:700; padding:1px 5px; border-radius:4px; background:rgba(255,255,255,.08); margin-right:6px;">{{ $r['code'] }}</span>{{ $r['name'] }}
                                @if ($r['staff']) <span title="Staff logged in from here in the last 30 days" style="margin-left:6px; font-size:10px; color:#8b98ad;">staff here</span> @endif
                                @if ($r['blocked']) <span style="margin-left:6px; font-size:10px; padding:1px 6px; border-radius:99px; background:rgba(239,68,68,.15); color:#f87171;">REFUSED</span>
                                @elseif ($r['suggest']) <span style="margin-left:6px; font-size:10px; padding:1px 6px; border-radius:99px; background:rgba(245,158,11,.15); color:#fbbf24;">SUGGESTED</span> @endif
                            </td>
                            <td data-label="Delivered" style="padding:8px 6px; text-align:right; color:#34d399;">{{ $r['inbox'] ?: '' }}</td>
                            <td data-label="Spam" style="padding:8px 6px; text-align:right; color:#fbbf24;">{{ $r['spam'] ?: '' }}</td>
                            <td data-label="Refused" style="padding:8px 6px; text-align:right; color:#f87171;">{{ $r['rejected'] ?: '' }}</td>
                            <td data-label="Delayed" style="padding:8px 6px; text-align:right; color:#94a3b8;">{{ $r['delayed'] ?: '' }}</td>
                            <td data-label="Junk" style="padding:8px 6px; min-width:110px;">
                                <div style="height:6px; border-radius:6px; background:rgba(255,255,255,.08); overflow:hidden;"><div style="height:100%; width:{{ $r['junk'] }}%; background:{{ $r['junk'] >= 90 ? '#ef4444' : ($r['junk'] >= 50 ? '#f59e0b' : '#10b981') }};"></div></div>
                                <span style="font-size:11px; color:#8b98ad;">{{ $r['junk'] }}%</span>
                            </td>
                            <td style="padding:8px 6px; white-space:nowrap; text-align:right;">
                                @if ($r['blocked'])
                                    <x-filament::button wire:click="setBlocked('{{ $r['code'] }}', false)" wire:confirm="Accept mail from {{ $r['name'] }} again?" color="success" size="sm" outlined>Accept again</x-filament::button>
                                @elseif (! $r['home'])
                                    <x-filament::button wire:click="setBlocked('{{ $r['code'] }}', true)" wire:confirm="Refuse all mail from {{ $r['name'] }}? Senders there get a bounce. {{ $r['staff'] ? 'Staff have logged in from this country.' : '' }}" color="danger" size="sm" outlined>Refuse mail</x-filament::button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="padding:14px 6px; color:#8b98ad;">No incoming mail recorded yet.</td></tr>
                    @endforelse
                    @foreach ($blockedOnly as $b)
                        <tr style="border-top:1px solid rgba(255,255,255,.06);">
                            <td style="padding:8px 6px;" colspan="6">{{ $b['name'] }} <span style="margin-left:6px; font-size:10px; padding:1px 6px; border-radius:99px; background:rgba(239,68,68,.15); color:#f87171;">REFUSED</span> <span style="color:#8b98ad; font-size:11px;">(no mail tried in 30 days)</span></td>
                            <td style="padding:8px 6px; text-align:right;"><x-filament::button wire:click="setBlocked('{{ $b['code'] }}', false)" color="success" size="sm" outlined>Accept again</x-filament::button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
