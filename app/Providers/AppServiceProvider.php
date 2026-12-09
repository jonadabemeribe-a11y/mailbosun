<?php

namespace App\Providers;

use App\Guard\Accounts;
use App\Guard\Agent\AgentModel;
use App\Guard\Agent\ClaudeAgentModel;
use App\Guard\Settings;
use App\Models\User;
use Filament\Actions\MountableAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        $this->app->singleton(Accounts::class);
        $this->app->bind(AgentModel::class, ClaudeAgentModel::class);
    }

    /**
     * Buttons on the screen that only show something; every other button changes something on the
     * mail server or in MailBosun, so a viewer does not get it.
     */
    private const LOOK_ONLY_ACTIONS = [
        'view', 'account', 'view_message', 'why', 'openFilters', 'applyFilters', 'resetFilters', 'toggleColumns', 'groupRecords',
        'cancel', 'back', 'login', 'authenticate', 'register', 'request', 'resetPassword', 'logout',
    ];

    /** Times are stored in UTC (like the server's logs) and shown in the company's time zone (GUARD_TIMEZONE). */
    public function boot(): void
    {
        TextColumn::configureUsing(fn (TextColumn $column) => $column->timezone(config('guard.timezone')));
        TextEntry::configureUsing(fn (TextEntry $entry) => $entry->timezone(config('guard.timezone')));
        // An empty list shows a calm "nothing here" tray rather than a cross.
        Table::configureUsing(fn (Table $table) => $table->emptyStateIcon('heroicon-o-inbox'));
        // Every button, in every list, page and pop-up: a viewer only gets the ones that show something.
        // A hidden button also cannot be pressed by sending the request by hand (Filament refuses it).
        MountableAction::configureUsing(fn (MountableAction $action) => $action->authorize(fn (): bool => self::mayUse($action)));
        $this->rateLimits();
    }

    public static function mayUse(MountableAction $action): bool
    {
        $user = auth()->user();

        return ! $user instanceof User || $user->canAct() || in_array($action->getName(), self::LOOK_ONLY_ACTIONS, true);
    }

    /**
     * Each limit counts on its own. A plain "throttle:N,M" counts every route of a signed-in person
     * together, so the map asking every 2 seconds used up the test-email and alerts limits.
     */
    private function rateLimits(): void
    {
        $per = fn (string $name) => fn (Request $request) => $name.':'.($request->user()?->getAuthIdentifier() ?? $request->ip());
        RateLimiter::for('signed-links', fn (Request $request) => Limit::perMinute(20)->by($per('signed-links')($request)));
        // Six tries a minute, and 30 a day: at 6 a minute someone who has the password could guess a code within weeks.
        RateLimiter::for('phone-code', fn (Request $request) => [
            Limit::perMinute(6)->by($per('phone-code')($request)),
            Limit::perDay(30)->by($per('phone-code-day')($request)),
        ]);
        RateLimiter::for('push', fn (Request $request) => Limit::perMinute(20)->by($per('push')($request)));
        RateLimiter::for('map', fn (Request $request) => Limit::perMinute(120)->by($per('map')($request)));
        // Each server reports every 5 minutes; this leaves room for retries but not for guessing keys.
        RateLimiter::for('hub', fn (Request $request) => Limit::perMinute(30)->by('hub|'.$request->ip()));
        RateLimiter::for('alerts', fn (Request $request) => Limit::perMinute(30)->by($per('alerts')($request)));
        // A real test email: three per 10 minutes, so the button cannot hurt the server's sending reputation.
        RateLimiter::for('test-email', fn (Request $request) => Limit::perMinutes(10, 3)->by($per('test-email')($request)));
    }
}
