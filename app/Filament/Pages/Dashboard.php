<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The command centre: status and score at the top, the key numbers, the live map,
 * the trends, the defences and the latest threats. Its own header widget replaces the page title.
 */
class Dashboard extends BaseDashboard
{
    /** @return array{default: int, lg: int, xl: int} */
    public function getColumns(): int|string|array
    {
        return ['default' => 1, 'lg' => 2, 'xl' => 3];
    }

    public function getHeading(): string
    {
        return '';
    }

    /** @return list<string> */
    public static function searchKeywords(): array
    {
        return ['home', 'overview', 'command centre', 'status'];
    }
}
