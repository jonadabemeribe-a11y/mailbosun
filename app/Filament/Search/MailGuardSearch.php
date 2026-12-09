<?php

namespace App\Filament\Search;

use App\Filament\Pages\Senders;
use App\Guard\Edition;
use App\Models\SenderRule;
use Filament\Facades\Filament;
use Filament\GlobalSearch\DefaultGlobalSearchProvider;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Illuminate\Support\Collection;

/**
 * The top-bar search: everything the lists hold (accounts, alerts, mail, logins,
 * addresses...), plus sender rules and every menu page, so it doubles as a way to jump around.
 */
class MailGuardSearch extends DefaultGlobalSearchProvider
{
    public function getResults(string $query): ?GlobalSearchResults
    {
        $results = GlobalSearchResults::make();
        $needle = mb_strtolower(trim($query));
        if ($needle === '') {
            return $results;
        }

        $menu = $this->menu($needle);
        if ($menu->isNotEmpty()) {
            $results->category('Menu', $menu);
        }

        // People look for an account or an attacker first; long lists of emails come last.
        $order = ['email accounts', 'alerts', 'blocked addresses', 'users', 'login events', 'phishing emails'];
        $found = collect(parent::getResults($query)?->getCategories() ?? [])
            ->sortBy(fn ($items, string $name) => ($at = array_search(mb_strtolower($name), $order, true)) === false ? count($order) : $at);
        foreach ($found as $name => $items) {
            $results->category($name, $items);
        }

        $senders = SenderRule::query()->where('pattern', 'like', '%'.addcslashes($needle, '%_\\').'%')->orderBy('pattern')->limit(5)->get()
            ->map(fn (SenderRule $rule) => new GlobalSearchResult($rule->pattern, Senders::getUrl(), [
                'Rule' => $rule->kind === 'block' ? 'Blocked: their mail goes to Spam' : 'Trusted: never sent to Spam',
            ]));
        if ($senders->isNotEmpty()) {
            $results->category('Sender rules', $senders);
        }

        return $results;
    }

    /** @return Collection<int, GlobalSearchResult> menu pages whose name or keywords match */
    private function menu(string $needle): Collection
    {
        $entries = collect();
        foreach ([...Filament::getPages(), ...Filament::getResources()] as $class) {
            if (! $class::shouldRegisterNavigation() || ! $class::canAccess()) {
                continue;
            }
            $label = $class::getNavigationLabel();
            $keywords = method_exists($class, 'searchKeywords') ? $class::searchKeywords() : [];
            $haystack = mb_strtolower($label.' '.implode(' ', $keywords));
            if (str_contains($haystack, $needle)) {
                $entries->push(new GlobalSearchResult($label, $class::getUrl(), array_filter(['Section' => (string) $class::getNavigationGroup()])));
            }
        }

        if (! Edition::lite() && str_contains('live map full screen world mail coming in going out', $needle)) {
            $entries->prepend(new GlobalSearchResult('Live map', route('map.live'), ['Section' => 'Monitor']));
        }

        return $entries->take(6)->values();
    }
}
