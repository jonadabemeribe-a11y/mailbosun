<?php

namespace App\Filament\Pages;

use App\Guard\DailySummary;
use App\Models\DailyReport;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/** The security summary by day, week or month: the current one so far (live), and any before it, with a PDF of each. */
class Reports extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationGroup = 'Monitor';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $title = 'Security reports';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.reports';

    #[Url]
    public string $period = 'day';

    #[Url]
    public string $day = '';

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['daily summary', 'weekly report', 'monthly report', 'pdf', 'report', 'still open', 'pending'];
    }

    public function mount(): void
    {
        $this->period = in_array($this->period, ['day', 'week', 'month'], true) ? $this->period : 'day';
        $this->day = in_array($this->day, $this->periodStarts(), true) ? $this->day : $this->periodStarts()[0];
    }

    public function updatedPeriod(): void
    {
        $this->period = in_array($this->period, ['day', 'week', 'month'], true) ? $this->period : 'day';
        $this->day = $this->periodStarts()[0];
    }

    /** @return list<string> the first day of each period to choose from, the current one first */
    private function periodStarts(): array
    {
        $now = now(config('guard.timezone'));

        return match ($this->period) {
            'week' => collect(range(0, 11))->map(fn ($i) => $now->copy()->startOfWeek(Carbon::MONDAY)->subWeeks($i)->toDateString())->all(),
            'month' => collect(range(0, 11))->map(fn ($i) => $now->copy()->startOfMonth()->subMonthsNoOverflow($i)->toDateString())->all(),
            default => collect([$now->toDateString()])->merge(DailyReport::query()->where('period', 'day')->orderByDesc('day')->limit(60)->pluck('day')
                ->map(fn ($d) => Carbon::parse($d)->toDateString()))->unique()->values()->all(),
        };
    }

    /**
     * The summary of a period: worked out live while it is still going on, otherwise as kept (worked out and kept if missing).
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>|null, 2: bool}
     */
    public static function summaryFor(string $period, string $startDate): array
    {
        $start = Carbon::parse($startDate, config('guard.timezone'));
        $summary = app(DailySummary::class);
        $now = now(config('guard.timezone'));
        $current = match ($period) {
            'week' => $start->isSameDay($now->copy()->startOfWeek(Carbon::MONDAY)),
            'month' => $start->isSameDay($now->copy()->startOfMonth()),
            default => $start->isSameDay($now),
        };
        $work = fn () => match ($period) {
            'week' => $summary->forWeek($start),
            'month' => $summary->forMonth($start),
            default => $summary->for($start),
        };
        $data = $current ? $work() : (DailyReport::query()->where('period', $period)->where('day', $startDate)->value('data')
            ?? DailyReport::query()->create(['period' => $period, 'day' => $startDate, 'data' => $work()])->data);
        $previousStart = match ($period) {
            'week' => $start->copy()->subWeek(),
            'month' => $start->copy()->subMonthNoOverflow(),
            default => $start->copy()->subDay(),
        };
        $previous = DailyReport::query()->where('period', $period)->where('day', $previousStart->toDateString())->value('data');

        return [$data, $previous, $current];
    }

    protected function getViewData(): array
    {
        [$data, $previous, $current] = self::summaryFor($this->period, $this->day);

        return [
            'data' => $data,
            'previous' => $previous,
            'isCurrent' => $current,
            'starts' => $this->periodStarts(),
            'company' => config('guard.company'),
            'pdfUrl' => route('reports.pdf', ['period' => $this->period, 'day' => $this->day]),
        ];
    }
}
