<?php

namespace App\Filament\Resources\MailboxResource\RelationManagers;

use App\Filament\Resources\LoginEventResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class LoginsRelationManager extends RelationManager
{
    protected static string $relationship = 'logins';

    protected static ?string $title = 'Logins';

    public function table(Table $table): Table
    {
        return LoginEventResource::table($table)->defaultSort('last_seen_at', 'desc')->poll('15s');
    }
}
