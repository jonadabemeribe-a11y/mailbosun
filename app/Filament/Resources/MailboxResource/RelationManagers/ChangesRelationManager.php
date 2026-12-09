<?php

namespace App\Filament\Resources\MailboxResource\RelationManagers;

use App\Filament\Resources\ConfigChangeResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class ChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'changes';

    protected static ?string $title = 'Changes';

    public function table(Table $table): Table
    {
        return ConfigChangeResource::table($table);
    }
}
