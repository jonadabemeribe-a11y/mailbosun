{{--
    A small trend line with a soft fill. Hovering (or touching) shows the value at that point.
    values: list of numbers, oldest first; labels: one per value (e.g. "3pm", "4 Dec"); fit: scale to the values' own range.
--}}
@props(['values' => [], 'labels' => [], 'color' => '#38bdf8', 'unit' => '', 'fit' => false])
@php
    $values = array_values(array_map('floatval', $values));
    $count = count($values);
    // fit: scale between the lowest and highest value (a score that moves 70-85), otherwise from zero.
    $min = $fit && $values ? min($values) - 2 : 0;
    $max = max($min + 1, ...($values ?: [0]));
    $width = 200;
    $height = 40;
    $step = $count > 1 ? $width / ($count - 1) : $width;
    $points = collect($values)->map(fn ($v, $i) => [round($i * $step, 1), round($height - 3 - (($v - $min) / ($max - $min)) * ($height - 8), 1)]);
    $line = $points->map(fn ($p) => $p[0].','.$p[1])->implode(' ');
    $area = $count ? "0,{$height} {$line} {$width},{$height}" : '';
    $id = 'sp'.substr(md5($line.$color), 0, 8);
    $tips = collect($values)->map(fn ($v, $i) => ($labels[$i] ?? '').': '.number_format($v).($unit ? " {$unit}" : ''))->all();
    $peak = $count ? array_search(max($values), $values, true) : null;
@endphp
@if ($count > 1)
    <div class="mg-spark"
        x-data="{ i: null, tips: @js($tips), at(e) { const r = this.$el.getBoundingClientRect(); const x = ((e.touches ? e.touches[0].clientX : e.clientX) - r.left) / r.width; this.i = Math.max(0, Math.min(this.tips.length - 1, Math.round(x * (this.tips.length - 1)))); } }"
        x-on:mousemove="at($event)" x-on:touchstart.passive="at($event)" x-on:touchmove.passive="at($event)" x-on:mouseleave="i = null" x-on:touchend="i = null">
        <svg viewBox="0 0 {{ $width }} {{ $height }}" preserveAspectRatio="none" role="img"
            aria-label="Trend: {{ $tips[0] ?? '' }} to {{ end($tips) }}{{ $peak !== null ? ', highest '.$tips[$peak] : '' }}">
            <defs>
                <linearGradient id="{{ $id }}" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="{{ $color }}" stop-opacity=".32" />
                    <stop offset="1" stop-color="{{ $color }}" stop-opacity="0" />
                </linearGradient>
            </defs>
            <polygon points="{{ $area }}" fill="url(#{{ $id }})" />
            <polyline points="{{ $line }}" fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
            <line x-show="i !== null" :x1="(i ?? 0) * {{ $step }}" :x2="(i ?? 0) * {{ $step }}" y1="0" y2="{{ $height }}" stroke="rgba(226,232,240,.35)" stroke-width="1" vector-effect="non-scaling-stroke" />

        </svg>
        <span class="tip" x-cloak x-show="i !== null" x-text="i !== null ? tips[i] : ''" :style="`left: ${i / (tips.length - 1) * 100}%`"></span>
    </div>
@endif
