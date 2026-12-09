<?php

namespace App\Filament\Resources\GuardActionResource\Pages;

use App\Filament\Resources\GuardActionResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListGuardActions extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = GuardActionResource::class;
}
