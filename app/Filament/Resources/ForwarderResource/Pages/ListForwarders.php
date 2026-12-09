<?php

namespace App\Filament\Resources\ForwarderResource\Pages;

use App\Filament\Resources\ForwarderResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListForwarders extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = ForwarderResource::class;
}
