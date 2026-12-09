<?php

namespace App\Filament\Resources\MailboxResource\Pages;

use App\Filament\Resources\MailboxResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListMailboxes extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = MailboxResource::class;
}
