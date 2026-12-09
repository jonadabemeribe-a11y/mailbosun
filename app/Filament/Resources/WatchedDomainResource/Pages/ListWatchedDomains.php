<?php

namespace App\Filament\Resources\WatchedDomainResource\Pages;

use App\Filament\Resources\WatchedDomainResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListWatchedDomains extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = WatchedDomainResource::class;

    public function getSubheading(): ?string
    {
        return 'Every company (cPanel account) and email domain on the server, listed every hour. Switch one on and MailBosun watches its logins, mail, forwarders and passwords from its next check, and applies the spam settings to that account. A new account or domain on the server raises an alert.';
    }
}
