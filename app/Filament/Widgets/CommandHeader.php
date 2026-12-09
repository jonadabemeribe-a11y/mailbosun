<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\SecurityScorePage;
use App\Filament\Resources\AlertResource;
use App\Guard\SecurityScore;
use App\Guard\Status;
use App\Models\GuardState;
use App\Models\Mailbox;
use App\Models\WatchedDomain;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

/**
 * The top of the dashboard: the overall state (all clear, things to check, critical),
 * whether the watcher is running, the A–F security score with its trend, and the biggest things to fix.
 */
class CommandHeader extends Widget
{
    protected static string $view = 'filament.widgets.command-header';

    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '30s';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $status = app(Status::class);
        $alerts = $status->alerts();

        $score = app(SecurityScore::class)->calculate();
        // One score a day, keyed by date; the last 30 days make the trend line.
        $days = array_slice((array) GuardState::read('score:history', []), -30, preserve_keys: true);
        $history = array_values(array_map('intval', $days));
        $historyLabels = array_map(fn ($day) => is_string($day) ? Carbon::parse($day)->format('j M') : '', array_keys($days));
        // A week back when there is that much history, otherwise the first day; nothing on the first day itself.
        $weekAgo = match (true) {
            count($history) > 7 => $history[count($history) - 8],
            count($history) > 1 => $history[0],
            default => null,
        };
        $changeLabel = count($history) > 7 ? 'in a week' : 'since '.($historyLabels[0] ?? '');

        return [
            'state' => $alerts['state'],
            'label' => $alerts['label'],
            'headline' => $alerts['headline'],
            'watcher' => $status->watcher(),
            'domains' => WatchedDomain::query()->present()->where('watched', true)->count(),
            'accounts' => Mailbox::query()->active()->count(),
            'company' => config('guard.company'),
            'alertsUrl' => AlertResource::getUrl('index'),
            ...$score,
            'color' => SecurityScore::color($score['grade']),
            'change' => $weekAgo === null ? null : $score['score'] - $weekAgo,
            'changeLabel' => $changeLabel,
            'history' => $history,
            'historyLabels' => $historyLabels,
            'top' => array_slice($score['items'], 0, 3),
            'scoreUrl' => SecurityScorePage::getUrl(),
        ];
    }
}
