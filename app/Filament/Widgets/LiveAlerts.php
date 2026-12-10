<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\AlertResource;
use App\Models\Alert;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Open alerts, newest first, with the same buttons as the Alerts page. Refreshes every 5 seconds. */
class LiveAlerts extends TableWidget
{
    protected static ?int $sort = 3;

    /** Drawn with the page, not left as an empty box that fills in later (its query is quick). */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Live alerts';

    public function table(Table $table): Table
    {
        return AlertResource::table($table)
            ->query(Alert::query()->open()->with('mailbox')->latest('id'))
            ->poll('5s')
            ->paginated([10])
            ->emptyStateHeading('Nothing needs attention')
            ->emptyStateDescription('New alerts appear here by themselves.');
    }
}
