<?php

namespace App\Filament\Resources\ConfigChangeResource\Pages;

use App\Filament\Resources\ConfigChangeResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListConfigChanges extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = ConfigChangeResource::class;
}
