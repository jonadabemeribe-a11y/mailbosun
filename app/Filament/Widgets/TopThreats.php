<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\LoginEventResource;
use App\Guard\Countries;
use App\Guard\Edition;
use App\Models\BlockedIp;
use App\Models\LoginEvent;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

/** The addresses that tried the most wrong passwords in the last 24 hours, and whether they are blocked. */
class TopThreats extends Widget
{
    /** Built on the server's logs, which MailBosun Lite cannot read. */
    public static function canView(): bool
    {
        return ! Edition::lite();
    }

    protected static string $view = 'filament.widgets.top-threats';

    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '30s';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $rows = LoginEvent::query()->where('success', false)->where('last_seen_at', '>=', now()->subDay())
            ->selectRaw('ip, max(country) as country, max(city) as city, sum(attempts) as tries, count(distinct email) as accounts, max(last_seen_at) as last_seen')
            ->groupBy('ip')->orderByDesc('tries')->limit(8)->get();
        $blocked = BlockedIp::query()->active()->whereIn('ip', $rows->pluck('ip'))->pluck('ip')->flip();
        $most = max(1, (int) $rows->max('tries'));

        return [
            'threats' => $rows->map(fn ($row) => [
                'ip' => $row->ip,
                'country' => $row->country,
                'place' => trim(($row->city ? $row->city.', ' : '').Countries::name($row->country), ', '),
                'tries' => (int) $row->tries,
                'share' => round($row->tries / $most * 100),
                'accounts' => (int) $row->accounts,
                'ago' => Carbon::parse($row->last_seen)->diffForHumans(short: true),
                'blocked' => $blocked->has($row->ip),
                'url' => LoginEventResource::getUrl('index', ['tableSearch' => $row->ip]),
            ])->all(),
            'listUrl' => LoginEventResource::getUrl('index', ['tableFilters' => ['success' => ['value' => '0']]]),
        ];
    }
}
