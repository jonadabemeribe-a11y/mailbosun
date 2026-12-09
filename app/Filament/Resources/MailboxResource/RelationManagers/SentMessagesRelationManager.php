<?php

namespace App\Filament\Resources\MailboxResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class SentMessagesRelationManager extends RelationManager
{
    protected static string $relationship = 'sentMessages';

    protected static ?string $title = 'Emails sent';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sent_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('sent_at')->label('When')->dateTime('j M, g:i a'),
                Tables\Columns\TextColumn::make('subject')->wrap()->limit(80)->searchable(),
                Tables\Columns\TextColumn::make('recipients')->label('To')->description(fn ($record) => $record->external_recipients.' outside'),
                Tables\Columns\TextColumn::make('via')->badge(),
                Tables\Columns\TextColumn::make('ip')->label('From')->formatStateUsing(fn ($record) => trim($record->ip.' ('.$record->country.')'))->placeholder('-'),
            ]);
    }
}
