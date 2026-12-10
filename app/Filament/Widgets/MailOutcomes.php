<?php

namespace App\Filament\Widgets;

use App\Filament\Support\ChartLook;
use App\Guard\Edition;
use App\Models\IncomingMessage;
use Filament\Widgets\ChartWidget;

/** Incoming mail per day for two weeks: delivered, sent to Spam, refused at the door. */
class MailOutcomes extends ChartWidget
{
    /** Built on the server's logs, which MailBosun Lite cannot read. */
    public static function canView(): bool
    {
        return ! Edition::lite();
    }

    protected static ?int $sort = 4;

    /** Drawn with the page, not left as an empty box that fills in later (its query is quick). */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    protected static ?string $heading = 'Incoming mail, last 14 days';

    protected static ?string $description = 'What happened to each email that arrived: delivered, sent to Spam, or refused or delayed at the door.';

    protected static ?string $pollingInterval = '60s';

    protected static ?string $maxHeight = '280px';

    protected function getData(): array
    {
        $zone = config('guard.timezone');
        $since = now($zone)->subDays(13)->startOfDay();
        $rows = IncomingMessage::query()->where('received_at', '>=', $since->copy()->utc())->get(['status', 'received_at'])
            ->groupBy(fn (IncomingMessage $m) => $m->received_at->copy()->timezone($zone)->toDateString());

        $labels = $inbox = $spam = $refused = [];
        for ($day = $since->copy(); $day->lte(now($zone)); $day->addDay()) {
            $messages = $rows->get($day->toDateString(), collect());
            $labels[] = $day->format('j M');
            $inbox[] = $messages->where('status', 'inbox')->count();
            $spam[] = $messages->where('status', 'spam')->count();
            $refused[] = $messages->whereIn('status', ['rejected', 'delayed'])->count();
        }

        // Status colours, checked for colour-blind separation on the dark cards; a card-coloured edge parts the stacked pieces.
        $bar = ['stack' => 'mail', 'borderColor' => ChartLook::SURFACE, 'borderWidth' => 2, 'borderRadius' => 4, 'borderSkipped' => false, 'maxBarThickness' => 28];

        return [
            'datasets' => [
                ['label' => 'Delivered', 'data' => $inbox, 'backgroundColor' => '#0aac23', ...$bar],
                ['label' => 'Spam folder', 'data' => $spam, 'backgroundColor' => '#fbb315', ...$bar],
                ['label' => 'Refused or delayed', 'data' => $refused, 'backgroundColor' => '#dc3c3d', ...$bar],
            ],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array
    {
        return ChartLook::options(['scales' => ['x' => ['stacked' => true], 'y' => ['stacked' => true]]]);
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
