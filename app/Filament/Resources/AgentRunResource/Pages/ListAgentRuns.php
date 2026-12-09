<?php

namespace App\Filament\Resources\AgentRunResource\Pages;

use App\Filament\Resources\AgentRunResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListAgentRuns extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = AgentRunResource::class;
}
