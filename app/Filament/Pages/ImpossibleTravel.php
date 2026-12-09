<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\NotInLite;
use App\Filament\Resources\LoginEventResource;
use App\Filament\Resources\MailboxResource;
use App\Guard\Countries;
use App\Models\Alert;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;

/**
 * Logins too far apart to travel between, on a world map: a line from where the account was used
 * to where it was used next, too soon after. Usually it means two people know the password.
 */
class ImpossibleTravel extends Page
{
    use NotInLite;

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationGroup = 'Threats';

    protected static ?string $navigationLabel = 'Impossible travel';

    protected static ?string $title = 'Impossible travel';

    protected static ?string $slug = 'impossible-travel';

    protected static ?int $navigationSort = 6;

    protected static string $view = 'filament.pages.impossible-travel';

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['travel', 'two places', 'login map', 'stolen password', 'shared password', 'too far'];
    }

    public static function getNavigationBadge(): ?string
    {
        $open = Alert::query()->open()->where('type', 'impossible_travel')->count();

        return $open ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $cases = Alert::query()->with('mailbox')->where('type', 'impossible_travel')->where('created_at', '>=', now()->subDays(90))
            ->latest('id')->limit(200)->get()
            ->filter(fn (Alert $alert) => isset($alert->details['from']['latitude'], $alert->details['to']['latitude']))
            ->map(fn (Alert $alert) => [
                'id' => $alert->id,
                'email' => $alert->mailbox?->email,
                'open' => $alert->status === 'open',
                'when' => $alert->created_at->copy()->timezone(config('guard.timezone'))->format('j M Y, H:i'),
                'km' => (int) ($alert->details['km'] ?? 0),
                'minutes' => (int) ($alert->details['minutes'] ?? 0),
                'from' => $this->point($alert->details['from']),
                'to' => $this->point($alert->details['to']),
                'account_url' => $alert->mailbox ? MailboxResource::getUrl('view', ['record' => $alert->mailbox]) : null,
                'logins_url' => LoginEventResource::getUrl('index', ['tableSearch' => $alert->mailbox?->email ?? '']),
            ])->values();

        return ['cases' => $cases];
    }

    /**
     * @param  array<string, mixed>  $point
     * @return array<string, mixed>
     */
    private function point(array $point): array
    {
        return [
            'ip' => $point['ip'] ?? null,
            'place' => trim(($point['city'] ?? null ? $point['city'].', ' : '').Countries::name($point['country'] ?? null), ', '),
            'country' => strtolower((string) ($point['country'] ?? '')),
            'lat' => (float) $point['latitude'],
            'lon' => (float) $point['longitude'],
            'time' => isset($point['at']) ? Carbon::parse($point['at'])->timezone(config('guard.timezone'))->format('H:i') : null,
        ];
    }
}
