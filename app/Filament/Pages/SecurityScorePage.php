<?php

namespace App\Filament\Pages;

use App\Guard\SecurityScore;
use App\Models\GuardState;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;

/** The security grade worked out line by line: what costs points, and what to do about each. */
class SecurityScorePage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Monitor';

    protected static ?string $navigationLabel = 'Security score';

    protected static ?string $title = 'Security score';

    protected static ?string $slug = 'security-score';

    protected static ?int $navigationSort = 3;

    protected static string $view = 'filament.pages.security-score';

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['grade', 'rating', 'how safe', 'what to fix', 'a to f'];
    }

    /** The grade in the menu, worked out at most once a minute. */
    public static function getNavigationBadge(): ?string
    {
        return Cache::remember('security-score-grade', 60, fn () => app(SecurityScore::class)->calculate()['grade']);
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return match (static::getNavigationBadge()) {
            'A' => 'success',
            'B', 'C' => 'warning',
            default => 'danger',
        };
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $result = app(SecurityScore::class)->calculate();

        return [...$result, 'color' => SecurityScore::color($result['grade']), 'history' => (array) GuardState::read('score:history', []), 'grades' => SecurityScore::GRADES];
    }
}
