<?php

namespace App\Filament\Pages;

use App\Models\GuardState;
use App\Models\HealthCheck;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** The server's health: spam blocklists, email security records, certificates, disk and mail queue. Checked daily, or on request. */
class Health extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-heart';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Health';

    protected static ?string $title = 'Server health';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.health';

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['blocklist', 'blacklist', 'spf', 'dkim', 'dmarc', 'certificate', 'ssl', 'disk', 'queue', 'dns'];
    }

    public static function getNavigationBadge(): ?string
    {
        $failing = HealthCheck::query()->where('status', 'fail')->count();

        return $failing ? (string) $failing : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')->label('Check now')->icon('heroicon-o-arrow-path')
                ->action(function () {
                    GuardState::write('health:requested', now()->toDateTimeString());
                    Notification::make()->title('Checking')->body('Results appear here within a minute.')->success()->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'groups' => HealthCheck::query()->orderBy('group')->orderBy('check')->get()->groupBy('group'),
            'checkedAt' => HealthCheck::query()->max('checked_at'),
            'pending' => (bool) GuardState::read('health:requested'),
        ];
    }
}
