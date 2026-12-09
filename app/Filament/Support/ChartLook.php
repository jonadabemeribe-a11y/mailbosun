<?php

namespace App\Filament\Support;

/** The shared look of every chart on the dark screen: quiet grid, muted labels, legend on top, tooltips on hover. */
class ChartLook
{
    /** The card colour behind the charts (used for the thin gaps between stacked pieces). */
    public const SURFACE = '#0f182b';

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function options(array $extra = []): array
    {
        $axis = ['grid' => ['color' => 'rgba(148,163,184,.10)', 'drawTicks' => false], 'border' => ['display' => false], 'ticks' => ['color' => '#8b98ad', 'padding' => 8, 'font' => ['size' => 11]]];

        return array_replace_recursive([
            'maintainAspectRatio' => false,
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => [
                'legend' => ['position' => 'top', 'align' => 'start', 'labels' => ['color' => '#cbd5e1', 'boxWidth' => 10, 'boxHeight' => 10, 'useBorderRadius' => true, 'borderRadius' => 3, 'padding' => 14]],
                'tooltip' => ['backgroundColor' => '#0b1222', 'borderColor' => 'rgba(148,163,184,.25)', 'borderWidth' => 1, 'titleColor' => '#f1f5f9', 'bodyColor' => '#cbd5e1', 'padding' => 10, 'cornerRadius' => 8, 'boxPadding' => 4],
            ],
            'scales' => ['x' => $axis, 'y' => [...$axis, 'beginAtZero' => true]],
        ], $extra);
    }
}
