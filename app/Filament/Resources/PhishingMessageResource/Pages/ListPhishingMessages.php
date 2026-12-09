<?php

namespace App\Filament\Resources\PhishingMessageResource\Pages;

use App\Filament\Resources\PhishingMessageResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListPhishingMessages extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = PhishingMessageResource::class;
}
