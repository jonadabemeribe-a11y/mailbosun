<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Health;
use App\Filament\Pages\Settings as SettingsPage;
use App\Guard\Settings;
use App\Models\HealthCheck;
use Filament\Widgets\Widget;

/** Which protections are switched on, and the server's health checks, at a glance. */
class Defences extends Widget
{
    protected static string $view = 'filament.widgets.defences';

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 1];

    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '60s';

    /** Switch key => what it does, in the words of the Settings page. */
    private const SWITCHES = [
        'auto_lock' => 'Lock taken-over accounts',
        'auto_block_ips' => 'Block attacking addresses',
        'greylisting_enabled' => 'Greylisting',
        'phishing_auto_block' => 'Act on very likely phishing',
        'reputation_auto_block' => 'Block junk-only senders',
        'rotation_enabled' => '2-month password rule',
        'country_blocking_enabled' => 'Logins only from allowed countries',
        'agent_enabled' => 'AI agent',
    ];

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $settings = app(Settings::class);
        $checks = HealthCheck::query()->orderByRaw("case status when 'fail' then 0 when 'warn' then 1 else 2 end")->orderBy('check')->get();

        return [
            'switches' => collect(self::SWITCHES)->map(fn (string $label, string $key) => ['label' => $label, 'on' => (bool) $settings->get($key)])->values()->all(),
            'checks' => $checks,
            'passing' => $checks->where('status', 'ok')->count(),
            'settingsUrl' => SettingsPage::getUrl(),
            'healthUrl' => Health::getUrl(),
        ];
    }
}
