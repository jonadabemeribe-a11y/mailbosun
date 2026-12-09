<?php

namespace App\Filament\Resources\AgentProposalResource\Pages;

use App\Filament\Resources\AgentProposalResource;
use App\Filament\Support\TitledLikeTheMenu;
use Filament\Resources\Pages\ListRecords;

class ListAgentProposals extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = AgentProposalResource::class;

    protected static ?string $title = 'AI agent';

    protected ?string $subheading = 'What the agent found, and the changes waiting for your approval.';
}
