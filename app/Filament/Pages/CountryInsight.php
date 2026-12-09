<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\NotInLite;
use App\Guard\Countries;
use App\Guard\Settings;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Where mail comes from, country by country, over 30 days: how much of it is
 * junk, whether staff log in from there, and a suggestion to refuse mail from
 * countries that send nearly only junk. You decide; home countries are never blocked.
 */
class CountryInsight extends Page
{
    use NotInLite;

    protected static ?string $navigationIcon = 'heroicon-o-globe-europe-africa';

    protected static ?string $navigationGroup = 'Threats';

    protected static ?string $navigationLabel = 'Countries';

    protected static ?string $title = 'Countries';

    protected static ?string $slug = 'countries';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.pages.country-insight';

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['countries', 'refuse country', 'country blocking', 'where mail comes from'];
    }

    public function setBlocked(string $country, bool $block): void
    {
        abort_unless((bool) auth()->user()?->canAct(), 403);
        $settings = app(Settings::class);
        $country = strtoupper($country);
        $home = array_map('strtoupper', (array) $settings->get('home_countries'));
        if ($block && (in_array($country, $home, true) || ! isset(Countries::all()[$country]))) {
            Notification::make()->title('A home country cannot be blocked')->danger()->send();

            return;
        }
        $list = array_map('strtoupper', (array) $settings->get('blocked_mail_countries'));
        $list = $block ? array_values(array_unique([...$list, $country])) : array_values(array_diff($list, [$country]));
        $settings->save(['blocked_mail_countries' => $list]);
        Notification::make()->title(($block ? 'Refusing mail from ' : 'Accepting mail from ').Countries::name($country))->body('The mail server applies it within two minutes.')->success()->send();
    }

    protected function getViewData(): array
    {
        $settings = app(Settings::class);
        $blocked = array_map('strtoupper', (array) $settings->get('blocked_mail_countries'));
        $home = array_map('strtoupper', (array) $settings->get('home_countries'));
        $staff = LoginEvent::query()->where('success', true)->whereNull('network')->where('last_seen_at', '>=', now()->subDays(30))
            ->whereNotNull('country')->distinct()->pluck('country')->all();

        $rows = IncomingMessage::query()->where('received_at', '>=', now()->subDays(30))->whereNotNull('country')->where('country', '!=', 'LOCAL')
            ->selectRaw("country, count(*) as total,
                sum(case when status = 'inbox' then 1 else 0 end) as inbox,
                sum(case when status = 'spam' then 1 else 0 end) as spam,
                sum(case when status = 'rejected' then 1 else 0 end) as rejected,
                sum(case when status = 'delayed' then 1 else 0 end) as delayed_count")
            ->groupBy('country')->orderByDesc('total')->get()
            ->map(function ($r) use ($blocked, $home, $staff) {
                $decided = (int) $r->inbox + (int) $r->spam + (int) $r->rejected;
                $junk = $decided ? ((int) $r->spam + (int) $r->rejected) / $decided : 0;
                $isHome = in_array($r->country, $home, true);

                return [
                    'code' => $r->country, 'name' => Countries::name($r->country), 'total' => (int) $r->total,
                    'inbox' => (int) $r->inbox, 'spam' => (int) $r->spam, 'rejected' => (int) $r->rejected, 'delayed' => (int) $r->delayed_count,
                    'junk' => (int) round($junk * 100), 'staff' => in_array($r->country, $staff, true), 'home' => $isHome,
                    'blocked' => in_array($r->country, $blocked, true),
                    'suggest' => ! $isHome && ! in_array($r->country, $staff, true) && $decided >= 10 && $junk >= 0.95 && (int) $r->inbox <= 1,
                ];
            });

        $extra = collect($blocked)->reject(fn ($c) => $rows->contains('code', $c))->map(fn ($c) => ['code' => $c, 'name' => Countries::name($c)]);

        return ['rows' => $rows, 'blockedOnly' => $extra->values()];
    }
}
