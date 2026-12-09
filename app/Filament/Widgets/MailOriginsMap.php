<?php

namespace App\Filament\Widgets;

use App\Guard\Edition;
use App\Guard\MailMapData;
use Filament\Widgets\Widget;

/**
 * The live mail map on the dashboard: email coming in and going out as it happens,
 * with a feed beside it, a replay of the last 24 hours and the routes summed up.
 * The same map fills the screen at /live. The map asks the server for new mail
 * itself (see MailMapController), so this widget only hands it its starting data.
 */
class MailOriginsMap extends Widget
{
    /** Built on the server's logs, which MailBosun Lite cannot read. */
    public static function canView(): bool
    {
        return ! Edition::lite();
    }

    protected static string $view = 'filament.widgets.mail-origins-map';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['initial' => app(MailMapData::class)->initial()];
    }
}
