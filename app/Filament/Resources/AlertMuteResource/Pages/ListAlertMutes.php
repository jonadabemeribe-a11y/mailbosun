<?php

namespace App\Filament\Resources\AlertMuteResource\Pages;

use App\Filament\Resources\AlertMuteResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListAlertMutes extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = AlertMuteResource::class;
}
