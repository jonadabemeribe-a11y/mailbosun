<x-filament-panels::page>
    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
        <div style="display:inline-flex; gap:3px; padding:3px; border:1px solid var(--mg-line); border-radius:12px; background:rgba(2,6,16,.35);" role="tablist" aria-label="Report period">
            @foreach (['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'] as $value => $name)
                <button type="button" wire:click="$set('period', '{{ $value }}')" role="tab" aria-selected="{{ $period === $value ? 'true' : 'false' }}"
                        style="padding:7px 14px; border:0; border-radius:9px; font:inherit; font-size:13px; font-weight:600; cursor:pointer; {{ $period === $value ? 'background:#38bdf8; color:#04101f;' : 'background:transparent; color:#8b98ad;' }}">{{ $name }}</button>
            @endforeach
        </div>
        <x-filament::input.wrapper style="min-width:260px;">
            <x-filament::input.select wire:model.live="day" aria-label="Which {{ $period }}">
                @foreach ($starts as $d)
                    <option value="{{ $d }}">{{ \App\Guard\DailySummary::label($period, $d) }}{{ $loop->first ? ' (so far)' : '' }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <x-filament::button tag="a" :href="$pdfUrl" color="primary" size="sm" icon="heroicon-o-arrow-down-tray">Download PDF</x-filament::button>
        <span style="font-size:12.5px; color:var(--mg-muted); flex-basis:100%;">
            @if ($isCurrent) Live: worked out now, so far ({{ str(config('guard.timezone'))->afterLast('/')->replace('_', ' ') }} time). @else As kept when it ended. @endif
            The daily summary is emailed each morning; the weekly one on Monday and the monthly one on the 1st, with the PDF attached, at the hour set in Settings.
        </span>
    </div>

    <div class="mg-report-dark" @if ($isCurrent) wire:poll.60s @endif>
        @include('reports.summary', ['data' => $data, 'previous' => $previous, 'company' => $company])
    </div>
</x-filament-panels::page>
