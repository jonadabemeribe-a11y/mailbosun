<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\LoginEventResource;
use App\Guard\Edition;
use App\Models\LoginEvent;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The latest logins and failed attempts as they happen. Refreshes every 10 seconds. */
class LiveLogins extends TableWidget
{
    /** Built on the server's logs, which MailBosun Lite cannot read. */
    public static function canView(): bool
    {
        return ! Edition::lite();
    }

    protected static ?int $sort = 8;

    /** Drawn with the page, not left as an empty box that fills in later (its query is quick). */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Live logins';

    public function table(Table $table): Table
    {
        return LoginEventResource::table($table)
            ->query(LoginEvent::query()->latest('last_seen_at'))
            ->poll('10s')
            ->paginated([10]);
    }
}
