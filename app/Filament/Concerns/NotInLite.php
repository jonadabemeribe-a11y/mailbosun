<?php

namespace App\Filament\Concerns;

use App\Guard\Edition;

/**
 * For a page or list built on the server's logs or firewall: MailBosun Lite (one cPanel account,
 * no root) has neither, so there it is left out of the menu and search, and its address answers 403.
 */
trait NotInLite
{
    public static function canAccess(): bool
    {
        return ! Edition::lite() && parent::canAccess();
    }
}
