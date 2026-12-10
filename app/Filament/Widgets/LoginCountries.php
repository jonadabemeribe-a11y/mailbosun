<?php

namespace App\Filament\Widgets;

use App\Filament\Support\ChartLook;
use App\Guard\Countries;
use App\Guard\Edition;
use App\Guard\Settings;
use App\Models\LoginEvent;
use Filament\Widgets\ChartWidget;

/** Where logins came from in the last 24 hours (people, not Outlook/Gmail fetching mail), home and abroad told apart. */
class LoginCountries extends ChartWidget
{
    /** Built on the server's logs, which MailBosun Lite cannot read. */
    public static function canView(): bool
    {
        return ! Edition::lite();
    }

    protected static ?int $sort = 5;

    /** Drawn with the page, not left as an empty box that fills in later (its query is quick). */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 1];

    protected static ?string $heading = 'Logins by country, last 24 hours';

    protected static ?string $pollingInterval = '30s';

    protected static ?string $maxHeight = '280px';

    protected function getData(): array
    {
        $home = [...array_map('strtoupper', (array) app(Settings::class)->get('home_countries')), 'LOCAL'];
        $rows = LoginEvent::query()->where('success', true)->whereNull('network')->where('last_seen_at', '>=', now()->subDay())
            ->selectRaw("coalesce(country, '?') as country, sum(attempts) as logins")->groupBy('country')->orderByDesc('logins')->limit(10)->get();

        $bar = ['borderRadius' => 4, 'borderSkipped' => false, 'maxBarThickness' => 18, 'stack' => 'logins'];

        return [
            'datasets' => [
                ['label' => 'Home', 'data' => $rows->map(fn ($r) => in_array($r->country, $home, true) ? (int) $r->logins : null)->all(), 'backgroundColor' => '#338ced', ...$bar],
                ['label' => 'Abroad', 'data' => $rows->map(fn ($r) => in_array($r->country, $home, true) ? null : (int) $r->logins)->all(), 'backgroundColor' => '#e76624', ...$bar],
            ],
            'labels' => $rows->pluck('country')->map(fn ($c) => $c === 'LOCAL' ? 'Webmail' : Countries::name($c))->all(),
        ];
    }

    protected function getOptions(): array
    {
        return ChartLook::options(['indexAxis' => 'y', 'scales' => ['x' => ['stacked' => true], 'y' => ['stacked' => true, 'grid' => ['display' => false]]]]);
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
