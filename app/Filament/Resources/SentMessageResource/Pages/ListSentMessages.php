<?php

namespace App\Filament\Resources\SentMessageResource\Pages;

use App\Filament\Resources\SentMessageResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListSentMessages extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = SentMessageResource::class;
}
