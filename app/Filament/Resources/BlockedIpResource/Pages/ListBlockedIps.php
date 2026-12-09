<?php

namespace App\Filament\Resources\BlockedIpResource\Pages;

use App\Filament\Resources\BlockedIpResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListBlockedIps extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = BlockedIpResource::class;
}
