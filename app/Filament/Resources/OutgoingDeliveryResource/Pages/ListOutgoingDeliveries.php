<?php

namespace App\Filament\Resources\OutgoingDeliveryResource\Pages;

use App\Filament\Resources\OutgoingDeliveryResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListOutgoingDeliveries extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = OutgoingDeliveryResource::class;
}
