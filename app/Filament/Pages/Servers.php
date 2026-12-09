<?php

namespace App\Filament\Pages;

use App\Models\HubServer;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * The central dashboard for an IT support company: every server it looks after, worst first,
 * from the status each one sends every 5 minutes. Shown when GUARD_HUB is on or a server was added.
 */
class Servers extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-server-stack';

    protected static ?string $navigationGroup = 'Monitor';

    protected static ?string $navigationLabel = 'Servers';

    protected static ?string $title = 'Servers you look after';

    protected static ?int $navigationSort = 0;

    protected static string $view = 'filament.pages.servers';

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['clients', 'customers', 'central dashboard', 'hub', 'msp', 'all servers'];
    }

    public static function shouldRegisterNavigation(): bool
    {
        return config('guard.hub') || HubServer::query()->exists();
    }

    public static function canAccess(): bool
    {
        return static::shouldRegisterNavigation();
    }

    public static function getNavigationBadge(): ?string
    {
        $trouble = HubServer::query()->get()->filter(fn (HubServer $s) => $s->isOffline() || ($s->report['alerts']['critical'] ?? 0) > 0)->count();

        return $trouble ? (string) $trouble : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')->label('Add a server')->icon('heroicon-o-plus')->visible(fn () => (bool) auth()->user()?->isAdmin())
                ->form([
                    Forms\Components\TextInput::make('name')->label('Name')->placeholder('e.g. Acme Ltd (mail.acme.com)')->required()->maxLength(120),
                ])
                ->action(function (array $data) {
                    abort_unless(auth()->user()?->isAdmin(), 403);
                    [, $token] = HubServer::register(trim($data['name']));
                    $this->showKey(trim($data['name']), $token);
                }),
        ];
    }

    /** A new key for a server (the old one stops working at once), e.g. when it may have leaked. */
    public function newKey(int $id): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $server = HubServer::query()->findOrFail($id);
        $token = 'mbh_'.Str::random(40);
        $server->forceFill(['token_hash' => hash('sha256', $token)])->save();
        $this->showKey($server->name, $token);
    }

    public function remove(int $id): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $server = HubServer::query()->findOrFail($id);
        $server->delete();
        Notification::make()->title("{$server->name} removed")->body('Its key no longer works. On that server, clear "Central dashboard" in Settings.')->success()->send();
    }

    private function showKey(string $name, string $token): void
    {
        Notification::make()->title("Key for {$name}")->persistent()->success()
            ->body(new HtmlString('Shown once: copy it now. On that server, open <strong>Settings → Central dashboard</strong> and enter:<br><br>Dashboard address: <code>'
                .e(rtrim((string) config('app.url'), '/')).'</code><br>Key: <code style="user-select:all; word-break:break-all;">'.e($token).'</code>'))
            ->send();
    }

    protected function getViewData(): array
    {
        /** @var Collection<int, HubServer> $servers */
        $servers = HubServer::query()->get()->sortByDesc(fn (HubServer $s) => $s->urgency())->values();

        return [
            'servers' => $servers,
            'offline' => $servers->filter->isOffline()->count(),
            'critical' => $servers->sum(fn (HubServer $s) => (int) ($s->report['alerts']['critical'] ?? 0)),
            'warnings' => $servers->sum(fn (HubServer $s) => (int) ($s->report['alerts']['warnings'] ?? 0)),
            'isAdmin' => (bool) auth()->user()?->isAdmin(),
        ];
    }
}
